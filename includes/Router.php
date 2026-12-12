<?php
/**
 * Zero-rewrite-bloat URL prefix router (`/<lang>/...`) & full-page output buffer dispatcher.
 *
 * How it works:
 *  - On `plugins_loaded` (-9999), inspects `REQUEST_URI` for an active `/<lang>/` prefix.
 *  - Strips `/<lang>` from `$_SERVER['REQUEST_URI']` before `WP::parse_request()` runs so
 *    WordPress natively resolves pages, posts, CPTs, homepage, and pagination with ZERO
 *    extra `rewrite_rules` rows and ZERO 404 edge cases.
 *  - Prevents `redirect_canonical` from stripping the `/<lang>/` prefix back to English.
 *  - Wraps frontend HTML output in `DomExtractor::renderTranslatedPage()` on target languages.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class Router {

	/**
	 * Active language code for the current HTTP request (e.g. 'en', 'fr', 'ar').
	 *
	 * @var string
	 */
	private static $currentLang = 'en';

	/**
	 * Original untouched REQUEST_URI including `/<lang>/` prefix.
	 *
	 * @var string
	 */
	private static $originalRequestUri = '';

	/**
	 * Stripped inner WordPress URI (without `/<lang>`) used solely during `WP::parse_request()`.
	 *
	 * @var string
	 */
	private static $strippedRequestUri = '';

	/**
	 * Whether the current request matched a target language prefix.
	 *
	 * @var bool
	 */
	private static $isTranslatedRequest = false;

	/**
	 * Boot early URL prefix detection & output buffering.
	 *
	 * Keeps `$_SERVER['REQUEST_URI']` untouched (`/<lang>/...`) outside `WP::parse_request()`
	 * so EvolutionCache (`FeatherCache`), redirect MU-plugins, and theme templates always see
	 * the true localized request URI!
	 */
	public static function boot(): void {
		$src               = strtolower( (string) Options::get( 'source_lang', 'en' ) );
		self::$currentLang = $src;

		if ( ! Options::get( 'enabled', 1 ) ) {
			return;
		}

		if ( is_admin() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
			return;
		}

		$uri                      = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		self::$originalRequestUri = $uri;

		$parsedPath = self::stripHomePath( (string) parse_url( $uri, PHP_URL_PATH ) );
		$query      = (string) parse_url( $uri, PHP_URL_QUERY );
		$homePath   = self::homePath();

		if ( self::isExcludedPath( $parsedPath ) ) {
			return;
		}

		$targets = Options::targetLangs();
		if ( empty( $targets ) ) {
			return;
		}

		if ( preg_match( '#^/([a-z]{2})(?:/(.*))?$#i', $parsedPath, $m ) ) {
			$cand = strtolower( $m[1] );
			if ( in_array( $cand, $targets, true ) ) {
				// Enforce trailing slash on bare `/ar` -> `/ar/` for clean canonicals (GET/HEAD only).
				$method = strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
				if ( ! isset( $m[2] ) && in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
					$target = $homePath . '/' . $cand . '/' . ( '' !== $query ? '?' . $query : '' );
					header( 'Location: ' . $target, true, 301 );
					exit;
				}

				$rest = isset( $m[2] ) ? (string) $m[2] : '';
				if ( self::isExcludedPath( '/' . ltrim( $rest, '/' ) ) ) {
					// e.g. `/ar/wp-json/...` -> strip prefix cleanly so REST endpoints still resolve!
					$_SERVER['REQUEST_URI'] = $homePath . '/' . ltrim( $rest, '/' ) . ( '' !== $query ? '?' . $query : '' );
					self::$currentLang      = $cand;
					return;
				}

				self::$currentLang         = $cand;
				self::$isTranslatedRequest = true;

				$strippedPath             = $homePath . '/' . ltrim( $rest, '/' );
				self::$strippedRequestUri = $strippedPath . ( '' !== $query ? '?' . $query : '' );

				// Strip `/<lang>` ONLY while `WP::parse_request()` runs, then immediately restore `$_SERVER['REQUEST_URI']`!
				add_filter( 'do_parse_request', array( __CLASS__, 'enterParseRequest' ), 1, 3 );
				add_action( 'parse_request', array( __CLASS__, 'leaveParseRequest' ), 1 );

				// Prevent WordPress canonical redirect from bouncing `/es/about/` back to `/about/`.
				add_filter( 'redirect_canonical', array( __CLASS__, 'filterCanonicalRedirect' ), 10, 2 );

				// Set HTML language_attributes (`lang="ar" dir="rtl"`).
				add_filter( 'language_attributes', array( __CLASS__, 'filterLanguageAttributes' ), 9999 );

				// Start output buffer right before template renders (bypassed when `?noevot=1` diagnostic flag is passed for admins).
				if ( empty( $_GET['noevot'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					add_action( 'template_redirect', array( __CLASS__, 'startOutputBuffer' ), -9999 );
				}
			}
		}
	}

	/**
	 * Temporarily swap `$_SERVER['REQUEST_URI']` to unprefixed path right as `WP::parse_request()` starts.
	 *
	 * @param bool   $bool             Whether to parse request.
	 * @param \WP    $wp               WP instance.
	 * @param mixed  $extra_query_vars Extra query vars.
	 */
	public static function enterParseRequest( $bool, $wp = null, $extra_query_vars = null ) {
		if ( self::$isTranslatedRequest && '' !== self::$strippedRequestUri ) {
			$_SERVER['REQUEST_URI'] = self::$strippedRequestUri;
		}
		return $bool;
	}

	/**
	 * Restore original `/<lang>/...` `$_SERVER['REQUEST_URI']` immediately after `WP::parse_request()` completes.
	 */
	public static function leaveParseRequest(): void {
		if ( self::$isTranslatedRequest && '' !== self::$originalRequestUri ) {
			$_SERVER['REQUEST_URI'] = self::$originalRequestUri;
		}
	}

	/**
	 * Current language short code.
	 */
	public static function currentLang(): string {
		return self::$currentLang;
	}

	/**
	 * Source (default) language short code.
	 */
	public static function sourceLang(): string {
		return strtolower( (string) Options::get( 'source_lang', 'en' ) );
	}

	/**
	 * Whether current request is a translated `/<lang>/` frontend view.
	 */
	public static function isTranslatedRequest(): bool {
		return self::$isTranslatedRequest;
	}

	/**
	 * Original request URI before prefix stripping.
	 */
	public static function originalUri(): string {
		return '' !== self::$originalRequestUri
			? self::$originalRequestUri
			: (string) ( $_SERVER['REQUEST_URI'] ?? '/' );
	}

	/**
	 * Check whether a URL path must bypass frontend HTML translation.
	 */
	public static function isExcludedPath( string $path ): bool {
		if ( preg_match( '#^/(wp-admin|wp-json|wp-login\.php|wp-cron\.php|xmlrpc\.php|robots\.txt|llms(?:-full)?\.txt|.*sitemap.*\.xml)#i', $path ) ) {
			return true;
		}
		if ( preg_match( '#\.(css|js|mjs|map|json|xml|txt|jpg|jpeg|png|gif|webp|avif|svg|ico|woff2?|ttf|otf|mp4|webm|pdf|zip)$#i', $path ) ) {
			return true;
		}
		$raw   = (string) Options::get( 'exclude_paths', '' );
		$lines = preg_split( '/\r?\n/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		foreach ( (array) $lines as $rule ) {
			$r = trim( (string) $rule );
			if ( '' !== $r && 0 === stripos( $path, $r ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Normalized subdirectory install path from WordPress `home` option (e.g. `'/blog'` or `''`).
	 */
	public static function homePath(): string {
		$hp = rtrim( (string) parse_url( (string) get_option( 'home' ), PHP_URL_PATH ), '/' );
		return '' !== $hp ? $hp : '';
	}

	/**
	 * Strip WordPress subdirectory install prefix (`homePath()`) from a request/URL path without false-stripping sibling slugs.
	 */
	public static function stripHomePath( string $path ): string {
		$path     = '/' . ltrim( $path, '/' );
		$homePath = self::homePath();
		if ( '' !== $homePath && ( $path === $homePath || 0 === strpos( $path, $homePath . '/' ) ) ) {
			$path = substr( $path, strlen( $homePath ) );
		}
		return '/' . ltrim( (string) $path, '/' );
	}

	/**
	 * Reconstruct the absolute URL of the original incoming request safely on both root and subdirectory WordPress installs.
	 */
	public static function absoluteOriginalUrl(): string {
		$home   = rtrim( (string) get_option( 'home' ), '/' );
		$scheme = (string) parse_url( $home, PHP_URL_SCHEME );
		$host   = (string) parse_url( $home, PHP_URL_HOST );
		$port   = parse_url( $home, PHP_URL_PORT );
		$uri    = self::originalUri();
		if ( '' === $uri || '/' !== $uri[0] ) {
			$uri = '/' . ltrim( $uri, '/' );
		}
		if ( '' !== $host ) {
			$origin = ( '' !== $scheme ? $scheme : 'https' ) . '://' . $host . ( null !== $port ? ':' . (int) $port : '' );
			return $origin . $uri;
		}
		return home_url( $uri );
	}

	/**
	 * Keep `/<lang>/` prefix intact during WordPress canonical redirects (e.g. missing trailing slash)
	 * while preventing infinite 301 redirect loops on query strings like `?utm_source=google` / `?fbclid=...`.
	 *
	 * @param string|false $redirect_url  Computed canonical redirect.
	 * @param string       $requested_url Original requested URL.
	 * @return string|false
	 */
	public static function filterCanonicalRedirect( $redirect_url, $requested_url ) {
		if ( ! is_string( $redirect_url ) || '' === $redirect_url || ! self::$isTranslatedRequest ) {
			return $redirect_url;
		}
		$localized = self::urlForLang( $redirect_url, self::$currentLang );
		$origFull  = self::absoluteOriginalUrl();
		if ( $localized === $origFull ) {
			return false;
		}
		$locParts  = parse_url( $localized );
		$origParts = parse_url( $origFull );
		$locHost   = strtolower( (string) ( $locParts['host'] ?? '' ) );
		$origHost  = strtolower( (string) ( $origParts['host'] ?? '' ) );
		$locPath   = (string) ( $locParts['path'] ?? '/' );
		$origPath  = (string) ( $origParts['path'] ?? '/' );
		$locQuery  = (string) ( $locParts['query'] ?? '' );
		$origQuery = (string) ( $origParts['query'] ?? '' );
		if ( $locHost === $origHost && $locPath === $origPath && $locQuery === $origQuery ) {
			return false;
		}
		return $localized;
	}

	/**
	 * Enforce exact `lang="..."` and `dir="rtl|ltr"` on `<html>`.
	 */
	public static function filterLanguageAttributes( string $output ): string {
		$lang = self::$currentLang;
		$info = Languages::get( $lang );
		$href = $info ? (string) $info['href'] : $lang;
		$rtl  = Languages::isRtl( $lang );

		$output = preg_replace( '/\blang="[^"]*"/i', '', $output );
		$output = preg_replace( '/\bdir="[^"]*"/i', '', $output );
		$output = trim( preg_replace( '/\s+/', ' ', (string) $output ) );

		$attrs = 'lang="' . esc_attr( $href ) . '" dir="' . ( $rtl ? 'rtl' : 'ltr' ) . '"';
		return '' !== $output ? $attrs . ' ' . $output : $attrs;
	}

	/**
	 * Start output buffering on translated requests.
	 */
	public static function startOutputBuffer(): void {
		if ( is_feed() || is_robots() || is_trackback() ) {
			return;
		}
		$postId = is_singular() ? (int) get_queried_object_id() : 0;
		$lang   = self::$currentLang;

		ob_start(
			static function ( string $html ) use ( $lang, $postId ): string {
				if ( '' === $html || stripos( $html, '<html' ) === false ) {
					return $html;
				}
				return DomExtractor::renderTranslatedPage( $html, $lang, $postId );
			}
		);
	}

	/**
	 * Convert any same-site URL into its localized URL for `$lang` (or clean unprefixed URL when `$lang === source_lang`).
	 */
	public static function urlForLang( string $url, string $lang ): string {
		$lang     = strtolower( trim( $lang ) );
		$srcLang  = self::sourceLang();
		$home     = rtrim( (string) get_option( 'home' ), '/' );
		$homeHost = strtolower( (string) parse_url( $home, PHP_URL_HOST ) );
		$homePath = self::homePath();
		$scheme   = (string) parse_url( $home, PHP_URL_SCHEME );
		$port     = parse_url( $home, PHP_URL_PORT );
		$origin   = ( '' !== $homeHost )
			? ( ( '' !== $scheme ? $scheme : 'https' ) . '://' . $homeHost . ( null !== $port ? ':' . (int) $port : '' ) )
			: $home;

		// Handle relative paths safely on both root and subdirectory WordPress installs.
		if ( 0 === strpos( $url, '/' ) && 0 !== strpos( $url, '//' ) ) {
			$urlPathOnly = (string) parse_url( $url, PHP_URL_PATH );
			$alreadySub  = ( '' !== $homePath && ( $urlPathOnly === $homePath || 0 === strpos( $urlPathOnly, $homePath . '/' ) ) );
			$full        = $alreadySub ? ( $origin . $url ) : ( $home . $url );
		} else {
			$full = $url;
		}

		$uHost = strtolower( (string) parse_url( $full, PHP_URL_HOST ) );
		if ( '' !== $uHost && $uHost !== $homeHost ) {
			return $url;
		}

		$path = self::stripHomePath( (string) parse_url( $full, PHP_URL_PATH ) );
		$qry  = (string) parse_url( $full, PHP_URL_QUERY );
		$frag = (string) parse_url( $full, PHP_URL_FRAGMENT );

		// Strip ONLY active configured target language prefixes (never strip inactive catalog codes like `/it/`, `/id/`, `/de/`).
		$activeTargets = Options::targetLangs();
		if ( preg_match( '#^/([a-z]{2})(/.*|$)#i', $path, $m ) && in_array( strtolower( $m[1] ), $activeTargets, true ) ) {
			$path = '' !== $m[2] ? $m[2] : '/';
		}

		if ( self::isExcludedPath( $path ) ) {
			return $url;
		}

		if ( $lang !== $srcLang ) {
			$newPath = '/' . $lang . ( '/' === $path ? '/' : $path );
		} else {
			$newPath = $path;
		}

		$built = $home . $newPath;
		if ( '' !== $qry ) {
			$built .= '?' . $qry;
		}
		if ( '' !== $frag ) {
			$built .= '#' . $frag;
		}
		return $built;
	}

	/**
	 * Return clean source-language canonical URL for the current frontend request
	 * (preserves non-diagnostic query params such as `?p=123` or `?s=sofa`, strips internal `noevot`/`noec`/`nocache`).
	 */
	public static function currentSourceUrl(): string {
		$abs   = self::absoluteOriginalUrl();
		$parts = parse_url( $abs );
		$path  = (string) ( $parts['path'] ?? '/' );
		$qry   = (string) ( $parts['query'] ?? '' );

		$cleanQuery = '';
		if ( '' !== $qry ) {
			$qArr = array();
			parse_str( $qry, $qArr );
			unset( $qArr['noevot'], $qArr['noec'], $qArr['nocache'] );
			if ( ! empty( $qArr ) ) {
				$cleanQuery = http_build_query( $qArr );
			}
		}

		$target = $path . ( '' !== $cleanQuery ? '?' . $cleanQuery : '' );
		return self::urlForLang( $target, self::sourceLang() );
	}
}
