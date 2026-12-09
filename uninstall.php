<?php
/**
 * Safe uninstaller for EvolutionTranslate.
 *
 * Only wipes database tables and compiled snapshot files if the administrator
 * explicitly enabled `wipe_on_uninstall` in plugin settings.
 *
 * @package EvolutionTranslate
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$evot_opts = get_option( 'evolution_translate_settings', array() );
$evot_wipe = is_array( $evot_opts ) && ! empty( $evot_opts['wipe_on_uninstall'] );

wp_clear_scheduled_hook( 'evot_queue_cron_tick' );
wp_clear_scheduled_hook( 'evot_notify_debounce' );
wp_clear_scheduled_hook( 'evot_notify_daily' );
delete_site_transient( 'evolutiontranslate_github_release' );

if ( $evot_wipe ) {
	global $wpdb;
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}evot_segments" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}evot_queue" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}evot_media_map" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	delete_option( 'evolution_translate_settings' );
	delete_option( 'evolution_translate_snapshot' );
	delete_option( 'evot_db_version' );
	delete_option( 'evot_notify_state' );
	$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_evot_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	$evot_cache = WP_CONTENT_DIR . '/cache/evolution-translate';
	if ( is_dir( $evot_cache ) ) {
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $evot_cache, RecursiveDirectoryIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $file ) {
			if ( $file->isDir() ) {
				@rmdir( $file->getRealPath() );
			} else {
				@unlink( $file->getRealPath() );
			}
		}
		@rmdir( $evot_cache );
	}
}
