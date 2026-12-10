<?php
/**
 * Full-featured REST API (`/wp-json/evolutiontranslate/v1/*`) for:
 *  - Antigravity / Claude Code / Cursor zero-API-cost remote site takeover (`X-EvolutionTranslate-Key`)
 *  - WP Admin V3 Three-Column Translation Studio, Media/PDF Overrides, Queue & Settings management (`X-WP-Nonce`)
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class Rest {

	const NS                 = 'evolutiontranslate/v1';
	const RATE_LIMIT_MAX     = 15;
	const RATE_LIMIT_WINDOW  = 600; // 10 minutes.
	const RATE_LIMIT_LOCKOUT = 900; // 15 minutes.

	/**
	 * Register REST API routes and no-store security headers.
	 */
	public static function boot(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'registerRoutes' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'addSecurityHeaders' ), 10, 3 );
	}

	/**
	 * Attach strict non-cacheable security headers to every EvolutionTranslate REST response
	 * so reverse proxies / CDNs never cache authenticated payloads or masked settings.
	 *
	 * @param \WP_HTTP_Response|\WP_REST_Response $result  Response object.
	 * @param \WP_REST_Server                     $server  REST server instance.
	 * @param \WP_REST_Request                    $request Request object.
	 * @return \WP_HTTP_Response|\WP_REST_Response
	 */
	public static function addSecurityHeaders( $result, $server, $request ) {
		if ( is_object( $request ) && method_exists( $request, 'get_route' ) && is_object( $result ) && method_exists( $result, 'header' ) ) {
			$route = (string) $request->get_route();
			if ( 0 === strpos( $route, '/' . self::NS ) ) {
				$result->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, private' );
				$result->header( 'X-Content-Type-Options', 'nosniff' );
				$result->header( 'X-Robots-Tag', 'noindex, nofollow' );
			}
		}
		return $result;
	}

	/**
	 * Resolve client IP conservatively (uses Cloudflare `CF-Connecting-IP` only when `CF-Ray` is present alongside a valid IP; otherwise `REMOTE_ADDR`).
	 */
	public static function clientIp(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '';
		if ( ! empty( $_SERVER['HTTP_CF_RAY'] ) && ! empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			$cfIp = trim( (string) $_SERVER['HTTP_CF_CONNECTING_IP'] );
			if ( false !== filter_var( $cfIp, FILTER_VALIDATE_IP ) ) {
				return $cfIp;
			}
		}
		return false !== filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '0.0.0.0';
	}

	/**
	 * Permission callback: allow logged-in `manage_options` admins OR hardened `X-EvolutionTranslate-Key` header
	 * (enforces remote toggle, optional IP/CIDR allowlist, brute-force 429 rate limiting, and `hash_equals`).
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return bool|\WP_Error
	 */
	public static function checkAuth( \WP_REST_Request $request ) {
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( ! Options::get( 'remote_api_enabled', 1 ) ) {
			return new \WP_Error(
				'evot_remote_disabled',
				'Remote X-EvolutionTranslate-Key takeover is disabled in plugin security settings.',
				array( 'status' => 403 )
			);
		}

		$ip        = self::clientIp();
		$allowlist = (string) Options::get( 'remote_api_ip_allowlist', '' );
		if ( '' !== trim( $allowlist ) && ! Options::ipMatchesAllowlist( $ip, $allowlist ) ) {
			return new \WP_Error(
				'evot_ip_forbidden',
				'Client IP is not permitted by EvolutionTranslate remote API allowlist.',
				array( 'status' => 403 )
			);
		}

		$rlKey  = 'evot_rl_' . substr( sha1( $ip ), 0, 16 );
		$rlData = function_exists( 'get_transient' ) ? get_transient( $rlKey ) : false;
		$now    = time();
		if ( is_array( $rlData ) && ! empty( $rlData['locked_until'] ) && (int) $rlData['locked_until'] > $now ) {
			$retryAfter = max( 1, (int) $rlData['locked_until'] - $now );
			return new \WP_Error(
				'evot_rate_limited',
				'Too many failed authentication attempts. Please retry later.',
				array(
					'status'      => 429,
					'retry_after' => $retryAfter,
				)
			);
		}

		$provided = trim( (string) $request->get_header( 'X-EvolutionTranslate-Key' ) );
		if ( '' === $provided ) {
			$auth = trim( (string) $request->get_header( 'Authorization' ) );
			if ( 0 === stripos( $auth, 'Bearer ' ) ) {
				$provided = trim( substr( $auth, 7 ) );
			}
		}

		$expected = (string) Options::get( 'api_key', '' );
		if ( '' !== $expected && strlen( $expected ) >= 32 && '' !== $provided && hash_equals( $expected, $provided ) ) {
			if ( is_array( $rlData ) && function_exists( 'delete_transient' ) ) {
				delete_transient( $rlKey );
			}
			return true;
		}

		// Record failed attempt in transient sliding window to stop brute-force probing.
		if ( function_exists( 'set_transient' ) ) {
			$fails = ( is_array( $rlData ) && (int) ( $rlData['window_start'] ?? 0 ) > ( $now - self::RATE_LIMIT_WINDOW ) )
				? ( (int) ( $rlData['fails'] ?? 0 ) + 1 )
				: 1;
			$windowStart = ( is_array( $rlData ) && $fails > 1 ) ? (int) ( $rlData['window_start'] ?? $now ) : $now;
			$lockedUntil = ( $fails >= self::RATE_LIMIT_MAX ) ? ( $now + self::RATE_LIMIT_LOCKOUT ) : 0;
			set_transient(
				$rlKey,
				array(
					'fails'        => $fails,
					'window_start' => $windowStart,
					'locked_until' => $lockedUntil,
				),
				max( self::RATE_LIMIT_WINDOW, self::RATE_LIMIT_LOCKOUT )
			);
		}

		return new \WP_Error(
			'evot_forbidden',
			'Missing or invalid X-EvolutionTranslate-Key header (or admin capability).',
			array( 'status' => 403 )
		);
	}

	/**
	 * Register all 24 REST endpoints.
	 */
	public static function registerRoutes(): void {
		$auth = array( __CLASS__, 'checkAuth' );

		register_rest_route(
			self::NS,
			'/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getStatus' ),
			)
		);

		register_rest_route(
			self::NS,
			'/settings',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $auth,
					'callback'            => array( __CLASS__, 'getSettings' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $auth,
					'callback'            => array( __CLASS__, 'updateSettings' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/rollback',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postRollback' ),
			)
		);

		register_rest_route(
			self::NS,
			'/pages',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getPages' ),
			)
		);

		register_rest_route(
			self::NS,
			'/batches',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getBatches' ),
			)
		);

		register_rest_route(
			self::NS,
			'/inspector',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getInspector' ),
			)
		);

		register_rest_route(
			self::NS,
			'/push',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postPush' ),
			)
		);

		register_rest_route(
			self::NS,
			'/media',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postMediaOverrides' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getQueue' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue/pending',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getQueuePending' ),
			)
		);

		register_rest_route(
			self::NS,
			'/notify/test',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postNotifyTest' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue/enqueue',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postQueueEnqueue' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue/run',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postQueueRun' ),
			)
		);

		register_rest_route(
			self::NS,
			'/queue/retranslate',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postQueueRetranslate' ),
			)
		);

		register_rest_route(
			self::NS,
			'/llm/preview',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postLlmPreview' ),
			)
		);

		register_rest_route(
			self::NS,
			'/snapshots/compile',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postCompileSnapshots' ),
			)
		);

		register_rest_route(
			self::NS,
			'/snapshots/rebuild',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postRebuildSnapshots' ),
			)
		);

		register_rest_route(
			self::NS,
			'/audit/run',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postAuditRun' ),
			)
		);

		register_rest_route(
			self::NS,
			'/audit/status',
			array(
				'methods'             => 'GET',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'getAuditStatus' ),
			)
		);

		register_rest_route(
			self::NS,
			'/audit/tick',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postAuditTick' ),
			)
		);

		register_rest_route(
			self::NS,
			'/audit/ignore-attr',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postAuditIgnoreAttr' ),
			)
		);

		register_rest_route(
			self::NS,
			'/import-trp',
			array(
				array(
					'methods'             => 'GET',
					'permission_callback' => $auth,
					'callback'            => array( __CLASS__, 'getImportTrpPreview' ),
				),
				array(
					'methods'             => 'POST',
					'permission_callback' => $auth,
					'callback'            => array( __CLASS__, 'postImportTrp' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/test-llm',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postTestLlm' ),
			)
		);

		register_rest_route(
			self::NS,
			'/profile/detect',
			array(
				'methods'             => 'POST',
				'permission_callback' => $auth,
				'callback'            => array( __CLASS__, 'postDetectProfile' ),
			)
		);
	}

	/**
	 * 1) GET `/status`: Telemetry, coverage, 95% gate summary, and sister plugin status.
	 */
	public static function getStatus(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'ok'              => true,
				'version'         => EVOT_VERSION,
				'enabled'         => (bool) Options::get( 'enabled', 1 ),
				'source_lang'     => Router::sourceLang(),
				'target_langs'    => Options::targetLangs(),
				'indexation_gate' => (int) Options::get( 'indexation_gate_pct', 95 ),
				'llm_configured'  => LlmClient::isConfigured(),
				'evolution_cache' => CacheBridge::isEvolutionCacheActive(),
				'notify_mode'     => (string) Options::get( 'notify_mode', 'daily' ),
				'pending_posts'   => QueueWorker::countPendingPosts(),
				'upgrade_audit'   => class_exists( __NAMESPACE__ . '\\UpgradeAuditor' ) ? UpgradeAuditor::getSummary() : array(),
				'stats'           => BundleStore::stats(),
			),
			200
		);
	}

	/**
	 * 2) GET `/settings`: Return sanitized settings with secrets masked.
	 */
	public static function getSettings(): \WP_REST_Response {
		$s = Options::all();
		if ( ! empty( $s['llm_api_key'] ) ) {
			$s['llm_api_key'] = 'sk-••••••••' . substr( (string) $s['llm_api_key'], -4 );
		}
		if ( ! empty( $s['api_key'] ) ) {
			$s['api_key_masked'] = substr( (string) $s['api_key'], 0, 10 ) . '••••••••' . substr( (string) $s['api_key'], -4 );
		}
		unset( $s['api_key'] );
		return new \WP_REST_Response( array( 'ok' => true, 'settings' => $s ), 200 );
	}

	/**
	 * 3) POST `/settings`: Atomically patch plugin settings (supports `rotate_api_key=1`).
	 */
	public static function updateSettings( \WP_REST_Request $request ): \WP_REST_Response {
		$params = (array) $request->get_json_params();
		if ( empty( $params ) ) {
			$params = (array) $request->get_body_params();
		}
		if ( ! empty( $params['rotate_api_key'] ) ) {
			$newKey = Options::rotateKey();
			return new \WP_REST_Response( array( 'ok' => true, 'rotated' => true, 'api_key' => $newKey ), 200 );
		}
		$updated = Options::patch( $params );
		unset( $updated['api_key'], $updated['llm_api_key'] );
		return new \WP_REST_Response( array( 'ok' => true, 'settings' => $updated ), 200 );
	}

	/**
	 * 4) POST `/rollback`: Restore previous settings snapshot.
	 */
	public static function postRollback(): \WP_REST_Response {
		$restored = Options::rollback();
		if ( null === $restored ) {
			return new \WP_REST_Response( array( 'ok' => false, 'error' => 'No snapshot available to roll back.' ), 404 );
		}
		unset( $restored['api_key'], $restored['llm_api_key'] );
		return new \WP_REST_Response( array( 'ok' => true, 'settings' => $restored ), 200 );
	}

	/**
	 * 5) GET `/pages`: List published pages/posts with per-language coverage & 95% gate status.
	 */
	public static function getPages( \WP_REST_Request $request ): \WP_REST_Response {
		$type   = sanitize_key( (string) $request->get_param( 'post_type' ) );
		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		$limit  = max( 1, min( 100, (int) ( $request->get_param( 'limit' ) ?: 40 ) ) );
		$page   = max( 1, (int) ( $request->get_param( 'page' ) ?: 1 ) );

		$pubTypes = get_post_types( array( 'public' => true ), 'names' );
		unset( $pubTypes['attachment'] );
		$queryTypes = ( '' !== $type && isset( $pubTypes[ $type ] ) ) ? array( $type ) : array_values( $pubTypes );

		$q = new \WP_Query(
			array(
				'post_type'      => $queryTypes,
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'paged'          => $page,
				's'              => $search,
				'orderby'        => array(
					'post_type' => 'ASC',
					'modified'  => 'DESC',
				),
			)
		);

		$targets = Options::targetLangs();
		$gate    = (int) Options::get( 'indexation_gate_pct', 95 );
		$items   = array();

		foreach ( $q->posts as $p ) {
			$pid   = (int) $p->ID;
			$perm  = (string) get_permalink( $pid );
			$lInfo = array();
			foreach ( $targets as $lc ) {
				$pct          = BundleStore::getCoverage( $lc, $pid );
				$lInfo[ $lc ] = array(
					'coverage_pct' => $pct,
					'indexable'    => ( $gate <= 0 || $pct >= (float) $gate ),
					'url'          => Router::urlForLang( $perm, $lc ),
				);
			}
			$items[] = array(
				'post_id'   => $pid,
				'post_type' => $p->post_type,
				'title'     => '' !== $p->post_title ? $p->post_title : '(Untitled #' . $pid . ')',
				'url'       => $perm,
				'path'      => (string) parse_url( $perm, PHP_URL_PATH ),
				'modified'  => $p->post_modified,
				'languages' => $lInfo,
			);
		}

		return new \WP_REST_Response(
			array(
				'ok'          => true,
				'total'       => (int) $q->found_posts,
				'total_pages' => (int) $q->max_num_pages,
				'page'        => $page,
				'gate_pct'    => $gate,
				'items'       => $items,
			),
			200
		);
	}

	/**
	 * 6) GET `/batches`: Pull structured page semantic bundles for Antigravity bulk translation.
	 */
	public static function getBatches( \WP_REST_Request $request ): \WP_REST_Response {
		$langReq   = sanitize_key( (string) $request->get_param( 'lang' ) );
		$postIdReq = (int) $request->get_param( 'post_id' );
		$limit     = max( 1, min( 20, (int) ( $request->get_param( 'limit' ) ?: 5 ) ) );
		$onlyDirty = '0' !== (string) $request->get_param( 'only_dirty' );
		$isAllLang = ( '' === $langReq || 'all' === $langReq );

		$targets = ( ! $isAllLang && in_array( $langReq, Options::targetLangs(), true ) )
			? array( $langReq )
			: Options::targetLangs();

		if ( $postIdReq > 0 ) {
			$postIds = array( $postIdReq );
		} else {
			$pubTypes = get_post_types( array( 'public' => true ), 'names' );
			unset( $pubTypes['attachment'] );
			$postIds = get_posts(
				array(
					'post_type'      => array_values( $pubTypes ),
					'post_status'    => 'publish',
					'posts_per_page' => 60,
					'fields'         => 'ids',
					'orderby'        => 'ID',
					'order'          => 'ASC',
				)
			);
		}

		$bundles      = array();
		$clearedQueue = false;
		foreach ( $postIds as $pid ) {
			$pid = (int) $pid;
			$b   = DomExtractor::extractBundle( $pid, '', $targets );
			foreach ( $b['lang_status'] as $lc => $st ) {
				if ( (int) ( $st['total'] ?? 0 ) > 0 && 0 === (int) ( $st['dirty_count'] ?? 0 ) ) {
					if ( QueueWorker::markPostLangDone( $pid, (string) $lc ) > 0 ) {
						$clearedQueue = true;
					}
				}
			}
			if ( $onlyDirty ) {
				$hasDirty = false;
				foreach ( $b['lang_status'] as $st ) {
					if ( ! empty( $st['dirty_count'] ) ) {
						$hasDirty = true;
						break;
					}
				}
				if ( ! $hasDirty ) {
					continue;
				}
			}
			$bundles[] = $b;
			if ( count( $bundles ) >= $limit ) {
				break;
			}
		}

		if ( $clearedQueue && QueueWorker::countPendingPosts( true ) === 0 && class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
			Notifier::onQueueDrained();
		}

		// v1.4.0: If registered JS UI strings exist and weren't already covered via homepage bundle, append a virtual `post_id = 0` js_ui bundle.
		$jsStrings = class_exists( __NAMESPACE__ . '\\FormBridge' ) ? FormBridge::allRegisteredStrings() : array();
		if ( ! empty( $jsStrings ) && ( $postIdReq <= 0 || '1' === (string) $request->get_param( 'include_js' ) ) ) {
			$alreadyHasJs = false;
			foreach ( $bundles as $eb ) {
				foreach ( (array) ( $eb['segments'] ?? array() ) as $eseg ) {
					if ( 'js_ui' === ( $eseg['ctx'] ?? '' ) ) {
						$alreadyHasJs = true;
						break 2;
					}
				}
			}
			if ( ! $alreadyHasJs ) {
				$jsSegs   = array();
				$jsStatus = array();
				foreach ( $jsStrings as $jsText ) {
					$norm = BundleStore::normalize( $jsText );
					if ( '' === $norm || Glossary::isNonTranslatableToken( $norm ) ) {
						continue;
					}
					$jh       = sha1( $norm );
					$jsSegs[] = array(
						'seg_hash' => $jh,
						'ctx'      => 'js_ui',
						'track'    => 'semantic',
						'source'   => $norm,
					);
				}
				if ( ! empty( $jsSegs ) ) {
					$hasDirtyJs = false;
					foreach ( $targets as $lc ) {
						$map   = BundleStore::loadRenderMap( $lc, 0 );
						$dirty = array();
						$done  = 0;
						foreach ( $jsSegs as $jseg ) {
							if ( isset( $map[ $jseg['seg_hash'] ] ) && '' !== trim( $map[ $jseg['seg_hash'] ] ) ) {
								++$done;
							} else {
								$dirty[] = $jseg['seg_hash'];
							}
						}
						if ( ! empty( $dirty ) ) {
							$hasDirtyJs = true;
						}
						$tot            = count( $jsSegs );
						$jsStatus[ $lc ] = array(
							'total'        => $tot,
							'translated'   => $done,
							'dirty_count'  => count( $dirty ),
							'coverage_pct' => $tot > 0 ? round( ( $done / $tot ) * 100, 1 ) : 100.0,
							'indexable'    => true,
							'dirty_hashes' => $dirty,
						);
					}
					if ( ! $onlyDirty || $hasDirtyJs ) {
						$jsUnion   = array();
						$jsMissing = array();
						foreach ( $jsStatus as $jlc => $jst ) {
							$jdh               = (array) ( $jst['dirty_hashes'] ?? array() );
							$jsMissing[ $jlc ] = $jdh;
							foreach ( $jdh as $jh ) {
								$jsUnion[ $jh ] = true;
							}
						}
						$bundles[] = array(
							'post_id'             => 0,
							'source_url'          => home_url( '/' ),
							'source_lang'         => Router::sourceLang(),
							'indexation_gate_pct' => (int) Options::get( 'indexation_gate_pct', 95 ),
							'brand_context'       => (string) Options::get( 'brand_context', '' ),
							'protected'           => Glossary::protectedTerms(),
							'segment_count'       => count( $jsSegs ),
							'segments'            => $jsSegs,
							'media_assets'        => array(),
							'lang_status'         => $jsStatus,
							'dirty_hashes_union'  => array_keys( $jsUnion ),
							'missing_by_lang'     => $jsMissing,
						);
					}
				}
			}
		}

		$rules = array();
		foreach ( $targets as $lc ) {
			$rules[ $lc ] = Glossary::buildPromptRules( $lc );
		}

		return new \WP_REST_Response(
			array(
				'ok'           => true,
				'lang_mode'    => $isAllLang ? 'all' : ( $targets[0] ?? 'all' ),
				'target_langs' => $targets,
				'prompt_rules' => $rules,
				'count'        => count( $bundles ),
				'bundles'      => $bundles,
			),
			200
		);
	}

	/**
	 * 7) GET `/inspector`: Detailed single-page payload for the V3 3-Column Admin Translation Studio.
	 */
	public static function getInspector( \WP_REST_Request $request ): \WP_REST_Response {
		$postId = (int) $request->get_param( 'post_id' );
		$lang   = sanitize_key( (string) $request->get_param( 'lang' ) );
		$langs  = Options::targetLangs();
		if ( '' === $lang || ! in_array( $lang, $langs, true ) ) {
			$lang = $langs ? $langs[0] : 'es';
		}

		$bundle  = DomExtractor::extractBundle( $postId, '', array( $lang ) );
		$map     = BundleStore::loadRenderMap( $lang, $postId );
		$hashes  = array_column( $bundle['segments'], 'seg_hash' );
		$details = BundleStore::getSegmentsDetail( $lang, $hashes );
		$mOver   = BundleStore::loadMediaMap( $lang, $postId );

		$rows        = array();
		$skuHits     = array();
		$protectedLs = Glossary::protectedTerms();

		foreach ( $bundle['segments'] as $seg ) {
			$h   = $seg['seg_hash'];
			$src = (string) $seg['source'];
			$dst = isset( $details[ $h ] ) ? $details[ $h ]['translated'] : ( $map[ $h ] ?? '' );
			$st  = isset( $details[ $h ] ) ? (int) $details[ $h ]['status'] : ( '' !== $dst ? 1 : 0 );

			if ( preg_match_all( '/\b[A-Z]{1,3}\d{2,5}[A-Z0-9]*\b|\b(?:20GP|40GP|40HQ)\b/', $src, $sm ) ) {
				foreach ( $sm[0] as $sCode ) {
					$skuHits[ $sCode ] = true;
				}
			}
			foreach ( $protectedLs as $pt ) {
				if ( '' !== $pt && false !== stripos( $src, $pt ) ) {
					$skuHits[ $pt ] = true;
				}
			}

			$rows[] = array(
				'seg_hash'   => $h,
				'ctx'        => $seg['ctx'],
				'track'      => $seg['track'],
				'source'     => $src,
				'translated' => $dst,
				'status'     => $st,
			);
		}

		$mediaRows = array();
		foreach ( $bundle['media_assets'] as $asset ) {
			$sUrl        = $asset['source_url'];
			$mediaRows[] = array(
				'media_type' => $asset['media_type'],
				'label'      => $asset['label'],
				'source_url' => $sUrl,
				'target_url' => $mOver[ $sUrl ] ?? '',
			);
		}

		return new \WP_REST_Response(
			array(
				'ok'           => true,
				'post_id'      => $bundle['post_id'],
				'source_url'   => $bundle['source_url'],
				'target_url'   => Router::urlForLang( $bundle['source_url'], $lang ),
				'lang'         => $lang,
				'lang_status'  => $bundle['lang_status'][ $lang ] ?? array(),
				'gate_pct'     => $bundle['indexation_gate_pct'],
				'glossary_hit' => array_keys( $skuHits ),
				'rows'         => $rows,
				'media'        => $mediaRows,
			),
			200
		);
	}

	/**
	 * 8) POST `/push`: Save translations, recalculate 95% Gate coverage, compile O(1) snapshots & purge cache!
	 *
	 * Accepts either:
	 *  - Single-language payload: `{lang: "es", post_id: 12, status: 2, segments: [{seg_hash, ctx, source, translated, status}], raw_html?: "..."}`
	 *  - Multi-page/multi-lang batch: `{batches: [{lang: "es", post_id: 12, segments: [...]}]}`
	 */
	public static function postPush( \WP_REST_Request $request ): \WP_REST_Response {
		$data    = (array) $request->get_json_params();
		$batches = isset( $data['batches'] ) && is_array( $data['batches'] ) ? $data['batches'] : array( $data );

		$totalSaved     = 0;
		$results        = array();
		$allPurgedUrls  = array();

		foreach ( $batches as $b ) {
			if ( ! is_array( $b ) ) {
				continue;
			}
			$lang    = sanitize_key( (string) ( $b['lang'] ?? '' ) );
			$postId  = isset( $b['post_id'] ) ? (int) $b['post_id'] : 0;
			$status  = isset( $b['status'] ) ? max( 1, min( 2, (int) $b['status'] ) ) : 2;
			$force   = ! isset( $b['force_overwrite'] ) || ! empty( $b['force_overwrite'] );
			$items   = isset( $b['segments'] ) && is_array( $b['segments'] ) ? $b['segments'] : array();
			$rawHtml = isset( $b['raw_html'] ) && is_string( $b['raw_html'] ) ? $b['raw_html'] : '';

			if ( '' === $lang || null === Languages::get( $lang ) || empty( $items ) ) {
				continue;
			}

			$res         = BundleStore::saveSegments( $lang, $items, $postId, $status, $force );
			$totalSaved += $res['saved'];

			// Re-verify post coverage so 95% Indexation Gate flips automatically!
			$covInfo = array();
			if ( $postId > 0 || '' !== $rawHtml ) {
				$recheck = DomExtractor::extractBundle( $postId, '', array( $lang ), $rawHtml );
				$covInfo = $recheck['lang_status'][ $lang ] ?? array();
			}

			$purgedUrls = array();
			if ( $postId > 0 ) {
				$canMarkDone = empty( $covInfo )
					|| ! empty( $covInfo['indexable'] )
					|| ( (int) ( $covInfo['total'] ?? 0 ) > 0 && 0 === (int) ( $covInfo['dirty_count'] ?? 0 ) );
				if ( $canMarkDone ) {
					QueueWorker::markPostLangDone( $postId, $lang );
				}
				$purgedUrls = CacheBridge::purgePost( $postId, array( $lang ) );
				foreach ( $purgedUrls as $pu ) {
					$allPurgedUrls[] = $pu;
				}
			} else {
				CacheBridge::purgeAll();
			}

			$results[] = array(
				'lang'           => $lang,
				'post_id'        => $postId,
				'saved'          => $res['saved'],
				'skipped_locked' => $res['skipped_locked'],
				'coverage'       => $covInfo,
				'purged_urls'    => $purgedUrls,
			);
		}

		// If the queue is now fully cleared, reset pending email debounce state and close open audit notice cleanly.
		if ( QueueWorker::countPendingPosts( true ) === 0 ) {
			if ( class_exists( __NAMESPACE__ . '\\Notifier' ) ) {
				Notifier::onQueueDrained();
			}
			if ( class_exists( __NAMESPACE__ . '\\UpgradeAuditor' ) ) {
				UpgradeAuditor::markAutoRepairedIfClean();
			}
		}

		return new \WP_REST_Response(
			array(
				'ok'          => true,
				'total_saved' => $totalSaved,
				'purged_urls' => array_values( array_unique( $allPurgedUrls ) ),
				'results'     => $results,
			),
			200
		);
	}

	/**
	 * 9) POST `/media`: Save per-language image / PDF brochure overrides (Q13) & purge page cache.
	 */
	public static function postMediaOverrides( \WP_REST_Request $request ): \WP_REST_Response {
		$data   = (array) $request->get_json_params();
		$lang   = sanitize_key( (string) ( $data['lang'] ?? '' ) );
		$postId = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
		$items  = isset( $data['items'] ) && is_array( $data['items'] ) ? $data['items'] : array();

		if ( '' === $lang || null === Languages::get( $lang ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'error' => 'Invalid target language.' ), 400 );
		}

		$res = BundleStore::saveMediaOverrides( $lang, $postId, $items );
		if ( $postId > 0 ) {
			CacheBridge::purgePost( $postId, array( $lang ) );
		} else {
			CacheBridge::purgeAll();
		}

		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'lang'    => $lang,
				'post_id' => $postId,
				'saved'   => $res['saved'],
				'deleted' => $res['deleted'],
			),
			200
		);
	}

	/**
	 * 10) GET `/queue`: List recent translation queue jobs.
	 */
	public static function getQueue( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$qTbl  = $wpdb->prefix . 'evot_queue';
		$limit = max( 1, min( 100, (int) ( $request->get_param( 'limit' ) ?: 25 ) ) );
		$rows  = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$qTbl} ORDER BY updated_at DESC LIMIT %d", $limit ),
			ARRAY_A
		);
		$out = array();
		foreach ( (array) $rows as $r ) {
			$pid          = (int) $r['post_id'];
			$r['title']   = (string) get_the_title( $pid );
			$r['url']     = (string) get_permalink( $pid );
			$out[]        = $r;
		}
		return new \WP_REST_Response( array( 'ok' => true, 'items' => $out ), 200 );
	}

	/**
	 * 10b) GET `/queue/pending`: Millisecond-fast incremental heartbeat for scheduled AI agents (Mode A).
	 * Returns grouped pending posts + missing languages without scanning full-site DOM.
	 */
	public static function getQueuePending( \WP_REST_Request $request ): \WP_REST_Response {
		// Lightweight (<5ms, 15-min throttled) theme PHP template fingerprint check so Mode A patrols catch new theme buttons/H1s.
		$themeCheck = QueueWorker::checkThemeFingerprint( false );
		$limit      = max( 1, min( 500, (int) ( $request->get_param( 'limit' ) ?: 100 ) ) );
		$summary    = QueueWorker::getPendingSummary( $limit );
		return new \WP_REST_Response(
			array(
				'ok'               => true,
				'site_url'         => home_url( '/' ),
				'source_lang'      => Router::sourceLang(),
				'target_langs'     => Options::targetLangs(),
				'pending_posts'    => (int) $summary['pending_posts'],
				'pending_jobs'     => (int) $summary['pending_jobs'],
				'exhausted_failed' => (int) ( $summary['exhausted_failed'] ?? 0 ),
				'digest_hash'      => (string) $summary['digest_hash'],
				'theme_changed'    => ! empty( $themeCheck['changed'] ),
				'upgrade_audit'    => class_exists( __NAMESPACE__ . '\\UpgradeAuditor' ) ? UpgradeAuditor::getSummary() : array(),
				'items'            => $summary['items'],
			),
			200
		);
	}

	/**
	 * 10c) POST `/notify/test`: Send a live test email to verify site SMTP / `wp_mail()` delivery.
	 */
	public static function postNotifyTest( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		if ( empty( $data ) ) {
			$data = (array) $request->get_body_params();
		}
		$email = isset( $data['email'] ) ? (string) $data['email'] : (string) $request->get_param( 'email' );
		$res   = Notifier::sendTestEmail( $email );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * 11) POST `/queue/enqueue`: Enqueue one post or all published posts/pages.
	 */
	public static function postQueueEnqueue( \WP_REST_Request $request ): \WP_REST_Response {
		$data   = (array) $request->get_json_params();
		$postId = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
		$langs  = isset( $data['langs'] ) && is_array( $data['langs'] ) ? $data['langs'] : Options::targetLangs();
		$added  = 0;
		$types  = isset( $data['post_types'] ) && is_array( $data['post_types'] ) ? array_map( 'sanitize_key', $data['post_types'] ) : array();

		if ( ! empty( $data['untranslated_only'] ) ) {
			$res = QueueWorker::enqueueUntranslated( $types, $langs, true );
			return new \WP_REST_Response( $res, 200 );
		}

		if ( ! empty( $data['all'] ) ) {
			$res = QueueWorker::enqueueUntranslated( $types, $langs, false );
			return new \WP_REST_Response( $res, 200 );
		} elseif ( $postId > 0 ) {
			$added = QueueWorker::enqueuePost( $postId, $langs, 'manual' );
		}

		return new \WP_REST_Response( array( 'ok' => true, 'enqueued' => $added ), 200 );
	}

	/**
	 * 12) POST `/queue/run`: Process pending queue jobs immediately.
	 */
	public static function postQueueRun( \WP_REST_Request $request ): \WP_REST_Response {
		$data  = (array) $request->get_json_params();
		$limit = isset( $data['limit'] ) ? max( 1, min( 10, (int) $data['limit'] ) ) : (int) Options::get( 'queue_batch_size', 2 );
		$res   = QueueWorker::processTick( $limit );
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * 12b) POST `/queue/retranslate`: Queue or immediately run semantic re-translation under updated style rules.
	 */
	public static function postQueueRetranslate( \WP_REST_Request $request ): \WP_REST_Response {
		$data          = (array) $request->get_json_params();
		$postId        = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
		$langs         = isset( $data['langs'] ) && is_array( $data['langs'] ) ? $data['langs'] : ( ! empty( $data['lang'] ) ? array( (string) $data['lang'] ) : array() );
		$includeLocked = ! empty( $data['include_locked'] );
		$runNow        = ! empty( $data['run_now'] );

		if ( $runNow && ! LlmClient::isConfigured() ) {
			return new \WP_REST_Response(
				array(
					'ok'        => false,
					'enqueued'  => 0,
					'processed' => 0,
					'message'   => '未配置 LLM API Key，无法立即执行重翻（请先填写 API Key，或取消 run_now 仅入队等待接管）。',
				),
				400
			);
		}

		$res = QueueWorker::enqueueRetranslate( $postId, $langs, $includeLocked );
		if ( empty( $res['ok'] ) ) {
			return new \WP_REST_Response( $res, 400 );
		}

		if ( $runNow ) {
			if ( 0 === (int) ( $res['enqueued'] ?? 0 ) ) {
				$res['processed'] = 0;
				$res['details']   = array();
				$res['message']   = '未发现可重翻的已发布内容（入队 0 项）。';
				return new \WP_REST_Response( $res, 200 );
			}
			$targetLangs      = ! empty( $res['langs'] ) && is_array( $res['langs'] ) ? $res['langs'] : Options::targetLangs();
			$tickLimit        = max( 1, count( $targetLangs ) );
			$tick             = QueueWorker::processTick( $tickLimit, $postId, $targetLangs );
			$res['tick']      = $tick;
			$res['processed'] = (int) ( $tick['processed'] ?? 0 );
			$res['details']   = $tick['details'] ?? array();

			$detailErr   = '';
			$failedCount = 0;
			foreach ( (array) ( $tick['details'] ?? array() ) as $d ) {
				if ( is_array( $d ) && ! empty( $d['error'] ) ) {
					++$failedCount;
					if ( '' === $detailErr ) {
						$detailErr = (string) $d['error'];
					}
				}
			}
			if ( $failedCount > 0 ) {
				$res['failed'] = $failedCount;
			}

			if ( ! empty( $tick['ok'] ) && $res['processed'] > 0 ) {
				$res['ok'] = true;
				if ( $failedCount > 0 ) {
					$res['partial'] = true;
					$res['message'] = sprintf( '部分重翻完成：成功 %d 项，失败 %d 项（%s）。', $res['processed'], $failedCount, $detailErr );
				} else {
					$res['message'] = $postId > 0
						? sprintf( '已完成本页 AI 语义重翻（更新 %d 项，已自动刷新缓存）。', $res['processed'] )
						: sprintf( '已启动全站重翻并完成首批 %d 项（剩余待译 %d 项，后台将持续推进）。', $res['processed'], (int) ( $tick['remaining_jobs'] ?? 0 ) );
				}
				return new \WP_REST_Response( $res, 200 );
			}

			$res['ok'] = false;
			if ( ! empty( $tick['locked'] ) ) {
				$res['locked'] = true;
			}
			$errMsg         = '' !== $detailErr ? $detailErr : (string) ( $tick['message'] ?? '重翻执行失败（0 项成功）' );
			$res['error']   = $errMsg;
			$res['message'] = '重翻未完成：' . $errMsg;
			return new \WP_REST_Response( $res, '' !== $detailErr ? 502 : 400 );
		}

		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * 12c) POST `/llm/preview`: Live semantic translation quality sandbox (accepts unsaved UI overrides).
	 */
	public static function postLlmPreview( \WP_REST_Request $request ): \WP_REST_Response {
		$data      = (array) $request->get_json_params();
		$lang      = sanitize_key( (string) ( $data['lang'] ?? '' ) );
		$postId    = isset( $data['post_id'] ) ? (int) $data['post_id'] : 0;
		$overrides = self::extractLlmOverrides( $data );
		$segments  = array();

		if ( array_key_exists( 'segments', $data ) ) {
			if ( ! is_array( $data['segments'] ) || empty( $data['segments'] ) ) {
				return new \WP_REST_Response(
					array(
						'ok'         => false,
						'lang'       => $lang,
						'message'    => '请提供至少一段非空的源文本用于试翻预览。',
						'latency_ms' => 0.0,
					),
					400
				);
			}
			$segments = $data['segments'];
		} elseif ( $postId > 0 ) {
			$bundle = DomExtractor::extractBundle( $postId, '', array( '' !== $lang ? $lang : 'es' ) );
			$picked = array();
			foreach ( (array) ( $bundle['segments'] ?? array() ) as $seg ) {
				if ( in_array( $seg['ctx'], array( 'title', 'meta_desc', 'block', 'body' ), true ) ) {
					$picked[] = $seg;
					if ( count( $picked ) >= 4 ) {
						break;
					}
				}
			}
			$segments = $picked;
		}

		$res = LlmClient::previewSample( $lang, $segments, $overrides );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * Safely parse optional unsaved LLM tuning parameters sent from Admin preview/test controls.
	 *
	 * @param array<string,mixed> $data JSON request payload.
	 * @return array<string,mixed>
	 */
	private static function extractLlmOverrides( array $data ): array {
		$ov = array();
		if ( ! empty( $data['llm_preset'] ) && in_array( (string) $data['llm_preset'], array( 'deepseek', 'openai', 'gemini', 'anthropic', 'custom' ), true ) ) {
			$ov['llm_preset'] = (string) $data['llm_preset'];
		}
		if ( isset( $data['llm_base_url'] ) && is_string( $data['llm_base_url'] ) && '' !== trim( $data['llm_base_url'] ) ) {
			// Preserve raw non-empty URL so LlmClient explicitly rejects unsafe schemes/private hosts instead of silently falling back.
			$rawU               = trim( $data['llm_base_url'] );
			$sanU               = esc_url_raw( $rawU, array( 'https', 'http' ) );
			$ov['llm_base_url'] = rtrim( '' !== $sanU ? $sanU : $rawU, '/' );
		}
		if ( ! empty( $data['llm_model'] ) && is_string( $data['llm_model'] ) ) {
			$ov['llm_model'] = preg_replace( '/[^a-zA-Z0-9._:\-\/]/', '', trim( $data['llm_model'] ) );
		}
		if ( ! empty( $data['llm_api_key'] ) && is_string( $data['llm_api_key'] ) ) {
			$k = trim( $data['llm_api_key'] );
			if ( '' !== $k && false === strpos( $k, '•' ) && false === strpos( $k, '***' ) ) {
				$ov['llm_api_key'] = sanitize_text_field( $k );
			}
		}
		if ( ! empty( $data['llm_tone'] ) && in_array( (string) $data['llm_tone'], array( 'editorial', 'b2b_trade', 'conversion', 'literal' ), true ) ) {
			$ov['llm_tone'] = (string) $data['llm_tone'];
		}
		if ( ! empty( $data['llm_effort'] ) && in_array( (string) $data['llm_effort'], array( 'low', 'high' ), true ) ) {
			$ov['llm_effort'] = (string) $data['llm_effort'];
		}
		if ( array_key_exists( 'llm_custom_prompt', $data ) && is_string( $data['llm_custom_prompt'] ) ) {
			$ov['llm_custom_prompt'] = mb_substr( trim( wp_strip_all_tags( $data['llm_custom_prompt'] ) ), 0, 1200, 'UTF-8' );
		}
		return $ov;
	}

	/**
	 * 13) POST `/snapshots/compile`: Recompile all O(1) PHP snapshots (+ optional coverage scan & cache purge).
	 */
	public static function postCompileSnapshots( \WP_REST_Request $request ): \WP_REST_Response {
		$data    = (array) $request->get_json_params();
		$flushed = BundleStore::flushCompiledSnapshots( '', false );
		$targets = Options::targetLangs();
		foreach ( $targets as $lc ) {
			BundleStore::compileSnapshot( $lc, 0 );
			BundleStore::compileMediaSnapshot( $lc, 0 );
		}

		$scanned = 0;
		if ( ! empty( $data['scan'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => array( 'page', 'post' ),
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'fields'         => 'ids',
				)
			);
			foreach ( $ids as $pid ) {
				DomExtractor::extractBundle( (int) $pid, '', $targets );
				++$scanned;
			}
		}

		CacheBridge::purgeAll();

		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'flushed' => $flushed,
				'scanned' => $scanned,
				'langs'   => $targets,
			),
			200
		);
	}

	/**
	 * 13b) POST `/snapshots/rebuild`: Rebuild O(1) PHP snapshots (optional `lang`), invalidate OPcache & purge EvolutionCache (v1.4.0).
	 */
	public static function postRebuildSnapshots( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		$lang = isset( $data['lang'] ) ? sanitize_key( (string) $data['lang'] ) : sanitize_key( (string) $request->get_param( 'lang' ) );
		$res  = BundleStore::rebuildSnapshots( $lang );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * 13c) POST `/audit/run`: Trigger manual site-wide missing-translation audit (chunked async by default, optional `full_site` / `sync` / `notify`) (v1.4.0).
	 */
	public static function postAuditRun( \WP_REST_Request $request ): \WP_REST_Response {
		$data     = (array) $request->get_json_params();
		$fullSite = ! empty( $data['full_site'] );
		$sync     = ! empty( $data['sync'] );
		$notify   = ! empty( $data['notify'] );
		if ( ! empty( $data['dismiss'] ) ) {
			UpgradeAuditor::dismissNotice();
			return new \WP_REST_Response( array( 'ok' => true, 'dismissed' => true ), 200 );
		}
		$res = UpgradeAuditor::startManualAudit( $fullSite, $sync, $notify );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * 13d) GET `/audit/status`: Inspect current or latest post-upgrade / manual audit state & findings (v1.4.0).
	 */
	public static function getAuditStatus(): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'summary' => UpgradeAuditor::getSummary(),
				'state'   => UpgradeAuditor::getState(),
			),
			200
		);
	}

	/**
	 * 13e) POST `/audit/tick`: Advance 1 bounded audit batch synchronously (browser AJAX helper or AI agent takeover) (v1.4.2).
	 */
	public static function postAuditTick( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		$st   = UpgradeAuditor::getState();
		if ( 'running' !== (string) $st['status'] && ! empty( $data['auto_start'] ) ) {
			$started = UpgradeAuditor::startManualAudit( ! empty( $data['full_site'] ), false, false );
			if ( empty( $started['ok'] ) ) {
				return new \WP_REST_Response( $started, 400 );
			}
		}
		$next = UpgradeAuditor::runTick();
		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'summary' => UpgradeAuditor::getSummary(),
				'state'   => $next,
			),
			200
		);
	}

	/**
	 * 13f) POST `/audit/ignore-attr`: Permanently ignore a technical `data-*` attribute from Class-B audit hints (v1.4.2).
	 */
	public static function postAuditIgnoreAttr( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		if ( empty( $data ) ) {
			$data = (array) $request->get_body_params();
		}
		$attr = isset( $data['attr'] ) ? (string) $data['attr'] : (string) $request->get_param( 'attr' );
		$res  = UpgradeAuditor::ignoreDataAttr( $attr );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * 14A) GET `/import-trp`: Preview legacy TRP `status=2` vs `status=1` counts before importing (Q12).
	 */
	public static function getImportTrpPreview(): \WP_REST_Response {
		$tables = MigratorTrp::discoverTables();
		return new \WP_REST_Response(
			array(
				'ok'           => true,
				'default_mode' => (string) Options::get( 'trp_import_mode', 'human_only' ),
				'tables'       => $tables,
			),
			200
		);
	}

	/**
	 * 14B) POST `/import-trp`: Execute selective TRP import (`mode = human_only | all`).
	 */
	public static function postImportTrp( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		$mode = isset( $data['mode'] ) && 'all' === $data['mode'] ? 'all' : 'human_only';
		$res  = MigratorTrp::import( $mode );
		CacheBridge::purgeAll();
		return new \WP_REST_Response( $res, 200 );
	}

	/**
	 * 15) POST `/test-llm`: Live LLM connectivity check from Admin console (supports unsaved UI overrides).
	 */
	public static function postTestLlm( \WP_REST_Request $request ): \WP_REST_Response {
		$data = (array) $request->get_json_params();
		$res  = LlmClient::testConnection( self::extractLlmOverrides( $data ) );
		return new \WP_REST_Response( $res, ! empty( $res['ok'] ) ? 200 : 400 );
	}

	/**
	 * 16) POST `/profile/detect`: Auto-detect brand context & protected terms from Home / About / Contact.
	 * Supports preview (`apply=false`, default for Admin UI) OR direct apply (`apply=true`, for AI agents),
	 * always merging with existing manual `protected_terms` when `merge_terms` is true.
	 */
	public static function postDetectProfile( \WP_REST_Request $request ): \WP_REST_Response {
		$data       = (array) $request->get_json_params();
		$useLlm     = ! empty( $data['use_llm'] );
		$apply      = ! empty( $data['apply'] );
		$mergeTerms = ! array_key_exists( 'merge_terms', $data ) || ! empty( $data['merge_terms'] );

		$res    = BrandProfiler::detect( $useLlm );
		$merged = $mergeTerms
			? BrandProfiler::mergeProtectedTerms( (string) Options::get( 'protected_terms', '' ), (array) ( $res['terms'] ?? array() ) )
			: (string) ( $res['protected_terms'] ?? '' );

		$res['merged_protected_terms'] = $merged;
		$res['applied']                = false;

		if ( $apply && '' !== trim( (string) ( $res['brand_context'] ?? '' ) ) ) {
			Options::patch(
				array(
					'brand_context'   => (string) $res['brand_context'],
					'protected_terms' => $merged,
				)
			);
			$res['applied'] = true;
		}

		return new \WP_REST_Response( $res, 200 );
	}
}
