<?php
/**
 * Native WordPress GitHub Releases updater & auto-update integration for EvolutionTranslate.
 *
 * Security & Architecture contract (100% aligned with sister plugin EvolutionCache):
 *  - NEVER runs on visitor/frontend requests (hooked only in wp-admin / WP-Cron / WP-CLI).
 *  - Zero telemetry: sends no site URL, IP, or user data.
 *  - Strict HTTPS + GitHub host/repo allowlist on API & package download URLs.
 *  - Populates both `response` (when newer) and `no_update` (when current) so
 *    WordPress 5.5+'s native "Enable auto-updates" toggle is always available.
 *  - Normalizes extracted folder name via `upgrader_source_selection` so fallback
 *    GitHub zipballs never break activation.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class Updater {

	const REPO      = 'evolution301/EvolutionTranslate';
	const REPO_URL  = 'https://github.com/evolution301/EvolutionTranslate';
	const API_URL   = 'https://api.github.com/repos/evolution301/EvolutionTranslate/releases/latest';
	const SLUG      = 'evolution-translate';
	const CACHE_KEY = 'evolutiontranslate_github_release';
	const CACHE_TTL = 21600; // 6 hours.
	const ERROR_TTL = 900;   // 15 min backoff on transient failure.

	const ALLOWED_HOSTS = array(
		'github.com',
		'api.github.com',
		'objects.githubusercontent.com',
		'release-assets.githubusercontent.com',
		'codeload.github.com',
	);

	/**
	 * Register native WordPress update hooks (admin, WP-Cron, and WP-CLI ONLY).
	 */
	public static function boot(): void {
		if ( ! is_admin() && ! ( defined( 'DOING_CRON' ) && DOING_CRON ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'injectUpdate' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'pluginInfo' ), 10, 3 );
		add_filter( 'upgrader_source_selection', array( __CLASS__, 'normalizeSourceDir' ), 10, 4 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'afterUpgrade' ), 10, 2 );
	}

	/**
	 * Canonical plugin basename (e.g. `evolution-translate/evolution-translate.php`).
	 */
	public static function pluginBasename(): string {
		if ( function_exists( 'plugin_basename' ) && defined( 'EVOT_FILE' ) ) {
			return plugin_basename( EVOT_FILE );
		}
		return 'evolution-translate/evolution-translate.php';
	}

	/**
	 * Whether GitHub update checks are enabled in plugin settings.
	 */
	public static function isEnabled(): bool {
		$s = Options::all();
		return ! array_key_exists( 'github_updates', $s ) || ! empty( $s['github_updates'] );
	}

	/**
	 * Validate that a release download URL is strictly HTTPS on GitHub's official domains.
	 */
	public static function isAllowedPackageUrl( string $url ): bool {
		if ( '' === $url || false !== strpos( $url, '\\' ) ) {
			return false;
		}
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$schemeEnd = strpos( $url, '://' );
		if ( false === $schemeEnd ) {
			return false;
		}
		$afterScheme = substr( $url, $schemeEnd + 3 );
		$authority   = substr( $afterScheme, 0, strcspn( $afterScheme, '/?#' ) );
		if ( false !== strpos( $authority, '@' ) ) {
			return false;
		}

		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		$port   = isset( $parts['port'] ) ? (int) $parts['port'] : 443;
		$path   = (string) ( $parts['path'] ?? '' );

		if ( 'https' !== $scheme || 443 !== $port || ! in_array( $host, self::ALLOWED_HOSTS, true ) ) {
			return false;
		}
		if ( 1 === preg_match( '#(^|/)\.\.(?:/|$)#', $path ) || 1 === preg_match( '#(^|/)\.\.(?:/|$)#', rawurldecode( $path ) ) ) {
			return false;
		}
		if ( 'github.com' === $host || 'codeload.github.com' === $host ) {
			return 0 === stripos( $path, '/' . self::REPO . '/' );
		}
		if ( 'api.github.com' === $host ) {
			return 0 === stripos( $path, '/repos/' . self::REPO . '/' );
		}
		return '' !== $path && '/' === $path[0];
	}

	/**
	 * Parse a GitHub `/releases/latest` JSON payload into normalized update metadata.
	 *
	 * @param array<string,mixed> $data GitHub API payload.
	 * @return array<string,mixed>|null
	 */
	public static function parseReleasePayload( array $data ): ?array {
		if ( ! empty( $data['draft'] ) || ! empty( $data['prerelease'] ) ) {
			return null;
		}
		$tag = trim( (string) ( $data['tag_name'] ?? '' ) );
		$ver = ltrim( $tag, "vV \t\n\r" );
		if ( ! preg_match( '/^\d+\.\d+(?:\.\d+)?(?:-[0-9A-Za-z.-]+)?$/', $ver ) ) {
			return null;
		}

		$package = '';
		if ( isset( $data['assets'] ) && is_array( $data['assets'] ) ) {
			foreach ( $data['assets'] as $asset ) {
				if ( ! is_array( $asset ) ) {
					continue;
				}
				$name = strtolower( (string) ( $asset['name'] ?? '' ) );
				$dl   = trim( (string) ( $asset['browser_download_url'] ?? '' ) );
				if ( in_array( $name, array( 'evolution-translate.zip', 'evolutiontranslate.zip' ), true ) && self::isAllowedPackageUrl( $dl ) ) {
					$package = $dl;
					break;
				}
			}
			if ( '' === $package ) {
				foreach ( $data['assets'] as $asset ) {
					if ( ! is_array( $asset ) ) {
						continue;
					}
					$name = strtolower( (string) ( $asset['name'] ?? '' ) );
					$dl   = trim( (string) ( $asset['browser_download_url'] ?? '' ) );
					if ( '.zip' === substr( $name, -4 ) && self::isAllowedPackageUrl( $dl ) ) {
						$package = $dl;
						break;
					}
				}
			}
		}

		if ( '' === $package && ! empty( $data['zipball_url'] ) ) {
			$zb = trim( (string) $data['zipball_url'] );
			if ( self::isAllowedPackageUrl( $zb ) ) {
				$package = $zb;
			}
		}

		if ( '' === $package ) {
			return null;
		}

		$htmlUrl = trim( (string) ( $data['html_url'] ?? self::REPO_URL . '/releases' ) );
		if ( 0 !== stripos( $htmlUrl, self::REPO_URL ) ) {
			$htmlUrl = self::REPO_URL . '/releases';
		}

		return array(
			'version'      => $ver,
			'tag'          => $tag,
			'package'      => $package,
			'url'          => $htmlUrl,
			'published_at' => (string) ( $data['published_at'] ?? '' ),
			'notes'        => substr( (string) ( $data['body'] ?? '' ), 0, 16384 ),
			'requires'     => '5.8',
			'requires_php' => '7.4',
			'tested'       => '6.8',
			'checked_at'   => time(),
		);
	}

	/**
	 * Fetch latest GitHub Release metadata (cached for 6h; 15m backoff on failure).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function fetchLatestRelease( bool $force = false ): ?array {
		if ( ! self::isEnabled() ) {
			return null;
		}
		if ( ! $force && function_exists( 'get_site_transient' ) ) {
			$cached = get_site_transient( self::CACHE_KEY );
			if ( is_array( $cached ) ) {
				if ( ! empty( $cached['_error'] ) ) {
					return null;
				}
				if ( ! empty( $cached['version'] ) && ! empty( $cached['package'] ) ) {
					return $cached;
				}
			}
		}

		$resp = wp_remote_get(
			self::API_URL,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'EvolutionTranslate-Updater/' . EVOT_VERSION,
				),
			)
		);

		if ( is_wp_error( $resp ) || 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
			if ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( self::CACHE_KEY, array( '_error' => 1, 'at' => time() ), self::ERROR_TTL );
			}
			return null;
		}

		$decoded = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		$parsed  = is_array( $decoded ) ? self::parseReleasePayload( $decoded ) : null;
		if ( null === $parsed ) {
			if ( function_exists( 'set_site_transient' ) ) {
				set_site_transient( self::CACHE_KEY, array( '_error' => 1, 'at' => time() ), self::ERROR_TTL );
			}
			return null;
		}

		if ( function_exists( 'set_site_transient' ) ) {
			set_site_transient( self::CACHE_KEY, $parsed, self::CACHE_TTL );
		}
		return $parsed;
	}

	/**
	 * Inject update into WordPress `update_plugins` transient.
	 *
	 * @param mixed $transient Update transient object.
	 * @return mixed
	 */
	public static function injectUpdate( $transient ) {
		if ( ! is_object( $transient ) || ! self::isEnabled() ) {
			return $transient;
		}
		$rel = self::fetchLatestRelease( false );
		if ( null === $rel ) {
			return $transient;
		}

		$base = self::pluginBasename();
		$item = (object) array(
			'id'            => self::REPO_URL,
			'slug'          => self::SLUG,
			'plugin'        => $base,
			'new_version'   => $rel['version'],
			'url'           => $rel['url'],
			'package'       => $rel['package'],
			'requires'      => $rel['requires'],
			'requires_php'  => $rel['requires_php'],
			'tested'        => $rel['tested'],
			'compatibility' => new \stdClass(),
		);

		if ( version_compare( $rel['version'], EVOT_VERSION, '>' ) ) {
			if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
				$transient->response = array();
			}
			$transient->response[ $base ] = $item;
			unset( $transient->no_update[ $base ] );
		} else {
			if ( ! isset( $transient->no_update ) || ! is_array( $transient->no_update ) ) {
				$transient->no_update = array();
			}
			$transient->no_update[ $base ] = $item;
			unset( $transient->response[ $base ] );
		}

		return $transient;
	}

	/**
	 * Supply WordPress modal details ("View version x.y.z details").
	 *
	 * @param mixed  $result False or object.
	 * @param string $action API action.
	 * @param object $args   Query args.
	 * @return mixed
	 */
	public static function pluginInfo( $result, string $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || ( $args->slug ?? '' ) !== self::SLUG ) {
			return $result;
		}
		$rel = self::fetchLatestRelease( false );
		return (object) array(
			'name'          => 'EvolutionTranslate',
			'slug'          => self::SLUG,
			'version'       => $rel ? $rel['version'] : EVOT_VERSION,
			'author'        => '<a href="https://github.com/evolution301">Evolution301</a>',
			'homepage'      => self::REPO_URL,
			'requires'      => '5.8',
			'requires_php'  => '7.4',
			'tested'        => '6.8',
			'download_link' => $rel ? $rel['package'] : '',
			'sections'      => array(
				'description' => 'AI 原生整页语义多语言引擎（O(1) 编译态快照 + &lt;b1&gt;/&lt;a1&gt; 块级语序重排 + 95% Google 收录门禁 + 开放 AI 接管 REST API）。',
				'changelog'   => nl2br( esc_html( $rel ? (string) $rel['notes'] : 'Initial v1.0.0 release.' ) ),
			),
		);
	}

	/**
	 * Ensure extracted GitHub zipball directory is renamed cleanly to existing plugin folder.
	 *
	 * @param string      $source        Extracted temp folder path.
	 * @param string      $remote_source Parent temp folder.
	 * @param \WP_Upgrader $upgrader     WP_Upgrader instance.
	 * @param array<mixed> $hook_extra   Upgrade context.
	 * @return string|\WP_Error
	 */
	public static function normalizeSourceDir( $source, $remote_source, $upgrader, array $hook_extra = array() ) {
		$base = self::pluginBasename();
		if ( empty( $hook_extra['plugin'] ) || $hook_extra['plugin'] !== $base ) {
			return $source;
		}
		$desiredName = dirname( $base );
		if ( '.' === $desiredName || '' === $desiredName ) {
			return $source;
		}
		$target = trailingslashit( $remote_source ) . trailingslashit( $desiredName );
		if ( untrailingslashit( $source ) === untrailingslashit( $target ) ) {
			return $source;
		}
		global $wp_filesystem;
		if ( $wp_filesystem && $wp_filesystem->move( $source, $target, true ) ) {
			return $target;
		}
		return $source;
	}

	/**
	 * Refresh DB schema & OPcache after plugin upgrade without wiping translations.
	 *
	 * @param \WP_Upgrader $upgrader Upgrader.
	 * @param array<mixed> $options  Hook options.
	 */
	public static function afterUpgrade( $upgrader, array $options ): void {
		if ( ( $options['action'] ?? '' ) !== 'update' || ( $options['type'] ?? '' ) !== 'plugin' ) {
			return;
		}
		$plugins = (array) ( $options['plugins'] ?? array() );
		if ( ! in_array( self::pluginBasename(), $plugins, true ) ) {
			return;
		}
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset();
		}
		BundleStore::install();
	}
}
