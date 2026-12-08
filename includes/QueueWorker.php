<?php
/**
 * Incremental SHA-1 content change detector & asynchronous semantic translation queue worker.
 *
 * Solves "static pages once forever vs daily new posts automatic":
 *  - Static pages stay locked unless their content SHA-1 changes (and even then, ONLY dirty segments translate!).
 *  - Newly published/edited posts in `auto_translate_types` automatically enqueue into `wp_evot_queue`.
 *  - Can be processed either autonomously via WP-Cron (`LlmClient`) OR remotely taken over by Antigravity (`Rest`).
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class QueueWorker {

	const CRON_HOOK = 'evot_queue_cron_tick';

	/**
	 * Register post save listener & background cron schedule.
	 */
	public static function boot(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'addCronInterval' ) );
		add_action( 'save_post', array( __CLASS__, 'onSavePost' ), 99, 3 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cronTick' ) );
	}

	/**
	 * Register 2-minute interval for responsive post-publish background translation.
	 *
	 * @param array<string,array<string,mixed>> $schedules WP cron schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function addCronInterval( array $schedules ): array {
		if ( ! isset( $schedules['evot_two_min'] ) ) {
			$schedules['evot_two_min'] = array(
				'interval' => 120,
				'display'  => 'Every 2 Minutes (EvolutionTranslate Queue)',
			);
		}
		return $schedules;
	}

	/**
	 * Ensure recurring cron event is scheduled.
	 */
	public static function scheduleCron(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 60, 'evot_two_min', self::CRON_HOOK );
		}
	}

	/**
	 * Unschedule recurring cron event.
	 */
	public static function unscheduleCron(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Detect new or genuinely modified posts and enqueue target languages cleanly.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update.
	 */
	public static function onSavePost( int $post_id, $post, bool $update ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! is_object( $post ) || 'publish' !== $post->post_status ) {
			return;
		}
		if ( ! Options::get( 'auto_translate_posts', 1 ) ) {
			return;
		}
		$allowedTypes = (array) Options::get( 'auto_translate_types', array( 'post' ) );
		if ( ! in_array( $post->post_type, $allowedTypes, true ) ) {
			return;
		}

		$rmTitle     = (string) get_post_meta( $post_id, 'rank_math_title', true );
		$rmDesc      = (string) get_post_meta( $post_id, 'rank_math_description', true );
		$fingerprint = sha1( $post->post_title . '|' . $rmTitle . '|' . $rmDesc . '|' . $post->post_content );
		$prevHash    = (string) get_post_meta( $post_id, '_evot_content_hash', true );

		// Zero wasted work if content + SEO meta haven't changed!
		if ( '' !== $prevHash && hash_equals( $prevHash, $fingerprint ) ) {
			return;
		}

		update_post_meta( $post_id, '_evot_content_hash', $fingerprint );
		self::enqueuePost( $post_id, array(), $update ? 'modified' : 'publish', $fingerprint );
		self::scheduleCron();
	}

	/**
	 * Enqueue a post across target languages.
	 *
	 * @param int               $post_id     Post ID.
	 * @param array<int,string> $langs       Languages (empty = all active target langs).
	 * @param string            $reason      `publish` | `modified` | `manual`.
	 * @param string            $source_hash Optional content hash.
	 */
	public static function enqueuePost( int $post_id, array $langs = array(), string $reason = 'manual', string $source_hash = '' ): int {
		global $wpdb;
		$langs = $langs ? $langs : Options::targetLangs();
		if ( $post_id <= 0 || empty( $langs ) ) {
			return 0;
		}
		$qTbl  = $wpdb->prefix . 'evot_queue';
		$now   = current_time( 'mysql' );
		$added = 0;

		foreach ( $langs as $l ) {
			$l = sanitize_key( $l );
			if ( '' === $l ) {
				continue;
			}
			$existing = $wpdb->get_var(
				$wpdb->prepare( "SELECT id FROM {$qTbl} WHERE post_id = %d AND lang = %s LIMIT 1", $post_id, $l )
			);
			if ( $existing ) {
				$wpdb->update(
					$qTbl,
					array(
						'reason'      => $reason,
						'source_hash' => $source_hash,
						'status'      => 'pending',
						'attempts'    => 0,
						'last_error'  => null,
						'updated_at'  => $now,
					),
					array( 'id' => (int) $existing ),
					array( '%s', '%s', '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);
			} else {
				$wpdb->insert(
					$qTbl,
					array(
						'post_id'     => $post_id,
						'lang'        => $l,
						'reason'      => $reason,
						'source_hash' => $source_hash,
						'status'      => 'pending',
						'attempts'    => 0,
						'created_at'  => $now,
						'updated_at'  => $now,
					),
					array( '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
				);
			}
			++$added;
		}
		return $added;
	}

	/**
	 * Enqueue all published posts/pages/CPTs whose coverage is still below the 95% gate (skips already complete pages).
	 *
	 * @param array<int,string> $types         Post types to scan (empty = configured auto_translate_types).
	 * @param array<int,string> $langs         Target languages (empty = active target_langs).
	 * @param bool              $onlyBelowGate Skip post+lang pairs that already pass BundleStore::isIndexable().
	 * @return array<string,mixed>
	 */
	public static function enqueueUntranslated( array $types = array(), array $langs = array(), bool $onlyBelowGate = true ): array {
		$rawTypes = ! empty( $types ) ? $types : (array) Options::get( 'auto_translate_types', array( 'post', 'page' ) );
		$cleanPt  = array();
		foreach ( $rawTypes as $pt ) {
			$k = sanitize_key( (string) $pt );
			if ( '' !== $k && 'attachment' !== $k && ! in_array( $k, $cleanPt, true ) ) {
				$cleanPt[] = $k;
			}
		}
		if ( empty( $cleanPt ) ) {
			$cleanPt = array( 'post', 'page' );
		}

		$targetLangs = ! empty( $langs ) ? $langs : Options::targetLangs();
		if ( empty( $targetLangs ) ) {
			return array(
				'ok'               => false,
				'enqueued'         => 0,
				'skipped_complete' => 0,
				'posts_scanned'    => 0,
				'message'          => '尚未启用任何目标语种，请先在「语种与前端切换器」勾选目标语言。',
			);
		}

		$ids = get_posts(
			array(
				'post_type'      => $cleanPt,
				'post_status'    => 'publish',
				'posts_per_page' => 2000,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$enqueued = 0;
		$skipped  = 0;
		foreach ( (array) $ids as $pid ) {
			$pid = (int) $pid;
			if ( $pid <= 0 ) {
				continue;
			}
			foreach ( $targetLangs as $lc ) {
				if ( $onlyBelowGate && BundleStore::isIndexable( $lc, $pid ) ) {
					++$skipped;
					continue;
				}
				$enqueued += self::enqueuePost( $pid, array( $lc ), 'backfill' );
			}
		}

		if ( $enqueued > 0 ) {
			self::scheduleCron();
		}

		$msg = $enqueued > 0
			? sprintf( '已入队 %d 项待译任务（扫描 %d 篇，自动跳过已完稿 %d 项），后台 Cron 将按批次自动推进。', $enqueued, count( (array) $ids ), $skipped )
			: sprintf( '扫描 %d 篇内容，所选类型下全部 %d 项均已达到收录门禁，无需重复入队！', count( (array) $ids ), $skipped );

		return array(
			'ok'               => true,
			'enqueued'         => $enqueued,
			'skipped_complete' => $skipped,
			'posts_scanned'    => count( (array) $ids ),
			'types'            => $cleanPt,
			'langs'            => $targetLangs,
			'message'          => $msg,
		);
	}

	/**
	 * Background cron callback (only executes LLM calls when an API key is configured;
	 * otherwise leaves items cleanly in `pending` for Antigravity takeover!).
	 */
	public static function cronTick(): void {
		if ( ! LlmClient::isConfigured() ) {
			return;
		}
		$budget = max( 1, (int) Options::get( 'queue_batch_size', 2 ) );
		self::processTick( $budget );
	}

	/**
	 * Execute up to `$limit` pending queue items using `LlmClient`.
	 *
	 * @return array<string,mixed>
	 */
	public static function processTick( int $limit = 2 ): array {
		global $wpdb;
		if ( ! LlmClient::isConfigured() ) {
			return array(
				'ok'        => false,
				'processed' => 0,
				'message'   => 'LLM API Key 未配置；待译队列已就绪，可通过任意 AI 编程助手接管翻译或填写 API Key 自动运行。',
			);
		}

		$qTbl = $wpdb->prefix . 'evot_queue';
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$qTbl} WHERE status IN ('pending','failed') AND attempts < 3 ORDER BY status ASC, updated_at ASC LIMIT %d",
				max( 1, min( 10, $limit ) )
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array(
				'ok'        => true,
				'processed' => 0,
				'message'   => '队列已全部处理完毕（0 待译任务）。',
			);
		}

		$processed = 0;
		$details   = array();

		foreach ( $rows as $row ) {
			$qid    = (int) $row['id'];
			$postId = (int) $row['post_id'];
			$lang   = (string) $row['lang'];

			$wpdb->update(
				$qTbl,
				array(
					'status'     => 'processing',
					'attempts'   => (int) $row['attempts'] + 1,
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $qid ),
				array( '%s', '%d', '%s' ),
				array( '%d' )
			);

			$post = get_post( $postId );
			if ( ! $post || 'publish' !== $post->post_status ) {
				$wpdb->update(
					$qTbl,
					array( 'status' => 'done', 'last_error' => 'Post not published', 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => $qid )
				);
				continue;
			}

			$bundle = DomExtractor::extractBundle( $postId, '', array( $lang ) );
			$dirtyH = $bundle['lang_status'][ $lang ]['dirty_hashes'] ?? array();

			if ( empty( $dirtyH ) ) {
				$wpdb->update(
					$qTbl,
					array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => $qid )
				);
				++$processed;
				$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => 0, 'note' => 'already_100pct' );
				continue;
			}

			$dirtySet   = array_flip( $dirtyH );
			$dirtyItems = array();
			foreach ( $bundle['segments'] as $seg ) {
				if ( isset( $dirtySet[ $seg['seg_hash'] ] ) ) {
					$dirtyItems[] = $seg;
				}
			}

			$summary = $post->post_title . ' (' . $bundle['source_url'] . ')';
			$res     = LlmClient::translateBundle( $lang, $dirtyItems, $summary );

			if ( ! $res['ok'] ) {
				$wpdb->update(
					$qTbl,
					array(
						'status'     => 'failed',
						'last_error' => substr( $res['error'], 0, 500 ),
						'updated_at' => current_time( 'mysql' ),
					),
					array( 'id' => $qid )
				);
				$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'error' => $res['error'] );
				continue;
			}

			$toSave = array();
			foreach ( $dirtyItems as $seg ) {
				$h = $seg['seg_hash'];
				if ( isset( $res['translations'][ $h ] ) ) {
					$toSave[] = array(
						'seg_hash'   => $h,
						'ctx'        => $seg['ctx'],
						'source'     => $seg['source'],
						'translated' => $res['translations'][ $h ],
					);
				}
			}

			$saveRes = BundleStore::saveSegments( $lang, $toSave, $postId, 1, false );
			CacheBridge::purgePost( $postId, array( $lang ) );

			$wpdb->update(
				$qTbl,
				array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
				array( 'id' => $qid )
			);
			++$processed;
			$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => $saveRes['saved'] );
		}

		return array(
			'ok'        => true,
			'processed' => $processed,
			'details'   => $details,
		);
	}
}
