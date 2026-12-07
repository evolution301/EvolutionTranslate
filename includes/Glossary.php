<?php
/**
 * Brand term protector, SKU/number & <b1>/<a1> placeholder integrity verifier, and dual-track LLM prompt builder.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class Glossary {

	/**
	 * Return list of brand/proper terms that must remain verbatim in translations.
	 *
	 * @return array<int,string>
	 */
	public static function protectedTerms(): array {
		$raw   = (string) Options::get( 'protected_terms', '' );
		$lines = preg_split( '/\r?\n/', $raw, -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $lines as $ln ) {
			$t = trim( (string) $ln );
			if ( '' !== $t && ! in_array( $t, $out, true ) ) {
				$out[] = $t;
			}
		}
		return $out;
	}

	/**
	 * Return structured glossary overrides for a target language.
	 *
	 * @param string $lang Target language code.
	 * @return array<string,string>
	 */
	public static function pairsForLang( string $lang ): array {
		$raw  = (string) Options::get( 'glossary_json', '{}' );
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) ) {
			return array();
		}
		$out = array();
		foreach ( $data as $term => $val ) {
			if ( is_array( $val ) && isset( $val[ $lang ] ) && is_string( $val[ $lang ] ) && '' !== trim( $val[ $lang ] ) ) {
				$out[ (string) $term ] = trim( $val[ $lang ] );
			} elseif ( is_string( $val ) && '' !== trim( $val ) ) {
				$out[ (string) $term ] = trim( $val );
			}
		}
		return $out;
	}

	/**
	 * Build strict dual-track (Q8 Transcreation + Q11 <b1>/<a1> Block Reordering) instructions for LLM / Antigravity agents.
	 */
	public static function buildPromptRules( string $lang ): string {
		$info          = Languages::get( $lang );
		$langLabel     = $info ? "{$info['name_en']} ({$info['native']}, locale {$info['locale']})" : $lang;
		$brandCtx      = trim( (string) Options::get( 'brand_context', '' ) );
		$protected     = self::protectedTerms();
		$pairs         = self::pairsForLang( $lang );
		$transcreation = (bool) Options::get( 'transcreation_seo', 1 );

		$lines   = array();
		$lines[] = "Target Language: {$langLabel}.";
		if ( 'pt' === $lang ) {
			$lines[] = 'Dialect Standard: European Portuguese (pt-PT) unless context specifies otherwise.';
		} elseif ( 'ar' === $lang ) {
			$lines[] = 'Dialect Standard: Modern Standard Arabic (MSA) suitable for high-end commercial & architectural trade. Preserve Latin model codes, phone numbers, and measurements cleanly.';
		}
		if ( '' !== $brandCtx ) {
			$lines[] = "Site & Brand Context: {$brandCtx}";
		}
		$lines[] = 'Dual-Track Localization Rules:';
		if ( $transcreation ) {
			$lines[] = '1. TRACK A (SEO/GEO Transcreation — role = title | meta_desc | jsonld): Do NOT translate literally word-for-word. Rewrite using high-intent native buyer search keywords in the target market while strictly respecting Google display limits (title <= 65 characters, meta_desc <= 158 characters).';
		} else {
			$lines[] = '1. Keep SEO title <= 65 characters and meta_desc <= 158 characters.';
		}
		$lines[] = '2. TRACK B (Whole-Sentence Block & Inline Tag Reordering — role = block | body | alt | attr): Perform idiomatic page-context semantic localization. When an input contains numbered inline placeholders like `<b1>...</b1>`, `<a1>...</a1>`, `<em1>...</em1>`, or `<span1>...</span1>`, you MUST preserve every placeholder tag pair intact, and you MAY freely reorder them to produce 100% natural target-language sentence word order. Never invent new HTML tags.';
		$lines[] = '3. Preserve ALL model/SKU codes (e.g. G2059, B2601, CT016, 40HQ, 20GP), percentages, certifications (ISO 9001, FSC-C023485, BS 5852, CAL 117), dimensions, emails, and phone numbers verbatim.';

		if ( $protected ) {
			$lines[] = '4. Protected Brand/Entity Terms (keep verbatim): ' . implode( ', ', $protected ) . '.';
		}
		if ( $pairs ) {
			$gParts = array();
			foreach ( $pairs as $k => $v ) {
				$gParts[] = "\"{$k}\" => \"{$v}\"";
			}
			$lines[] = '5. Mandatory Domain Glossary: ' . implode( '; ', $gParts ) . '.';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Decide if a raw text string should NOT be sent for translation (pure numbers, SKU codes, URLs, emails, symbols).
	 */
	public static function isNonTranslatableToken( string $text ): bool {
		$t = trim( $text );
		if ( '' === $t || mb_strlen( $t, 'UTF-8' ) < 2 ) {
			return true;
		}
		if ( preg_match( '#^(https?://|mailto:|tel:|www\.)\S+$#i', $t ) ) {
			return true;
		}
		if ( filter_var( $t, FILTER_VALIDATE_EMAIL ) ) {
			return true;
		}
		if ( preg_match( '/^[+\-$€£¥0-9\s.,:\/×xX%°()–—|&]+$/u', $t ) ) {
			return true;
		}
		if ( preg_match( '/^[A-Z]{1,4}\d{2,6}[A-Z0-9\-]*$/', $t ) ) {
			return true;
		}
		foreach ( self::protectedTerms() as $pt ) {
			if ( 0 === strcasecmp( $t, $pt ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Verify that critical uppercase SKU codes and `<b1>`/`<a1>` placeholder pairs from source
	 * were not accidentally dropped in the translation.
	 *
	 * @return array{valid:bool,missing:array<int,string>,missing_tags:array<int,string>}
	 */
	public static function validateIntegrity( string $source, string $translated ): array {
		$missing     = array();
		$missingTags = array();

		if ( preg_match_all( '/\b[A-Z]{1,3}\d{2,5}[A-Z0-9]*\b|\b(?:20GP|40GP|40HQ)\b/', $source, $m ) ) {
			foreach ( array_unique( $m[0] ) as $sku ) {
				if ( false === stripos( $translated, $sku ) ) {
					$missing[] = $sku;
				}
			}
		}

		if ( preg_match_all( '/<((?:b|em|a|span|u|mark|small|sup|sub|abbr)\d+)>/i', $source, $tm ) ) {
			foreach ( array_unique( array_map( 'strtolower', $tm[1] ) ) as $tagId ) {
				if ( false === stripos( $translated, '<' . $tagId . '>' ) || false === stripos( $translated, '</' . $tagId . '>' ) ) {
					$missingTags[] = $tagId;
				}
			}
		}

		return array(
			'valid'        => empty( $missing ) && empty( $missingTags ),
			'missing'      => $missing,
			'missing_tags' => $missingTags,
		);
	}
}
