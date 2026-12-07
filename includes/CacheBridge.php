<?php
/**
 * Native zero-config cache invalidation & warm-up synergy with EvolutionCache (FeatherCache)
 * and LiteSpeed / WordPress object caches.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class CacheBridge {

	/**
	 * Whether EvolutionCache / FeatherCache is active on this WordPress install.
	 */
	public static function hasEvolutionCache(): bool {
		return class_exists( '\\FeatherCache\\CacheStore' ) || defined( 'FEATHERCACHE_VERSION' );
	}

	/**
	 * Canonical alias used by REST / Admin telemetry.
	 */
	public static function isEvolutionCacheActive(): bool {
		return self::hasEvolutionCache();
	}

	/**
	 * Precision-purge translated URLs for a specific post (or entire site if $post_id === 0).
	 *
	 * @param int               $post_id Post ID (0 = full site flush).
	 * @param array<int,string> $langs   Specific language codes (empty = all active target langs).
	 */
	public static function purgePost( int $post_id = 0, array $langs = array() ): void {
		if ( ! Options::get( 'cache_synergy', 1 ) ) {
			return;
		}

		$langs = $langs ? $langs : Options::targetLangs();

		if ( $post_id <= 0 ) {
			self::flushAll();
			return;
		}

		$permalink = get_permalink( $post_id );
		if ( ! is_string( $permalink ) || '' === $permalink ) {
			return;
		}

		$urls = array( $permalink );
		foreach ( $langs as $l ) {
			$urls[] = Router::urlForLang( $permalink, $l );
		}
		$urls = array_values( array_unique( $urls ) );

		// 1) EvolutionCache / FeatherCache precision URL purge.
		if ( class_exists( '\\FeatherCache\\PurgeIndex' ) && method_exists( '\\FeatherCache\\PurgeIndex', 'purgeUrls' ) ) {
			try {
				\FeatherCache\PurgeIndex::purgeUrls( $urls );
			} catch ( \Throwable $e ) {
				// Fail-open.
			}
		} elseif ( class_exists( '\\FeatherCache\\CacheStore' ) && method_exists( '\\FeatherCache\\CacheStore', 'flush' ) ) {
			try {
				\FeatherCache\CacheStore::flush( false );
			} catch ( \Throwable $e ) {
				// Fail-open.
			}
		}

		// 2) Standard LiteSpeed / WP cache hooks.
		foreach ( $urls as $u ) {
			do_action( 'litespeed_purge_url', $u );
		}
		clean_post_cache( $post_id );
	}

	/**
	 * Full page-cache flush across EvolutionCache & object cache.
	 */
	public static function flushAll(): void {
		if ( class_exists( '\\FeatherCache\\CacheStore' ) && method_exists( '\\FeatherCache\\CacheStore', 'flush' ) ) {
			try {
				\FeatherCache\CacheStore::flush( false );
			} catch ( \Throwable $e ) {
				// Fail-open.
			}
		}
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
	}

	/**
	 * Canonical alias for full site cache invalidation.
	 */
	public static function purgeAll(): void {
		self::flushAll();
	}
}
