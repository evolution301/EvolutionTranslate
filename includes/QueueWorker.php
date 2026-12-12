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

	const CRON_HOOK        = 'evot_queue_cron_tick';
	const THEME_CHECK_HOOK = 'evot_theme_fingerprint_check';
	const THEME_FP_OPT     = 'evot_theme_fingerprint';
	const THEME_THROTTLE   = 'evot_theme_fp_throttle';

	/**
	 * Per-request memoized pending distinct-post count for Admin Bar.
	 *
	 * @var int|null
	 */
	private static $pendingPostCountCache = null;

	/**
	 * Register post save listener, lifecycle cleanup hooks, theme template watcher & background cron schedule.
	 */
	public static function boot(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'addCronInterval' ) );
		add_action( 'save_post', array( __CLASS__, 'onSavePost' ), 99, 3 );
		add_action( 'elementor/document/after_save', array( __CLASS__, 'onElementorAfterSave' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'onTransitionPostStatus' ), 20, 3 );
		add_action( 'wp_trash_post', array( __CLASS__, 'purgePostFromQueue' ), 20, 1 );
		add_action( 'before_delete_post', array( __CLASS__, 'purgePostFromQueue' ), 20, 1 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'cronTick' ) );
		add_action( self::THEME_CHECK_HOOK, array( __CLASS__, 'checkThemeFingerprint' ) );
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
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( self::THEME_CHECK_HOOK ) ) {
			wp_schedule_event( time() + 1800, 'daily', self::THEME_CHECK_HOOK );
		}
	}

	/**
	 * Unschedule recurring cron event.
	 */
	public static function unscheduleCron(): void {
		foreach ( array( self::CRON_HOOK, self::THEME_CHECK_HOOK ) as $hook ) {
			if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
				wp_clear_scheduled_hook( $hook );
				continue;
			}
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_unschedule_event' ) ) {
				$ts = wp_next_scheduled( $hook );
				while ( $ts ) {
					wp_unschedule_event( $ts, $hook );
					$ts = wp_next_scheduled( $hook );
				}
			}
		}
	}

	/**
	 * Compute ultra-fast (<5ms) mtime+size SHA-1 fingerprint of active theme & child theme key PHP templates.
	 *
	 * @param array<int,string> $dirs Optional explicit directories (for unit tests).
	 * @return array{hash:string,files:int}
	 */
	public static function computeThemeFingerprint( array $dirs = array() ): array {
		if ( empty( $dirs ) ) {
			if ( function_exists( 'get_stylesheet_directory' ) ) {
				$dirs[] = (string) get_stylesheet_directory();
			}
			if ( function_exists( 'get_template_directory' ) ) {
				$tpl = (string) get_template_directory();
				if ( '' !== $tpl && ! in_array( $tpl, $dirs, true ) ) {
					$dirs[] = $tpl;
				}
			}
		}

		$entries = array();
		foreach ( $dirs as $dir ) {
			$dir = rtrim( str_replace( '\\', '/', (string) $dir ), '/' );
			if ( '' === $dir || ! is_dir( $dir ) ) {
				continue;
			}
			$topFiles = @glob( $dir . '/*.php' );
			foreach ( (array) $topFiles as $f ) {
				$base = strtolower( basename( (string) $f ) );
				if ( 1 === preg_match( '/^(?:header|footer|front-page|home|index|page|single|archive|functions|sidebar|search|404)/', $base ) ) {
					$entries[ $f ] = @filemtime( $f ) . ':' . @filesize( $f );
				}
			}
			foreach ( array( 'inc', 'template-parts', 'templates', 'parts' ) as $sub ) {
				$subDir = $dir . '/' . $sub;
				if ( ! is_dir( $subDir ) ) {
					continue;
				}
				try {
					$it = new \RecursiveIteratorIterator(
						new \RecursiveDirectoryIterator( $subDir, \RecursiveDirectoryIterator::SKIP_DOTS )
					);
					foreach ( $it as $fi ) {
						if ( count( $entries ) >= 150 ) {
							break 2;
						}
						if ( $fi->isFile() && 'php' === strtolower( (string) $fi->getExtension() ) ) {
							$p             = str_replace( '\\', '/', (string) $fi->getPathname() );
							$entries[ $p ] = $fi->getMTime() . ':' . $fi->getSize();
						}
					}
				} catch ( \Throwable $e ) {
					// Fail-open on unreadable subdirectory.
				}
			}
		}

		ksort( $entries );
		$parts = array();
		foreach ( $entries as $path => $sig ) {
			$parts[] = $path . '|' . $sig;
		}
		return array(
			'hash'  => sha1( implode( "\n", $parts ) ),
			'files' => count( $entries ),
		);
	}

	/**
	 * Detect PHP theme template edits (new buttons/H1s in `single-*.php`, `page-*.php`, `header.php`, etc.)
	 * and enqueue Homepage + 1 representative URL per active CPT/Page/Post with `reason = 'theme_changed'`.
	 *
	 * @param bool              $force Bypass 15-min throttle when true.
	 * @param array<int,string> $dirs  Optional explicit theme directories (for unit tests).
	 * @return array<string,mixed>
	 */
	public static function checkThemeFingerprint( bool $force = false, array $dirs = array() ): array {
		if ( ! Options::get( 'auto_translate_posts', 1 ) || empty( Options::targetLangs() ) ) {
			return array( 'checked' => false, 'changed' => false, 'enqueued' => 0 );
		}
		if ( ! $force && function_exists( 'get_transient' ) && get_transient( self::THEME_THROTTLE ) ) {
			return array( 'checked' => false, 'changed' => false, 'enqueued' => 0 );
		}
		if ( function_exists( 'set_transient' ) ) {
			set_transient( self::THEME_THROTTLE, 1, 900 );
		}

		$fp   = self::computeThemeFingerprint( $dirs );
		$prev = (string) get_option( self::THEME_FP_OPT, '' );
		if ( '' === $prev ) {
			update_option( self::THEME_FP_OPT, $fp['hash'], false );
			return array(
				'checked'  => true,
				'baseline' => true,
				'changed'  => false,
				'files'    => $fp['files'],
				'enqueued' => 0,
			);
		}
		if ( hash_equals( $prev, $fp['hash'] ) ) {
			return array(
				'checked'  => true,
				'changed'  => false,
				'files'    => $fp['files'],
				'enqueued' => 0,
			);
		}

		update_option( self::THEME_FP_OPT, $fp['hash'], false );

		$repIds  = array();
		$frontId = (int) get_option( 'page_on_front', 0 );
		if ( $frontId > 0 ) {
			$repIds[ $frontId ] = true;
		}
		if ( function_exists( 'get_posts' ) ) {
			$types = function_exists( 'get_post_types' )
				? array_values( array_diff( (array) get_post_types( array( 'public' => true ), 'names' ), array( 'attachment' ) ) )
				: array( 'page', 'post' );
			foreach ( $types as $pt ) {
				$ids = get_posts(
					array(
						'post_type'      => sanitize_key( (string) $pt ),
						'post_status'    => 'publish',
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'no_found_rows'  => true,
						'orderby'        => 'modified',
						'order'          => 'DESC',
					)
				);
				if ( ! empty( $ids ) && (int) $ids[0] > 0 ) {
					$repIds[ (int) $ids[0] ] = true;
				}
			}
		}

		$enqueued = 0;
		$pidList  = array_keys( $repIds );
		foreach ( $pidList as $pid ) {
			$enqueued += self::enqueuePost( (int) $pid, array(), 'theme_changed', $fp['hash'] );
		}
		if ( $enqueued > 0 ) {
			self::scheduleCron();
			if ( class_exists( __NAMESPACE__ . '\\Notifier' ) && ! empty( $pidList ) ) {
				Notifier::onContentQueued( (int) $pidList[0], 'theme_changed' );
			}
		}

		return array(
			'checked'  => true,
			'changed'  => true,
			'files'    => $fp['files'],
			'post_ids' => $pidList,
			'enqueued' => $enqueued,
		);
	}

	/**
	 * Trigger change detection & incremental queue when Elementor saves a document (`elementor/document/after_save`).
	 *
	 * @param object     $document Elementor document instance.
	 * @param mixed|null $data     Saved document payload.
	 */
	public static function onElementorAfterSave( $document, $data = null ): void {
		if ( ! is_object( $document ) ) {
			return;
		}
		$postId = method_exists( $document, 'get_main_id' )
			? (int) $document->get_main_id()
			: ( method_exists( $document, 'get_id' ) ? (int) $document->get_id() : 0 );
		if ( $postId <= 0 || ! function_exists( 'get_post' ) ) {
			return;
		}
		$post = get_post( $postId );
		if ( is_object( $post ) ) {
			self::onSavePost( $postId, $post, true );
		}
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

		$metaKeys = array(
			'rank_math_title',
			'rank_math_description',
			'_yoast_wpseo_title',
			'_yoast_wpseo_metadesc',
			'_aioseo_title',
			'_aioseo_description',
			'_elementor_data',
		);
		if ( function_exists( 'apply_filters' ) ) {
			$filteredKeys = apply_filters( 'evot_post_fingerprint_meta_keys', $metaKeys, $post_id, $post );
			if ( is_array( $filteredKeys ) ) {
				$metaKeys = $filteredKeys;
			}
		}
		$fpParts = array(
			(string) ( $post->post_title ?? '' ),
			(string) ( $post->post_excerpt ?? '' ),
			(string) ( $post->post_content ?? '' ),
		);
		$localMetaValues = array();
		foreach ( $metaKeys as $mKey ) {
			$mKey = (string) $mKey;
			if ( '' === $mKey ) {
				continue;
			}
			$mv        = get_post_meta( $post_id, $mKey, true );
			$mvStr     = ( is_array( $mv ) || is_object( $mv ) ) ? (string) wp_json_encode( $mv ) : (string) $mv;
			$fpParts[] = $mKey . '=' . $mvStr;
			if ( in_array( $mKey, array( 'rank_math_title', 'rank_math_description', '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_aioseo_title', '_aioseo_description' ), true ) ) {
				$localMetaValues[ $mKey ] = $mvStr;
			}
		}
		$fingerprint = sha1( implode( "\x1f", $fpParts ) );
		$localFp     = sha1(
			implode(
				"\x1f",
				array(
					(string) ( $post->post_title ?? '' ),
					(string) ( $post->post_content ?? '' ),
					(string) ( $localMetaValues['rank_math_title'] ?? '' ),
					(string) ( $localMetaValues['rank_math_description'] ?? '' ),
					(string) ( $localMetaValues['_yoast_wpseo_title'] ?? '' ),
					(string) ( $localMetaValues['_yoast_wpseo_metadesc'] ?? '' ),
					(string) ( $localMetaValues['_aioseo_title'] ?? '' ),
					(string) ( $localMetaValues['_aioseo_description'] ?? '' ),
				)
			)
		);
		$prevHash      = (string) get_post_meta( $post_id, '_evot_content_hash', true );
		$prevLocalHash = (string) get_post_meta( $post_id, '_evot_local_content_hash', true );

		// Zero wasted work if content + SEO meta haven't changed!
		if ( '' !== $prevHash && hash_equals( $prevHash, $fingerprint ) ) {
			return;
		}

		update_post_meta( $post_id, '_evot_content_hash', $fingerprint );
		update_post_meta( $post_id, '_evot_local_content_hash', $localFp );

		// Only run local coverage recalc when core local-renderable fields changed; if ONLY non-local fields
		// (e.g. `post_excerpt`, `_elementor_data`, or custom `evot_post_fingerprint_meta_keys`) changed, enqueue
		// directly so local HTML cannot falsely report `dirty_count === 0` and swallow the edit!
		$onlyNonLocalChanged = ( '' !== $prevLocalHash && hash_equals( $prevLocalHash, $localFp ) );
		$langStatus          = $onlyNonLocalChanged ? array() : DomExtractor::recalcPostCoverageLocal( $post );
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
		$sql          = "SELECT COUNT(DISTINCT q.post_id) FROM {$qTbl} q INNER JOIN {$pTbl} p ON p.ID = q.post_id WHERE q.status IN ('pending','failed') AND q.attempts < 3 AND p.post_status = 'publish' AND q.lang IN ({$placeholders})";
		$cnt          = (int) $wpdb->get_var( $wpdb->prepare( $sql, ...$activeLangs ) );
		self::$pendingPostCountCache = max( 0, $cnt );
		return self::$pendingPostCountCache;
	}

	/**
	 * Millisecond-fast pending incremental queue summary grouped by `post_id` (no DOM scan).
	 * Used by `GET /queue/pending`, `Notifier` email digests, and Mode A incremental prompts.
	 *
	 * Computes true totals (`pending_posts`, `pending_jobs`, `digest_hash`) across all published pending rows
	 * while bounding `items` payload and `get_permalink()` calls strictly to `$limit`, and reports
	 * `exhausted_failed` (`attempts >= 3`) separately so permanently failed rows never trigger phantom alerts.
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
				'pending_posts'    => 0,
				'pending_jobs'     => 0,
				'exhausted_failed' => 0,
				'digest_hash'      => sha1( 'empty' ),
				'items'            => array(),
			);
		}
		$qTbl         = $wpdb->prefix . 'evot_queue';
		$pTbl         = $wpdb->posts;
		$activeLangs  = array_values( $activeLangs );
		$placeholders = implode( ',', array_fill( 0, count( $activeLangs ), '%s' ) );
		$sql          = "SELECT q.post_id, q.lang, q.reason, q.status, q.attempts, q.updated_at, p.post_status, p.post_type, p.post_title FROM {$qTbl} q LEFT JOIN {$pTbl} p ON p.ID = q.post_id WHERE q.status IN ('pending','failed') AND q.lang IN ({$placeholders}) ORDER BY q.updated_at DESC, q.post_id ASC";
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, ...$activeLangs ), ARRAY_A );

		$allPostsLangs   = array();
		$grouped         = array();
		$ghostIds        = array();
		$totalJobs       = 0;
		$exhaustedFailed = 0;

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

			if ( in_array( (string) ( $row['status'] ?? '' ), array( 'pending', 'failed' ), true ) && (int) ( $row['attempts'] ?? 0 ) >= 3 ) {
				++$exhaustedFailed;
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
			'pending_posts'    => count( $allPostsLangs ),
			'pending_jobs'     => $totalJobs,
			'exhausted_failed' => $exhaustedFailed,
			'digest_hash'      => empty( $sigPayload ) ? sha1( 'empty' ) : sha1( (string) wp_json_encode( $sigPayload ) ),
			'items'            => array_values( $grouped ),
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
			$qRes = $wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$qTbl} (post_id, lang, reason, source_hash, status, attempts, last_error, created_at, updated_at) "
					. "VALUES (%d, %s, %s, %s, 'pending', 0, NULL, %s, %s) "
					. 'ON DUPLICATE KEY UPDATE '
					. "reason = VALUES(reason), source_hash = VALUES(source_hash), status = 'pending', attempts = 0, last_error = NULL, updated_at = VALUES(updated_at)",
					$post_id,
					$l,
					$reason,
					$source_hash,
					$now,
					$now
				)
			);
			if ( false !== $qRes ) {
				++$added;
			}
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
	 * @param int               $limit      Max queue rows to process this tick.
	 * @param int               $onlyPostId Optional post_id filter (targets only this post when > 0).
	 * @param array<int,string> $onlyLangs  Optional target language subset filter.
	 * @return array<string,mixed>
	 */
	public static function processTick( int $limit = 2, int $onlyPostId = 0, array $onlyLangs = array() ): array {
		global $wpdb;
		if ( ! LlmClient::isConfigured() ) {
			$rem = self::getPendingSummary( 1 );
			return array(
				'ok'               => false,
				'processed'        => 0,
				'remaining_posts'  => (int) ( $rem['pending_posts'] ?? 0 ),
				'remaining_jobs'   => (int) ( $rem['pending_jobs'] ?? 0 ),
				'exhausted_failed' => (int) ( $rem['exhausted_failed'] ?? 0 ),
				'details'          => array(),
				'message'          => 'LLM API Key 未配置；待译队列已就绪，可通过任意 AI 编程助手接管翻译或填写 API Key 自动运行。',
			);
		}

		$activeLangs = array_values( Options::targetLangs() );
		if ( ! empty( $onlyLangs ) ) {
			$reqLangs   = array_values( array_unique( array_filter( array_map( 'sanitize_key', $onlyLangs ) ) ) );
			$queryLangs = array_values( array_intersect( $activeLangs, $reqLangs ) );
		} else {
			$queryLangs = $activeLangs;
		}
		if ( empty( $queryLangs ) ) {
			$rem = self::getPendingSummary( 1 );
			return array(
				'ok'               => true,
				'processed'        => 0,
				'remaining_posts'  => (int) ( $rem['pending_posts'] ?? 0 ),
				'remaining_jobs'   => (int) ( $rem['pending_jobs'] ?? 0 ),
				'exhausted_failed' => (int) ( $rem['exhausted_failed'] ?? 0 ),
				'details'          => array(),
				'message'          => '未启用目标语种，跳过队列处理。',
			);
		}

		$hasTransients = function_exists( 'get_transient' ) && function_exists( 'set_transient' ) && function_exists( 'delete_transient' );
		if ( $hasTransients && get_transient( 'evot_queue_lock' ) ) {
			$rem = self::getPendingSummary( 1 );
			return array(
				'ok'               => false,
				'locked'           => true,
				'processed'        => 0,
				'remaining_posts'  => (int) ( $rem['pending_posts'] ?? 0 ),
				'remaining_jobs'   => (int) ( $rem['pending_jobs'] ?? 0 ),
				'exhausted_failed' => (int) ( $rem['exhausted_failed'] ?? 0 ),
				'details'          => array(),
				'message'          => '队列正在后台执行中，请稍候几秒再试。',
			);
		}
		if ( $hasTransients ) {
			set_transient( 'evot_queue_lock', 1, 120 );
		}

		try {
			$qTbl     = $wpdb->prefix . 'evot_queue';
			$nowMysql = current_time( 'mysql' );
			$nowTs    = strtotime( $nowMysql . ' UTC' );
			if ( false !== $nowTs ) {
				$staleCutoff = gmdate( 'Y-m-d H:i:s', $nowTs - 600 );
				$exhausted   = (int) $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$qTbl} SET status = 'failed', last_error = 'Timed out in processing (max attempts reached)', updated_at = %s WHERE status = 'processing' AND attempts >= 3 AND updated_at < %s",
						$nowMysql,
						$staleCutoff
					)
				);
				$reclaimed   = (int) $wpdb->query(
					$wpdb->prepare(
						"UPDATE {$qTbl} SET status = 'pending', last_error = 'Reclaimed stale processing lock', updated_at = %s WHERE status = 'processing' AND attempts < 3 AND updated_at < %s",
						$nowMysql,
						$staleCutoff
					)
				);
				if ( $exhausted > 0 || $reclaimed > 0 ) {
					self::$pendingPostCountCache = null;
				}
			}

			$placeholders = implode( ',', array_fill( 0, count( $queryLangs ), '%s' ) );
			$effLimit     = $onlyPostId > 0 ? max( 1, min( 25, $limit ) ) : max( 1, min( 10, $limit ) );
			if ( $onlyPostId > 0 ) {
				$queryArgs = array_merge( $queryLangs, array( $onlyPostId, $effLimit ) );
				$rows      = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$qTbl} WHERE status IN ('pending','failed') AND attempts < 3 AND lang IN ({$placeholders}) AND post_id = %d ORDER BY (status = 'failed') ASC, updated_at ASC LIMIT %d",
						...$queryArgs
					),
					ARRAY_A
				);
			} else {
				$queryArgs = array_merge( $queryLangs, array( $effLimit ) );
				$rows      = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$qTbl} WHERE status IN ('pending','failed') AND attempts < 3 AND lang IN ({$placeholders}) ORDER BY (status = 'failed') ASC, updated_at ASC LIMIT %d",
						...$queryArgs
					),
					ARRAY_A
				);
			}

			if ( empty( $rows ) ) {
				$rem = self::getPendingSummary( 1 );
				return array(
					'ok'               => true,
					'processed'        => 0,
					'remaining_posts'  => (int) ( $rem['pending_posts'] ?? 0 ),
					'remaining_jobs'   => (int) ( $rem['pending_jobs'] ?? 0 ),
					'exhausted_failed' => (int) ( $rem['exhausted_failed'] ?? 0 ),
					'details'          => array(),
					'message'          => '队列已全部处理完毕（0 待译任务）。',
				);
			}

			$processed = 0;
			$details   = array();

			foreach ( $rows as $row ) {
				$qid    = (int) $row['id'];
				$postId = (int) $row['post_id'];
				$lang   = (string) $row['lang'];
				$reason = (string) ( $row['reason'] ?? '' );
				$isRetr = in_array( $reason, array( 'retranslate', 'retranslate_all' ), true );
				$forceL = ( 'retranslate_all' === $reason );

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

				$bundle = DomExtractor::extractBundle( $postId, '', array( $lang ), '', true, array( 'return_html' => true ) );
				$langSt = $bundle['lang_status'][ $lang ] ?? array();
				$total  = (int) ( $langSt['total'] ?? 0 );
				$dirtyH = $langSt['dirty_hashes'] ?? array();

				// Never mark `already_100pct` or spend paid LLM tokens on a failed fetch, `local_fallback`, or `suspicious_drop`!
				if ( empty( $bundle['fetch_ok'] ) || $total <= 0 ) {
					$fetchErrMsg = sprintf(
						'Source fetch failed (%s): %s',
						(string) ( $bundle['fetch_source'] ?? 'failed' ),
						'' !== (string) ( $bundle['fetch_error'] ?? '' ) ? (string) $bundle['fetch_error'] : 'No extractable segments'
					);
					$wpdb->update(
						$qTbl,
						array(
							'status'     => 'failed',
							'last_error' => substr( $fetchErrMsg, 0, 500 ),
							'updated_at' => current_time( 'mysql' ),
						),
						array( 'id' => $qid )
					);
					self::$pendingPostCountCache = null;
					$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'error' => $fetchErrMsg );
					continue;
				}

				if ( empty( $dirtyH ) && ! $isRetr ) {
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

				$dirtyItems = array();
				if ( $isRetr ) {
					$allHashes  = array_column( $bundle['segments'], 'seg_hash' );
					$segDetails = $forceL ? array() : BundleStore::getSegmentsDetail( $lang, $allHashes );
					foreach ( $bundle['segments'] as $seg ) {
						$h = $seg['seg_hash'];
						if ( ! $forceL && isset( $segDetails[ $h ] ) && (int) $segDetails[ $h ]['status'] >= 2 ) {
							continue;
						}
						$dirtyItems[] = $seg;
					}
					if ( empty( $dirtyItems ) ) {
						$wpdb->update(
							$qTbl,
							array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
							array( 'id' => $qid )
						);
						self::$pendingPostCountCache = null;
						++$processed;
						$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => 0, 'note' => 'all_locked_protected' );
						continue;
					}
				} else {
					$dirtySet = array_flip( $dirtyH );
					foreach ( $bundle['segments'] as $seg ) {
						if ( isset( $dirtySet[ $seg['seg_hash'] ] ) ) {
							$dirtyItems[] = $seg;
						}
					}
				}

				$summary    = $post->post_title . ' (' . $bundle['source_url'] . ')';
				$savedTotal = 0;
				$onChunk    = static function ( array $chunkTranslations, array $chunkItems ) use ( $lang, $postId, $forceL, &$savedTotal ): void {
					$chunkToSave = array();
					foreach ( $chunkItems as $seg ) {
						$h = $seg['seg_hash'];
						if ( isset( $chunkTranslations[ $h ] ) ) {
							$chunkToSave[] = array(
								'seg_hash'   => $h,
								'ctx'        => $seg['ctx'],
								'source'     => $seg['source'],
								'translated' => $chunkTranslations[ $h ],
							);
						}
					}
					if ( ! empty( $chunkToSave ) ) {
						$cSave       = BundleStore::saveSegments( $lang, $chunkToSave, $postId, 1, $forceL, false );
						$savedTotal += (int) ( $cSave['saved'] ?? 0 );
					}
				};
				$res = LlmClient::translateBundle( $lang, $dirtyItems, $summary, array(), $onChunk );

				if ( $savedTotal > 0 ) {
					BundleStore::compileSnapshot( $lang, 0 );
				}

				if ( ! $res['ok'] ) {
					if ( $savedTotal > 0 ) {
						$partialOpts = array(
							'fetch_source'    => (string) ( $bundle['fetch_source'] ?? 'loopback' ),
							'fetch_http_code' => (int) ( $bundle['fetch_http_code'] ?? 200 ),
							'fetch_ok'        => true,
						);
						DomExtractor::extractBundle( $postId, '', array( $lang ), (string) ( $bundle['raw_html'] ?? '' ), true, $partialOpts );
						CacheBridge::purgePost( $postId, array( $lang ) );
					}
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
					$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => $savedTotal, 'error' => $res['error'] );
					continue;
				}

				// O2: Reuse already-fetched HTML for post-translation recheck (0 redundant HTTP requests).
				$recheckOpts = array(
					'fetch_source'    => (string) ( $bundle['fetch_source'] ?? 'loopback' ),
					'fetch_http_code' => (int) ( $bundle['fetch_http_code'] ?? 200 ),
					'fetch_ok'        => true,
				);
				$recheck   = DomExtractor::extractBundle( $postId, '', array( $lang ), (string) ( $bundle['raw_html'] ?? '' ), true, $recheckOpts );
				$recheckSt = $recheck['lang_status'][ $lang ] ?? array();
				CacheBridge::purgePost( $postId, array( $lang ) );

				$recheckTotal  = (int) ( $recheckSt['total'] ?? 0 );
				$recheckDirty  = (int) ( $recheckSt['dirty_count'] ?? 0 );
				$recheckFetch  = ! empty( $recheck['fetch_ok'] ) && $recheckTotal > 0;
				$recheckPct    = isset( $recheckSt['coverage_pct'] ) ? (float) $recheckSt['coverage_pct'] : 0.0;
				$isComplete    = $recheckFetch && 0 === $recheckDirty;
				$dirtyTotal    = count( $dirtyItems );
				$savedCount    = $savedTotal;
				$rejectedCount = (int) ( $res['rejected'] ?? 0 );
				$minRewrite    = (int) ceil( $dirtyTotal * 0.95 );
				$retranslateOk = ! $isRetr || ( 0 === $rejectedCount && $savedCount >= $minRewrite );

				if ( $isComplete && $retranslateOk ) {
					$wpdb->update(
						$qTbl,
						array( 'status' => 'done', 'last_error' => null, 'updated_at' => current_time( 'mysql' ) ),
						array( 'id' => $qid )
					);
					self::$pendingPostCountCache = null;
					++$processed;
					$details[] = array(
						'post_id'      => $postId,
						'lang'         => $lang,
						'saved'        => $savedTotal,
						'repaired'     => (int) ( $res['repaired'] ?? 0 ),
						'coverage_pct' => $recheckPct,
					);
				} else {
					$errMsg = ! $recheckFetch
						? sprintf( 'Recheck fetch failed (%s): %s', (string) ( $recheck['fetch_source'] ?? 'failed' ), (string) ( $recheck['fetch_error'] ?: 'empty HTML' ) )
						: ( ( $isRetr && ! $retranslateOk )
							? sprintf( 'Incomplete retranslation: saved %d/%d segments (%d rejected by integrity check)', $savedCount, $dirtyTotal, $rejectedCount )
							: sprintf( 'Incomplete LLM translation: %d dirty segments remain (%.1f%%)', $recheckDirty, $recheckPct ) );
					$wpdb->update(
						$qTbl,
						array( 'status' => 'failed', 'last_error' => $errMsg, 'updated_at' => current_time( 'mysql' ) ),
						array( 'id' => $qid )
					);
					self::$pendingPostCountCache = null;
					$details[] = array( 'post_id' => $postId, 'lang' => $lang, 'saved' => $savedTotal, 'error' => $errMsg );
				}
			}

			$remSummary   = self::getPendingSummary( 1 );
			$remPosts     = (int) ( $remSummary['pending_posts'] ?? 0 );
			$remJobs      = (int) ( $remSummary['pending_jobs'] ?? 0 );
			$remExhausted = (int) ( $remSummary['exhausted_failed'] ?? 0 );
			if ( 0 === $remPosts && class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
				Notifier::onQueueDrained();
			}
			if ( 0 === $remPosts && class_exists( __NAMESPACE__ . '\\UpgradeAuditor' ) ) {
				UpgradeAuditor::markAutoRepairedIfClean();
			}

			return array(
				'ok'               => true,
				'processed'        => $processed,
				'remaining_posts'  => $remPosts,
				'remaining_jobs'   => $remJobs,
				'exhausted_failed' => $remExhausted,
				'details'          => $details,
				'message'          => sprintf( '本轮推进完成 %d 项，剩余待译 %d 项（%d 篇）。', $processed, $remJobs, $remPosts ),
			);
		} finally {
			if ( $hasTransients ) {
				delete_transient( 'evot_queue_lock' );
			}
		}
	}

	/**
	 * Enqueue a published post (or all configured types when $post_id === 0) for semantic re-translation under updated tone/glossary rules.
	 * Protects human-locked `status=2` segments unless `$includeLocked` is explicitly true.
	 *
	 * @param int               $post_id       Post ID (0 = scan configured auto_translate_types).
	 * @param array<int,string> $langs         Target languages (empty = active target_langs).
	 * @param bool              $includeLocked Whether to overwrite `status=2` human-locked segments.
	 * @return array<string,mixed>
	 */
	public static function enqueueRetranslate( int $post_id = 0, array $langs = array(), bool $includeLocked = false ): array {
		$activeLangs = Options::targetLangs();
		if ( empty( $activeLangs ) ) {
			return array( 'ok' => false, 'enqueued' => 0, 'langs' => array(), 'message' => '尚未启用任何目标语种。' );
		}
		if ( ! empty( $langs ) ) {
			$requested   = array_values( array_unique( array_filter( array_map( 'sanitize_key', $langs ) ) ) );
			$targetLangs = array_values( array_intersect( $activeLangs, $requested ) );
			if ( empty( $targetLangs ) ) {
				return array( 'ok' => false, 'enqueued' => 0, 'langs' => array(), 'message' => '所选语种未在站点目标语种中启用。' );
			}
		} else {
			$targetLangs = $activeLangs;
		}
		$reason = $includeLocked ? 'retranslate_all' : 'retranslate';
		if ( $post_id > 0 ) {
			$post = function_exists( 'get_post' ) ? get_post( $post_id ) : null;
			if ( ! $post || ! is_object( $post ) || 'publish' !== (string) ( $post->post_status ?? '' ) ) {
				return array( 'ok' => false, 'enqueued' => 0, 'langs' => $targetLangs, 'message' => '指定页面不存在或尚未发布，无法加入重翻队列。' );
			}
			$added = self::enqueuePost( $post_id, $targetLangs, $reason );
			if ( $added > 0 ) {
				self::scheduleCron();
			}
			return array(
				'ok'       => true,
				'enqueued' => $added,
				'langs'    => $targetLangs,
				'message'  => sprintf( '已将该页 %d 项语种任务加入重翻队列（%s）。', $added, $includeLocked ? '含人工锁覆盖' : '已保护人工锁定译文' ),
			);
		}
		$types = (array) Options::get( 'auto_translate_types', array( 'post', 'page' ) );
		$ids   = get_posts(
			array(
				'post_type'      => $types ? $types : array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 2000,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$added = 0;
		foreach ( (array) $ids as $pid ) {
			$added += self::enqueuePost( (int) $pid, $targetLangs, $reason );
		}
		if ( $added > 0 ) {
			self::scheduleCron();
		}
		return array(
			'ok'       => true,
			'enqueued' => $added,
			'langs'    => $targetLangs,
			'message'  => sprintf( '已将 %d 项全站重翻任务加入队列（%s）。', $added, $includeLocked ? '含人工锁覆盖' : '已保护人工锁定译文' ),
		);
	}
}
