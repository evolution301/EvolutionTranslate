<?php
/**
 * WP-CLI operations for EvolutionTranslate (`wp evolutiontranslate <subcommand>`).
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( '\WP_CLI_Command' ) ) {
	return;
}

final class Cli extends \WP_CLI_Command {

	/**
	 * Show engine status, 95% gate coverage, and queue telemetry.
	 *
	 * ## EXAMPLES
	 *
	 *     wp evolutiontranslate status
	 */
	public function status(): void {
		$stats = BundleStore::stats();
		\WP_CLI::log( 'EvolutionTranslate v' . EVOT_VERSION . ' | Source: ' . Router::sourceLang() . ' | 95% Gate: ' . $stats['gate_pct'] . '%' );
		\WP_CLI::log( 'Snapshot Files: ' . $stats['snapshot_files'] . ' | Queue Pending: ' . $stats['queue']['pending'] );

		$rows = array();
		foreach ( $stats['languages'] as $code => $info ) {
			$rows[] = array(
				'lang'          => $code,
				'segments'      => $info['total'],
				'locked'        => $info['locked'],
				'indexed_pages' => $info['indexed_pages'],
				'guarded_pages' => $info['guarded_pages'],
				'avg_coverage'  => $info['avg_coverage'] . '%',
			);
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'lang', 'segments', 'locked', 'indexed_pages', 'guarded_pages', 'avg_coverage' ) );
	}

	/**
	 * Scan published pages/posts and update 95% Indexation Gate coverage maps.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Maximum posts to scan. Default 200.
	 */
	public function scan( array $args, array $assoc_args ): void {
		$limit   = isset( $assoc_args['limit'] ) ? max( 1, (int) $assoc_args['limit'] ) : 200;
		$targets = Options::targetLangs();
		$ids     = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'fields'         => 'ids',
			)
		);
		foreach ( $ids as $pid ) {
			DomExtractor::extractBundle( (int) $pid, '', $targets );
		}
		\WP_CLI::success( sprintf( 'Scanned %d published items across [%s].', count( $ids ), implode( ', ', $targets ) ) );
	}

	/**
	 * Recompile all O(1) PHP snapshot files and purge page caches.
	 */
	public function compile(): void {
		$flushed = BundleStore::flushCompiledSnapshots( '', false );
		foreach ( Options::targetLangs() as $lc ) {
			BundleStore::compileSnapshot( $lc, 0 );
			BundleStore::compileMediaSnapshot( $lc, 0 );
		}
		CacheBridge::purgeAll();
		\WP_CLI::success( sprintf( 'Flushed %d old snapshots and recompiled global dictionaries.', $flushed ) );
	}

	/**
	 * Process pending LLM queue items.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<number>]
	 * : Items to process. Default 5.
	 */
	public function queue( array $args, array $assoc_args ): void {
		$limit = isset( $assoc_args['limit'] ) ? max( 1, (int) $assoc_args['limit'] ) : 5;
		$res   = QueueWorker::processTick( $limit );
		if ( ! empty( $res['ok'] ) ) {
			\WP_CLI::success( (string) $res['message'] );
		} else {
			\WP_CLI::warning( (string) $res['message'] );
		}
	}

	/**
	 * Selectively import legacy TranslatePress translations (`status=2` human-only by default).
	 *
	 * ## OPTIONS
	 *
	 * [--mode=<mode>]
	 * : `human_only` (default) or `all`.
	 */
	public function import_trp( array $args, array $assoc_args ): void {
		$mode = ( isset( $assoc_args['mode'] ) && 'all' === $assoc_args['mode'] ) ? 'all' : 'human_only';
		$res  = MigratorTrp::import( $mode );
		\WP_CLI::success(
			sprintf(
				'Imported %d human (status=2) + %d machine strings across %d TRP tables (discarded %d machine-slop rows).',
				$res['imported_human'],
				$res['imported_machine'],
				$res['tables_found'],
				$res['discarded_slop']
			)
		);
	}

	/**
	 * Rotate `X-EvolutionTranslate-Key`.
	 */
	public function rotate_key(): void {
		$key = Options::rotateKey();
		\WP_CLI::success( 'New X-EvolutionTranslate-Key: ' . $key );
	}
}

\WP_CLI::add_command( 'evolutiontranslate', Cli::class );
