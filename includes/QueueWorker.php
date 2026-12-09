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
	 * Per-request memoized pending distinct-post count for Admin Bar.
	 *
	 * @var int|null
	 */
	private static $pendingPostCountCache = null;

	/**
	 * Register post save listener, lifecycle cleanup hooks & background cron schedule.
	 */
	public static function boot(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'addCronInterval' ) );
		add_action( 'save_post', array( __CLASS__, 'onSavePost' ), 99, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'onTransitionPostStatus' ), 20, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'purgePostFromQueue' ), 20, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'purgePostFromQueue' ), 20, 1 );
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
		if ( function_exists( 'has_filter' ) && function_exists( 'add_filter' ) && ! has_filter( 'cron_schedules', array( __CLASS__, 'addCronInterval' ) ) ) {
			add_filter( 'cron_schedules', array( __CLASS__, 'addCronInterval' ) );
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::CRON_HOOK ) ) {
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

		// Immediately recalculate real per-language coverage locally (0 HTTP loopback) so edited pages
		// accurately enforce the 95% Indexation Gate and only dirty languages enter the queue.
		$langStatus = DomExtractor::recalcPostCoverageLocal( $post );
		$dirtyLangs = array();
		$cleanLangs = array();
		if ( ! empty( $langStatus ) ) {
			foreach ( $langStatus as $lc => $st ) {
				if ( (int) ( $st['dirty_count'] ?? 0 ) > 0 ) {
					$dirtyLangs[] = (string) $lc;
				} elseif ( (int) ( $st['total'] ?? 0 ) > 0 ) {
					$cleanLangs[] = (string) $lc;
				}
			}
		} else {
			$dirtyLangs = Options::targetLangs();
		}

		// Self-heal stale pending queue rows if an author reverted an edit back to 100% translated copy.
		$clearedClean = false;
		foreach ( $cleanLangs as $cl ) {
			if ( self::markPostLangDone( $post_id, $cl ) > 0 ) {
				$clearedClean = true;
			}
		}

		$reason = '' === $prevHash ? 'publish' : 'modified';
		if ( ! empty( $dirtyLangs ) ) {
			self::enqueuePost( $post_id, $dirtyLangs, $reason, $fingerprint );
			self::scheduleCron();
			CacheBridge::purgePost( $post_id, $dirtyLangs );
			if ( class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
				Notifier::onContentQueued( $post_id, $reason );
			}
		} elseif ( $clearedClean && self::countPendingPosts( true ) === 0 && class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
			Notifier::onQueueDrained();
		}
	}

	/**
	 * Remove pending queue rows whenever a published post moves back to draft/private/trash.
	 *
	 * @param string $new_status New post status.
	 * @param string $old_status Previous post status.
	 * @param object $post       WP_Post object.
	 */
	public static function onTransitionPostStatus( string $new_status, string $old_status, $post ): void {
		if ( 'publish' === $old_status && 'publish' !== $new_status && is_object( $post ) && ! empty( $post->ID ) ) {
			self::purgePostFromQueue( (int) $post->ID );
		}
	}

	/**
	 * Delete pending/failed queue items for a trashed, deleted, or unpublished post so ghost alerts never fire.
	 */
	public static function purgePostFromQueue( int $post_id ): int {
		global $wpdb;
		if ( $post_id <= 0 || ! is_object( $wpdb ) ) {
			return 0;
		}
		$qTbl    = $wpdb->prefix . 'evot_queue';
		$deleted = (int) $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$qTbl} WHERE post_id = %d AND status IN ('pending','failed','processing')",
				$post_id
			)
		);
		self::$pendingPostCountCache = null;
		return $deleted;
	}

	/**
	 * Reset per-request memoized pending distinct-post count.
	 */
	public static function resetPendingCache(): void {
		self::$pendingPostCountCache = null;
	}

	/**
	 * Mark an active queue row for `(post_id, lang)` as `done` and reset pending cache.
	 *
	 * @return int Number of affected rows.
	 */
	public static function markPostLangDone( int $post_id, string $lang ): int {
		global $wpdb;
		$lang = sanitize_key( $lang );
		if ( $post_id <= 0 || '' === $lang || ! is_object( $wpdb ) ) {
			return 0;
		}
		$qTbl    = $wpdb->prefix . 'evot_queue';
		$updated = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$qTbl} SET status = 'done', last_error = NULL, updated_at = %s WHERE post_id = %d AND lang = %s AND status IN ('pending','failed','processing')",
				current_time( 'mysql' ),
				$post_id,
				$lang
			)
		);
		if ( $updated > 0 ) {
			self::$pendingPostCountCache = null;
		}
		return $updated;
	}

	/**
	 * Fast distinct-post count of pending/failed queue jobs (memoized per request for WP Admin Bar).
	 *
	 * @param bool $fresh Bypass per-request static memoization when true.
	 */
	public static function countPendingPosts( bool $fresh = false ): int {
		if ( ! $fresh && null !== self::$pendingPostCountCache ) {
			return self::$pendingPostCountCache;
		}
		$activeLangs = Options::targetLangs();
		if ( empty( $activeLangs ) ) {
			self::$pendingPostCountCache = 0;
			return 0;
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) ) {
			return 0;
		}
		$qTbl         = $wpdb->prefix . 'evot_queue';
		$pTbl         = $wpdb->posts;
		$activeLangs  = array_values( $activeLangs );
		$placeholders = implode( ',', array_fill( 0, count( $activeLangs ), '%s' ) );
		$sql          = "SELECT COUNT(DISTINCT q.post_id) FROM {$qTbl} q INNER JOIN {$pTbl} p ON p.ID = q.post_id WHERE q.status IN ('pending','failed') AND p.post_status = 'publish' AND q.lang IN ({$placeholders})";
		$cnt          = (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$activeLangs ) );
		self::$pendingPostCountCache = max( 0, $cnt );
		return self::$pendingPostCountCache;
	}

	/**
	 * Millisecond-fast pending incremental queue summary grouped by `post_id` (no DOM scan).
	 * Used by `GET /queue/pending`, `Notifier` email digests, and Mode A incremental prompts.
	 *
	 * Computes true totals (`pending_posts`, `pending_jobs`, `digest_hash`) across all published pending rows
	 * while bounding `items` payload and `get_permalink()` calls strictly to `$limit`.
	 *
	 * @param int $limit Maximum distinct posts to include in `items`.
	 * @return array<string,mixed>
	 */
	public static function getPendingSummary( int $limit = 100 ): array {
		global $wpdb;
		$limit       = max( 1, min( 500, $limit ) );
		$activeLangs = Options::targetLangs();
		if ( empty( $activeLangs ) || ! is_object( $wpdb ) ) {
			return array(
				'pending_posts' => 0,
				'pending_jobs'  => 0,
				'digest_hash'   => sha1( 'empty' ),
				'items'         => array(),
			);
		}
		$qTbl         = $wpdb->prefix . 'evot_queue';
		$pTbl         = $wpdb->posts;
		$activeLangs  = array_values( $activeLangs );
		$placeholders = implode( ',', array_fill( 0, count( $activeLangs ), '%s' ) );
		$sql          = "SELECT q.post_id, q.lang, q.reason, q.status, q.updated_at, p.post_status, p.post_type, p.post_title FROM {$qTbl} q LEFT JOIN {$pTbl} p ON p.ID = q.post_id WHERE q.status IN ('pending','failed') AND q.lang IN ({$placeholders}) ORDER BY q.updated_at DESC, q.post_id ASC";
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, ...$activeLangs ), ARRAY_A );

		$allPostsLangs = array();
		$grouped       = array();
		$ghostIds      = array();
		$totalJobs     = 0;

		foreach ( (array) $rows as $row ) {
			$pid  = (int) ( $row['post_id'] ?? 0 );
			$lang = sanitize_key( (string) ( $row['lang'] ?? '' ) );
			if ( $pid <= 0 || '' === $lang || ! in_array( $lang, $activeLangs, true ) ) {
				continue;
			}

			$postStatus = (string) ( $row['post_status'] ?? '' );
			if ( 'publish' !== $postStatus ) {
				$ghostIds[ $pid ] = true;
				continue;
			}

			if ( ! isset( $allPostsLangs[ $pid ] ) ) {
				$allPostsLangs[ $pid ] = array();
			}
			if ( ! isset( $allPostsLangs[ $pid ][ $lang ] ) ) {
				$allPostsLangs[ $pid ][ $lang ] = true;
				++$totalJobs;
			}

			if ( ! isset( $grouped[ $pid ] ) && count( $grouped ) < $limit ) {
				$grouped[ $pid ] = array(
					'post_id'    => $pid,
					'post_type'  => (string) ( $row['post_type'] ?? 'post' ),
					'title'      => (string) ( $row['post_title'] ?? '' ),
					'url'        => (string) get_permalink( $pid ),
					'reason'     => (string) ( $row['reason'] ?? 'modified' ),
					'updated_at' => (string) ( $row['updated_at'] ?? '' ),
					'langs'      => array(),
					'coverages'  => array(),
				);
			}

			if ( isset( $grouped[ $pid ] ) && ! in_array( $lang, $grouped[ $pid ]['langs'], true ) ) {
				$grouped[ $pid ]['langs'][]            = $lang;
				$grouped[ $pid ]['coverages'][ $lang ] = BundleStore::getCoverage( $lang, $pid );
			}
		}

		// Self-heal any stale rows belonging to trashed/unpublished/deleted posts.
		foreach ( array_keys( $ghostIds ) as $gid ) {
			self::purgePostFromQueue( (int) $gid );
		}

		$sigPayload = array();
		foreach ( $allPostsLangs as $pid => $langMap ) {
			$lCopy = array_keys( $langMap );
			sort( $lCopy );
			$sigPayload[ $pid ] = $lCopy;
		}
		ksort( $sigPayload );

		return array(
			'pending_posts' => count( $allPostsLangs ),
			'pending_jobs'  => $totalJobs,
			'digest_hash'   => empty( $sigPayload ) ? sha1( 'empty' ) : sha1( (string) wp_json_encode( $sigPayload ) ),
			'items'         => array_values( $grouped ),
		);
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
		self::$pendingPostCountCache = null;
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

		$activeLangs = array_values( Options::targetLangs() );
		if ( empty( $activeLangs ) ) {
			return array(
				'ok'        => true,
				'processed' => 0,
				'message'   => '未启用目标语种，跳过队列处理。',
			);
		}

		$qTbl         = $wpdb->prefix . 'evot_queue';
		$placeholders = implode( ',', array_fill( 0, count( $activeLangs ), '%s' ) );
		$queryArgs    = array_merge( $activeLangs, array( max( 1, min( 10, $limit ) ) ) );
		$rows         = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$qTbl} WHERE status IN ('pending','failed') AND attempts < 3 AND lang IN ({$placeholders}) ORDER BY status ASC, updated_at ASC LIMIT %d",
				...$queryArgs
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
				self::$pendingPostCountCache = null;
				continue;
			}

			$bundle = DomExtractor::extractBundle( $postId, '', array( $lang ) );
			$langSt = $bundle['lang_status'][ $lang ] ?? array();
			$total  = (int) ( $langSt['total'] ?? 0 );
			$dirtyH = $langSt['dirty_hashes'] ?? array();

			if ( $total <= 0 ) {
				$wpdb->update(
					$qTbl,
					array(
						'status'     => 'failed',
						'last_error' => 'No extractable segments (check loopback fetch)',
						'updated_at' => current_time( 'mysql' ),
					),
					array( 'id' => $qid )
				);
				self::$pendingPostCountCache = null;
				$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'error' => 'No extractable segments' );
				continue;
			}

			if ( empty( $dirtyH ) ) {
				$wpdb->update(
					$qTbl,
					array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => $qid )
				);
				self::$pendingPostCountCache = null;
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
				self::$pendingPostCountCache = null;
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

			$saveRes   = BundleStore::saveSegments( $lang, $toSave, $postId, 1, false );
			$recheck   = DomExtractor::extractBundle( $postId, '', array( $lang ) );
			$recheckSt = $recheck['lang_status'][ $lang ] ?? array();
			CacheBridge::purgePost( $postId, array( $lang ) );

			$recheckTotal = (int) ( $recheckSt['total'] ?? 0 );
			$recheckDirty = (int) ( $recheckSt['dirty_count'] ?? 0 );
			$recheckPct   = (float) ( $recheckSt['coverage_pct'] ?? 0.0 );
			$isComplete   = ! empty( $recheckSt['indexable'] ) || ( $recheckTotal > 0 && 0 === $recheckDirty );

			if ( $isComplete ) {
				$wpdb->update(
					$qTbl,
					array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => $qid )
				);
				self::$pendingPostCountCache = null;
				++$processed;
				$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => $saveRes['saved'], 'coverage_pct' => $recheckPct );
			} else {
				$errMsg = sprintf( 'Incomplete LLM translation: %d dirty segments remain (%.1f%%)', $recheckDirty, $recheckPct );
				$wpdb->update(
					$qTbl,
					array( 'status' => 'failed', 'last_error' => $errMsg, 'updated_at' => current_time( 'mysql' ) ),
					array( 'id' => $qid )
				);
				self::$pendingPostCountCache = null;
				$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => $saveRes['saved'], 'error' => $errMsg );
			}
		}

		if ( self::countPendingPosts( true ) === 0 && class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
			Notifier::onQueueDrained();
		}

		return array(
			'ok'        => true,
			'processed' => $processed,
			'details'   => $details,
		);
	}
}
