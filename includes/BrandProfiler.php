<?php
/**
 * Zero-API-cost automatic Brand Persona & Protected Terms profiler.
 *
 * Scans the site's core identity pages (Homepage, About / About Us, Contact / Contact Us,
 * site title/tagline, SEO meta descriptions, and Organization JSON-LD) directly from the
 * local WordPress database to draft `brand_context` and `protected_terms` automatically —
 * while remaining 100% compatible with manual editing and non-destructive term merging.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class BrandProfiler {

	/**
	 * Slug candidates for About and Contact identity pages (ordered by priority).
	 *
	 * @var array<string,array<int,string>>
	 */
	private static $roleSlugs = array(
		'about'   => array( 'about', 'about-us', 'company', 'our-story', 'who-we-are', 'our-factory' ),
		'contact' => array( 'contact', 'contact-us', 'get-in-touch', 'inquiry', 'contact-info' ),
	);

	/**
	 * Detect brand persona & protected terms from the live WordPress site.
	 *
	 * @param bool $useLlm Whether to optionally polish `brand_context` with the configured LLM API.
	 * @return array<string,mixed>
	 */
	public static function detect( bool $useLlm = false ): array {
		$sources = self::collectSiteSources();
		$result  = self::analyzeFromSources( $sources );

		$result['used_llm'] = false;
		if ( $useLlm && '' !== trim( (string) Options::get( 'llm_api_key', '' ) ) && class_exists( LlmClient::class ) ) {
			$refined = self::refineContextWithLlm( $result );
			if ( '' !== $refined ) {
				$result['brand_context'] = $refined;
				$result['used_llm']      = true;
			}
		}

		return $result;
	}

	/**
	 * Collect site identity metadata + Home / About / Contact page content from local WordPress DB.
	 *
	 * @return array<string,mixed>
	 */
	public static function collectSiteSources(): array {
		$siteName = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'name' ) ) : '';
		$tagline  = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'description' ) ) : '';
		$homeUrl  = function_exists( 'home_url' ) ? (string) home_url( '/' ) : '';
		$pages    = array();
		$seenIds  = array();

		// 1. Homepage (static front page or `home` slug).
		$frontId = (int) get_option( 'page_on_front', 0 );
		$homePost = ( $frontId > 0 && function_exists( 'get_post' ) ) ? get_post( $frontId ) : null;
		if ( ! $homePost && function_exists( 'get_page_by_path' ) ) {
			$homePost = get_page_by_path( 'home', OBJECT, 'page' );
		}
		if ( $homePost && is_object( $homePost ) && 'publish' === (string) ( $homePost->post_status ?? 'publish' ) ) {
			$pid              = (int) $homePost->ID;
			$seenIds[ $pid ]  = true;
			$pages[]          = self::extractPostPayload( 'home', $homePost );
		}

		// 2. About & Contact pages.
		if ( function_exists( 'get_page_by_path' ) ) {
			foreach ( self::$roleSlugs as $role => $slugs ) {
				foreach ( $slugs as $slug ) {
					$p = get_page_by_path( $slug, OBJECT, 'page' );
					if ( $p && is_object( $p ) && 'publish' === (string) ( $p->post_status ?? 'publish' ) ) {
						$pid = (int) $p->ID;
						if ( isset( $seenIds[ $pid ] ) ) {
							continue;
						}
						$seenIds[ $pid ] = true;
						$pages[]         = self::extractPostPayload( $role, $p );
						break;
					}
				}
			}
		}

		return array(
			'site_name' => $siteName,
			'tagline'   => $tagline,
			'home_url'  => $homeUrl,
			'pages'     => $pages,
		);
	}

	/**
	 * Build a normalized source payload for one WordPress page object.
	 *
	 * @param string $role Role key (`home` | `about` | `contact`).
	 * @param object $post WP_Post-like object.
	 * @return array<string,mixed>
	 */
	private static function extractPostPayload( string $role, object $post ): array {
		$pid      = (int) ( $post->ID ?? 0 );
		$metaDesc = '';
		if ( $pid > 0 && function_exists( 'get_post_meta' ) ) {
			foreach ( array( 'rank_math_description', '_yoast_wpseo_metadesc', '_aioseo_description' ) as $mk ) {
				$v = trim( (string) get_post_meta( $pid, $mk, true ) );
				if ( '' !== $v ) {
					$metaDesc = $v;
					break;
				}
			}
		}

		return array(
			'role'      => $role,
			'post_id'   => $pid,
			'slug'      => (string) ( $post->post_name ?? $role ),
			'title'     => (string) ( $post->post_title ?? '' ),
			'meta_desc' => $metaDesc,
			'html'      => (string) ( $post->post_content ?? '' ),
		);
	}

	/**
	 * Pure deterministic analyzer: turns site metadata + Home/About/Contact HTML into a concise
	 * factual `brand_context` and deduplicated `protected_terms` list without external API calls.
	 *
	 * @param array<string,mixed> $sources Output of `collectSiteSources()` (or test fixture).
	 * @return array<string,mixed>
	 */
	public static function analyzeFromSources( array $sources ): array {
		$siteName = trim( (string) ( $sources['site_name'] ?? '' ) );
		$tagline  = trim( (string) ( $sources['tagline'] ?? '' ) );
		$pages    = is_array( $sources['pages'] ?? null ) ? $sources['pages'] : array();

		$scannedLabels = array();
		$orgName       = '';
		$orgDesc       = '';
		$orgLocation   = '';
		$roleData      = array();
		$allPlainText  = trim( $siteName . "\n" . $tagline );
		$terms         = array();

		if ( '' !== $siteName ) {
			// Split clean brand name before pipe/dash separator if site title is long.
			$brandShort = trim( (string) preg_split( '/\s*[\|\–\—\-:]\s*/u', $siteName )[0] );
			if ( '' !== $brandShort && mb_strlen( $brandShort, 'UTF-8' ) <= 40 ) {
				$terms[] = $brandShort;
			}
		}

		foreach ( $pages as $pg ) {
			$role     = (string) ( $pg['role'] ?? 'page' );
			$title    = trim( (string) ( $pg['title'] ?? '' ) );
			$metaDesc = trim( (string) ( $pg['meta_desc'] ?? '' ) );
			$html     = (string) ( $pg['html'] ?? '' );

			$scannedLabels[] = array(
				'role'    => $role,
				'post_id' => (int) ( $pg['post_id'] ?? 0 ),
				'slug'    => (string) ( $pg['slug'] ?? $role ),
				'title'   => '' !== $title ? $title : strtoupper( $role ),
			);

			// 1. Inspect embedded JSON-LD for Organization / LocalBusiness facts.
			if ( preg_match_all( '#<script\b[^>]*ld\+json[^>]*>(.*?)</script>#is', $html, $ldMatches ) ) {
				foreach ( $ldMatches[1] as $rawJson ) {
					$decoded = json_decode( trim( $rawJson ), true );
					if ( ! is_array( $decoded ) ) {
						continue;
					}
					$nodes = isset( $decoded['@graph'] ) && is_array( $decoded['@graph'] ) ? $decoded['@graph'] : array( $decoded );
					foreach ( $nodes as $node ) {
						if ( ! is_array( $node ) ) {
							continue;
						}
						$typeStr = is_array( $node['@type'] ?? null ) ? implode( ',', $node['@type'] ) : (string) ( $node['@type'] ?? '' );
						if ( preg_match( '/Organization|LocalBusiness|FurnitureStore|Corporation|Store|Manufacturer/i', $typeStr ) ) {
							if ( '' === $orgName && ! empty( $node['name'] ) && is_string( $node['name'] ) ) {
								$orgName = trim( $node['name'] );
							}
							if ( '' === $orgDesc && ! empty( $node['description'] ) && is_string( $node['description'] ) ) {
								$orgDesc = trim( $node['description'] );
							}
							if ( '' === $orgLocation && ! empty( $node['address'] ) && is_array( $node['address'] ) ) {
								$addrParts = array();
								foreach ( array( 'addressLocality', 'addressRegion', 'addressCountry' ) as $ak ) {
									if ( ! empty( $node['address'][ $ak ] ) && is_string( $node['address'][ $ak ] ) ) {
										$addrParts[] = trim( $node['address'][ $ak ] );
									}
								}
								if ( ! empty( $addrParts ) ) {
									$orgLocation = implode( ', ', array_unique( $addrParts ) );
								}
							}
						}
					}
				}
			}

			// 2. Strip scripts, styles, and shortcodes before extracting visible H1 / prose.
			$cleanHtml = (string) preg_replace( '#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html );
			$cleanHtml = (string) preg_replace( '#\[[^\]]+\]#', ' ', $cleanHtml );

			$h1 = '';
			if ( preg_match( '#<h1\b[^>]*>(.*?)</h1>#is', $cleanHtml, $mH1 ) ) {
				$h1 = self::cleanText( $mH1[1] );
			}

			$lead = '';
			if ( preg_match_all( '#<p\b[^>]*>(.*?)</p>#is', $cleanHtml, $mPs ) ) {
				foreach ( $mPs[1] as $rawP ) {
					$pt = self::cleanText( $rawP );
					if ( mb_strlen( $pt, 'UTF-8' ) >= 32 ) {
						$lead = self::truncateSentence( $pt, 180 );
						break;
					}
				}
			}

			$plain = self::cleanText( $cleanHtml );
			if ( '' !== $metaDesc ) {
				$plain = $metaDesc . "\n" . $plain;
			}
			$allPlainText .= "\n" . $plain;

			$roleData[ $role ] = array(
				'title'     => $title,
				'h1'        => $h1,
				'meta_desc' => $metaDesc,
				'lead'      => $lead,
				'plain'     => $plain,
			);
		}

		// 3. Extract Brand Name (prefer JSON-LD Organization name or short Site Name).
		$brandName = '' !== $orgName ? $orgName : ( '' !== $siteName ? trim( (string) preg_split( '/\s*[\|\–\—\-:]\s*/u', $siteName )[0] ) : '' );
		if ( '' !== $brandName && mb_strlen( $brandName, 'UTF-8' ) <= 60 ) {
			array_unshift( $terms, $brandName );
		}

		// 4. Extract real certifications, standards, trade acronyms, emails, and SKU patterns found on the site.
		$certPattern = '/\b(?:ISO\s*\d{4,5}(?::\d{4})?|FSC(?:-C\d+)?|BS\s*\d{4}|CAL\s*\d{3}|16\s*CFR\s*\d{4}|EPA-CARB(?:\s*\(?P2\)?)?|CARB\s*P2|OEKO-TEX|SGS|Intertek|TÜV|TUV|RoHS|REACH|ASTM|ANSI\/BIFMA|GMP|FDA|UL\s*\d{3,4})\b/u';
		if ( preg_match_all( $certPattern, $allPlainText, $mCerts ) ) {
			foreach ( $mCerts[0] as $c ) {
				$terms[] = trim( (string) preg_replace( '/\s+/', ' ', $c ) );
			}
		}

		$acronymPattern = '/\b(?:OEM|ODM|MOQ|20GP|40HQ|EXW|FOB|CIF|DDP|COM|COL|B2B|B2C|SaaS|API)\b/';
		if ( preg_match_all( $acronymPattern, $allPlainText, $mAcro ) ) {
			foreach ( $mAcro[0] as $a ) {
				$terms[] = $a;
			}
		}

		if ( preg_match_all( '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/', $allPlainText, $mMail ) ) {
			foreach ( array_slice( array_unique( $mMail[0] ), 0, 3 ) as $em ) {
				$terms[] = $em;
			}
		}

		// Detect genuine model/SKU codes (e.g. NV-550, G2059, MC2406) capped cleanly at 8 entries.
		if ( preg_match_all( '/\b([A-Z]{1,3}-?\d{3,5}[A-Z]?)\b/', $allPlainText, $mSkus ) ) {
			$skuCount = 0;
			foreach ( $mSkus[1] as $sku ) {
				if ( preg_match( '/^(?:ISO|CFR|CAL|BS|EN|UL)\d/i', $sku ) ) {
					continue;
				}
				$terms[] = $sku;
				++$skuCount;
				if ( $skuCount >= 8 ) {
					break;
				}
			}
		}

		$terms = self::dedupeTerms( $terms, 28 );

		// 5. Synthesize concise, factual `brand_context` (zero fabricated claims).
		$parts = array();

		$homeInfo    = $roleData['home'] ?? array();
		$aboutInfo   = $roleData['about'] ?? array();
		$contactInfo = $roleData['contact'] ?? array();

		$primaryPos = '' !== ( $homeInfo['h1'] ?? '' )
			? (string) $homeInfo['h1']
			: ( '' !== $tagline ? $tagline : (string) ( $homeInfo['meta_desc'] ?? '' ) );

		if ( '' !== $brandName && '' !== $primaryPos ) {
			$parts[] = sprintf( '%s — %s.', $brandName, rtrim( $primaryPos, '.。' ) );
		} elseif ( '' !== $primaryPos ) {
			$parts[] = rtrim( $primaryPos, '.。' ) . '.';
		} elseif ( '' !== $brandName ) {
			$parts[] = sprintf( 'Official website of %s.', $brandName );
		}

		$aboutSnippet = '';
		if ( '' !== $orgDesc ) {
			$aboutSnippet = self::truncateSentence( $orgDesc, 160 );
		} elseif ( ! empty( $aboutInfo['meta_desc'] ) ) {
			$aboutSnippet = self::truncateSentence( (string) $aboutInfo['meta_desc'], 160 );
		} elseif ( ! empty( $aboutInfo['lead'] ) ) {
			$aboutSnippet = (string) $aboutInfo['lead'];
		} elseif ( ! empty( $homeInfo['lead'] ) ) {
			$aboutSnippet = (string) $homeInfo['lead'];
		}
		if ( '' !== $aboutSnippet && ( empty( $parts ) || false === stripos( $parts[0], $aboutSnippet ) ) ) {
			$parts[] = rtrim( $aboutSnippet, '.。' ) . '.';
		}

		// Location hint from JSON-LD or Contact page.
		if ( '' === $orgLocation && ! empty( $contactInfo['plain'] ) ) {
			if ( preg_match( '/\b([A-Z][a-z]+,\s*(?:Guangdong|Zhejiang|Jiangsu|Shanghai|Beijing|Shenzhen|Foshan|California|Texas|New York|London|Milan|Italy|Germany|China|USA|UK)(?:,\s*[A-Z][a-z]+)?)\b/', (string) $contactInfo['plain'], $mLoc ) ) {
				$orgLocation = trim( $mLoc[1] );
			}
		}
		if ( '' !== $orgLocation ) {
			$parts[] = sprintf( 'Primary location: %s.', $orgLocation );
		}

		// Detect B2B vs B2C commercial tone from real site vocabulary.
		$isB2b = (bool) preg_match( '/\b(OEM|ODM|MOQ|wholesale|manufacturer|factory|container|20GP|40HQ|B2B|distributor|procurement)\b/i', $allPlainText );
		$parts[] = $isB2b
			? 'Tone: authoritative, concise B2B trade and engineering register for international buyers; localize with native procurement search terms and preserve all brand names, certifications, model codes, and contact details verbatim.'
			: 'Tone: idiomatic, trustworthy brand voice tailored to native readers and local search intent; avoid literal word-for-word translation and preserve brand names and technical specifications verbatim.';

		$brandContext = trim( implode( ' ', $parts ) );

		return array(
			'ok'              => true,
			'brand_name'      => $brandName,
			'location'        => $orgLocation,
			'is_b2b'          => $isB2b,
			'sources'         => $scannedLabels,
			'brand_context'   => $brandContext,
			'terms'           => $terms,
			'protected_terms' => implode( "\n", $terms ),
		);
	}

	/**
	 * Merge newly detected protected terms with existing manual terms (case-insensitive dedup,
	 * preserving every user-authored entry first).
	 *
	 * @param string            $existingRaw Current `protected_terms` textarea value.
	 * @param array<int,string> $detected    Newly extracted terms.
	 */
	public static function mergeProtectedTerms( string $existingRaw, array $detected ): string {
		$existing = preg_split( '/\r?\n/', $existingRaw, -1, PREG_SPLIT_NO_EMPTY );
		$merged   = self::dedupeTerms( array_merge( (array) $existing, $detected ), 60 );
		return implode( "\n", $merged );
	}

	/**
	 * Safe first-activation auto-seed: only populates `brand_context` and merges `protected_terms`
	 * when `brand_context` is still the stock placeholder AND at least 1 core page exists.
	 * Never overwrites customized user settings.
	 */
	public static function maybeAutoSeedDefaults(): bool {
		$defaults = Options::defaults();
		$curCtx   = trim( (string) Options::get( 'brand_context', '' ) );
		if ( '' !== $curCtx && $curCtx !== trim( (string) $defaults['brand_context'] ) ) {
			return false;
		}

		$detected = self::detect( false );
		if ( empty( $detected['sources'] ) || '' === trim( (string) $detected['brand_context'] ) ) {
			return false;
		}

		$mergedTerms = self::mergeProtectedTerms(
			(string) Options::get( 'protected_terms', '' ),
			(array) ( $detected['terms'] ?? array() )
		);

		Options::patch(
			array(
				'brand_context'   => (string) $detected['brand_context'],
				'protected_terms' => $mergedTerms,
			)
		);
		return true;
	}

	/**
	 * Optional LLM polish using the site's already-configured provider in Tab 5 (fail-open).
	 *
	 * @param array<string,mixed> $detected Output from `analyzeFromSources()`.
	 */
	private static function refineContextWithLlm( array $detected ): string {
		$draft = (string) ( $detected['brand_context'] ?? '' );
		$terms = implode( ', ', (array) ( $detected['terms'] ?? array() ) );
		$sys   = 'You write concise 2-3 sentence Brand Localization Context briefs for an AI website translation engine. Stay strictly factual to the provided site extract. Return plain text only (no markdown, no bullets).';
		$usr   = "Draft extracted from Homepage / About / Contact:\n{$draft}\nDetected Terms: {$terms}\n\nRewrite into one crisp, factual 2-3 sentence brand & audience localization brief:";

		$res = LlmClient::chat( $sys, $usr, 0.2 );
		if ( ! empty( $res['ok'] ) && ! empty( $res['content'] ) ) {
			$txt = trim( wp_strip_all_tags( (string) $res['content'] ) );
			if ( mb_strlen( $txt, 'UTF-8' ) >= 20 && mb_strlen( $txt, 'UTF-8' ) <= 600 ) {
				return $txt;
			}
		}
		return '';
	}

	/**
	 * Clean HTML fragment to single-spaced plain text.
	 */
	private static function cleanText( string $html ): string {
		$txt = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $txt ) );
	}

	/**
	 * Truncate text cleanly at sentence or word boundary.
	 */
	private static function truncateSentence( string $text, int $maxLen ): string {
		if ( mb_strlen( $text, 'UTF-8' ) <= $maxLen ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, $maxLen, 'UTF-8' );
		$pos = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
		if ( false !== $pos && $pos > (int) ( $maxLen * 0.6 ) ) {
			$cut = mb_substr( $cut, 0, $pos, 'UTF-8' );
		}
		return rtrim( $cut, " ,;:-–—" );
	}

	/**
	 * Case-insensitive term deduplication with upper cap.
	 *
	 * @param array<int,string> $items Raw terms.
	 * @param int               $limit Max items.
	 * @return array<int,string>
	 */
	private static function dedupeTerms( array $items, int $limit ): array {
		$seen = array();
		$out  = array();
		foreach ( $items as $raw ) {
			$t = trim( (string) $raw );
			if ( '' === $t || mb_strlen( $t, 'UTF-8' ) < 2 ) {
				continue;
			}
			$k = strtolower( $t );
			if ( isset( $seen[ $k ] ) ) {
				continue;
			}
			$seen[ $k ] = true;
			$out[]      = $t;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}
