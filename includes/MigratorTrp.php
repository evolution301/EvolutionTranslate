<?php
/**
 * Clean selective importer from legacy TranslatePress (`wp_trp_dictionary_*`) tables (Q12).
 *
 * By default (`human_only`), imports ONLY `status = 2` human-reviewed / semantic-polished strings
 * and discards 100% of `status = 1` machine-translated garbage!
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class MigratorTrp {

	/**
	 * Map common TRP locale code suffixes to EvolutionTranslate 2-letter codes.
	 */
	private static function mapTrpLocaleToCode( string $trpLocale ): ?string {
		$loc     = strtolower( trim( $trpLocale ) );
		$catalog = Languages::catalog();
		if ( isset( $catalog[ $loc ] ) ) {
			return $loc;
		}
		$short = substr( $loc, 0, 2 );
		if ( isset( $catalog[ $short ] ) ) {
			return $short;
		}
		return null;
	}

	/**
	 * Discover legacy `wp_trp_dictionary_<src>_<target>` tables in the current database.
	 *
	 * @return array<int,array{table:string,target_code:string,human_count:int,machine_count:int}>
	 */
	public static function discoverTables(): array {
		global $wpdb;
		$srcCode = Router::sourceLang();
		$like    = $wpdb->esc_like( $wpdb->prefix . 'trp_dictionary_' ) . '%';
		$tables  = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		$found   = array();

		if ( ! is_array( $tables ) ) {
			return $found;
		}

		$prefixLen = strlen( $wpdb->prefix . 'trp_dictionary_' );
		foreach ( $tables as $tbl ) {
			$tblStr = (string) $tbl;
			if ( 1 !== preg_match( '/^[A-Za-z0-9_]+$/', $tblStr ) ) {
				continue;
			}
			$suffix = substr( $tblStr, $prefixLen );
			// Typical TRP table suffix: `en_us_es_es`, `en_us_ar`, `en_gb_fr_fr`.
			$targetCode = null;
			if ( preg_match( '/^[a-z]{2}(?:_[a-z]{2})?_([a-z]{2}(?:_[a-z]{2})?)$/i', $suffix, $m ) ) {
				$targetCode = self::mapTrpLocaleToCode( $m[1] );
			}
			if ( null === $targetCode || $targetCode === $srcCode ) {
				continue;
			}

			$human   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tblStr}` WHERE status = 2 AND translated <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$machine = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$tblStr}` WHERE status = 1 AND translated <> ''" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

			$found[] = array(
				'table'         => $tblStr,
				'target_code'   => $targetCode,
				'human_count'   => $human,
				'machine_count' => $machine,
			);
		}

		return $found;
	}

	/**
	 * Execute selective import from discovered TRP dictionary tables.
	 *
	 * @param string $mode `'human_only'` (`status = 2` only, default) or `'all'` (`status IN (1, 2)`).
	 * @return array<string,mixed>
	 */
	public static function import( string $mode = 'human_only' ): array {
		global $wpdb;
		$tables      = self::discoverTables();
		$includeAuto = ( 'all' === $mode );
		$segTbl      = $wpdb->prefix . 'evot_segments';
		$now         = current_time( 'mysql' );

		$importedHuman   = 0;
		$importedMachine = 0;
		$discardedSlop   = 0;
		$touchedLangs    = array();

		foreach ( $tables as $meta ) {
			$tbl  = $meta['table'];
			$lang = $meta['target_code'];
			$cond = $includeAuto ? 'status IN (1, 2)' : 'status = 2';

			if ( ! $includeAuto ) {
				$discardedSlop += (int) $meta['machine_count'];
			}

			$offset = 0;
			$batch  = 1000;
			while ( true ) {
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT original, translated, status FROM `{$tbl}` WHERE {$cond} AND original <> '' AND translated <> '' ORDER BY id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$batch,
						$offset
					),
					ARRAY_A
				);
				if ( empty( $rows ) ) {
					break;
				}

				foreach ( $rows as $r ) {
					$orig = BundleStore::normalize( (string) $r['original'] );
					$tran = trim( (string) $r['translated'] );
					if ( '' === $orig || '' === $tran || $orig === $tran ) {
						continue;
					}
					$st   = ( (int) $r['status'] >= 2 ) ? 2 : 1;
					$hash = sha1( $orig );

					$exists = $wpdb->get_row(
						$wpdb->prepare( "SELECT id, status FROM {$segTbl} WHERE lang = %s AND seg_hash = %s LIMIT 1", $lang, $hash ),
						ARRAY_A
					);
					if ( $exists ) {
						if ( (int) $exists['status'] < $st ) {
							$wpdb->update(
								$segTbl,
								array(
									'translated_text' => $tran,
									'status'          => $st,
									'updated_at'      => $now,
								),
								array( 'id' => (int) $exists['id'] ),
								array( '%s', '%d', '%s' ),
								array( '%d' )
							);
						} else {
							continue;
						}
					} else {
						$wpdb->insert(
							$segTbl,
							array(
								'lang'            => $lang,
								'seg_hash'        => $hash,
								'post_id'         => 0,
								'ctx'             => 'body',
								'source_text'     => $orig,
								'translated_text' => $tran,
								'status'          => $st,
								'updated_at'      => $now,
							),
							array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%s' )
						);
					}

					$touchedLangs[ $lang ] = true;
					if ( 2 === $st ) {
						++$importedHuman;
					} else {
						++$importedMachine;
					}
				}

				if ( count( $rows ) < $batch ) {
					break;
				}
				$offset += $batch;
			}
		}

		foreach ( array_keys( $touchedLangs ) as $lc ) {
			BundleStore::compileSnapshot( (string) $lc, 0 );
		}

		return array(
			'ok'               => true,
			'mode'             => $includeAuto ? 'all' : 'human_only',
			'tables_found'     => count( $tables ),
			'imported_human'   => $importedHuman,
			'imported_machine' => $importedMachine,
			'discarded_slop'   => $discardedSlop,
			'languages'        => array_keys( $touchedLangs ),
		);
	}
}
