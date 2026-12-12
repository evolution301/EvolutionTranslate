<?php
/**
 * Multi-provider LLM client for autonomous whole-page semantic translation (v1.2.0).
 *
 * Key upgrades in v1.2.0:
 *  - Short numeric index protocol (`"1".."25"`) mapped locally back to 40-char `seg_hash`
 *    (eliminates hash transcription errors & cuts ~30% prompt/completion token waste).
 *  - 5-dimensional integrity verification + automatic targeted Repair Pass for missing items,
 *    dropped brand/protected terms, broken `<b1>/<a1>` pairs, SEO over-length, or untranslated echoes.
 *  - Refuses to persist broken `<b1>/<a1>` tags that would corrupt frontend DOM rendering.
 *  - Reasoning-model safe token budget (`max_tokens = 16384`) + configurable `llm_effort` (`low` fast/cost-saving
 *    vs `high` deep reasoning; automatically adapts `reasoning_effort` on DeepSeek/OpenAI & `thinkingBudget: 0`
 *    on Gemini Flash with graceful 400 fallback for legacy/custom gateways).
 *  - Built-in live semantic preview sandbox (`previewSample()`) for instant quality tuning before full-site runs.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class LlmClient {

	/**
	 * Determine whether runtime overrides switch the target provider preset or endpoint origin
	 * relative to the saved settings (requiring an explicit API key to prevent key exfiltration).
	 *
	 * @param array<string,mixed> $overrides Optional runtime overrides.
	 */
	public static function hasUnsavedOriginChange( array $overrides = array() ): bool {
		if ( empty( $overrides ) || ( ! isset( $overrides['llm_preset'] ) && ! isset( $overrides['llm_base_url'] ) ) ) {
			return false;
		}
		$savedPreset = (string) Options::get( 'llm_preset', 'deepseek' );
		$savedUrl    = (string) Options::get( 'llm_base_url', 'https://api.deepseek.com/v1' );
		$effPreset   = (string) ( $overrides['llm_preset'] ?? $savedPreset );
		$effUrl      = (string) ( $overrides['llm_base_url'] ?? $savedUrl );

		if ( isset( $overrides['llm_base_url'] ) && '' !== trim( (string) $overrides['llm_base_url'] ) && ! Options::isSafeHttpsUrl( $effUrl ) ) {
			return true;
		}
		$savedOrigin = Options::llmEndpointOrigin( $savedPreset, $savedUrl );
		$effOrigin   = Options::llmEndpointOrigin( $effPreset, $effUrl );
		if ( '' === $savedOrigin || '' === $effOrigin || $savedOrigin !== $effOrigin ) {
			return true;
		}
		if ( $effPreset !== $savedPreset && 'custom' !== $effPreset && 'custom' !== $savedPreset ) {
			return true;
		}
		return false;
	}

	/**
	 * Resolve effective API key while strictly preventing fallback to a saved key across different origins/providers.
	 *
	 * @param array<string,mixed> $overrides Optional runtime overrides.
	 */
	private static function resolveApiKey( array $overrides = array() ): string {
		if ( array_key_exists( 'llm_api_key', $overrides ) ) {
			return trim( (string) $overrides['llm_api_key'] );
		}
		if ( self::hasUnsavedOriginChange( $overrides ) ) {
			return '';
		}
		return trim( (string) Options::get( 'llm_api_key', '' ) );
	}

	/**
	 * Whether an autonomous LLM API key is configured (and valid for the effective origin).
	 *
	 * @param array<string,mixed> $overrides Optional runtime overrides.
	 */
	public static function isConfigured( array $overrides = array() ): bool {
		return '' !== self::resolveApiKey( $overrides );
	}

	/**
	 * General-purpose plain-text LLM chat helper (used by BrandProfiler::refineContextWithLlm()).
	 *
	 * @param string              $sysPrompt   System prompt.
	 * @param string              $userPrompt  User prompt.
	 * @param float               $temperature Sampling temperature (0.0 - 1.5).
	 * @param array<string,mixed> $overrides   Optional runtime overrides.
	 * @return array{ok:bool,content:string,error:string}
	 */
	public static function chat( string $sysPrompt, string $userPrompt, float $temperature = 0.2, array $overrides = array() ): array {
		if ( isset( $overrides['llm_base_url'] ) && '' !== trim( (string) $overrides['llm_base_url'] ) && ! Options::isSafeHttpsUrl( (string) $overrides['llm_base_url'] ) ) {
			return array(
				'ok'      => false,
				'content' => '',
				'error'   => 'Invalid LLM Base URL: must use https:// and a public non-private host.',
			);
		}
		if ( ! self::isConfigured( $overrides ) ) {
			return array(
				'ok'      => false,
				'content' => '',
				'error'   => self::hasUnsavedOriginChange( $overrides )
					? '更换服务商或自定义 API 地址时，请重新填写对应的 API Key（已阻止复用旧服务商密钥以防泄露）。'
					: 'LLM API Key is empty.',
			);
		}
		$res = self::dispatchHttpWithRetry( $sysPrompt, $userPrompt, $overrides, false, $temperature );
		return array(
			'ok'      => ! empty( $res['ok'] ),
			'content' => (string) ( $res['content'] ?? '' ),
			'error'   => (string) ( $res['error'] ?? '' ),
		);
	}

	/**
	 * Quick connectivity & JSON-output health test for the Admin panel.
	 *
	 * @param array<string,mixed> $overrides Optional unsaved UI overrides.
	 * @return array{ok:bool,message:string,latency_ms:float}
	 */
	public static function testConnection( array $overrides = array() ): array {
		$t0 = microtime( true );
		if ( isset( $overrides['llm_base_url'] ) && '' !== trim( (string) $overrides['llm_base_url'] ) && ! Options::isSafeHttpsUrl( (string) $overrides['llm_base_url'] ) ) {
			return array(
				'ok'         => false,
				'message'    => 'API Base URL 必须使用合法的公网 https:// 地址（已拦截非 HTTPS 或内网/回环地址）。',
				'latency_ms' => 0.0,
			);
		}
		if ( ! self::isConfigured( $overrides ) ) {
			$msg = self::hasUnsavedOriginChange( $overrides )
				? '检测到已切换服务商或自定义 Base URL，请重新填写对应服务商的 API Key（系统已阻止复用旧密钥）。'
				: '未填写 LLM API Key（你仍可随时使用「AI 助手接管」零 API 费模式）。';
			return array(
				'ok'         => false,
				'message'    => $msg,
				'latency_ms' => 0.0,
			);
		}

		$res = self::translateChunk(
			'es',
			array(
				array(
					'seg_hash' => sha1( 'Request Factory Quote' ),
					'ctx'      => 'body',
					'source'   => 'Request Factory Quote',
				),
			),
			'Connection verification test',
			$overrides
		);
		$ms = round( ( microtime( true ) - $t0 ) * 1000, 1 );
		if ( ! $res['ok'] ) {
			return array(
				'ok'         => false,
				'message'    => (string) $res['error'],
				'latency_ms' => $ms,
			);
		}
		$sample = reset( $res['translations'] );
		return array(
			'ok'         => true,
			'message'    => sprintf( '连接成功（%s ms）· 示例输出：%s', (string) $ms, (string) $sample ),
			'latency_ms' => $ms,
		);
	}

	/**
	 * Live semantic quality preview sandbox for Admin Tab 5 (lets site owners verify tone/prompt changes in seconds).
	 *
	 * @param string                                                      $lang       Target language code.
	 * @param array<int,array{seg_hash?:string,ctx:string,source:string}> $segments   Optional custom/real segments.
	 * @param array<string,mixed>                                         $overrides  Unsaved UI overrides (`llm_preset`, `llm_base_url`, `llm_model`, `llm_tone`, `llm_effort`, `llm_custom_prompt`).
	 * @return array<string,mixed>
	 */
	public static function previewSample( string $lang, array $segments = array(), array $overrides = array() ): array {
		$t0   = microtime( true );
		$lang = sanitize_key( $lang );
		if ( '' === $lang || null === Languages::get( $lang ) ) {
			$targets = Options::targetLangs();
			$lang    = ! empty( $targets ) ? $targets[0] : 'es';
		}
		if ( isset( $overrides['llm_base_url'] ) && '' !== trim( (string) $overrides['llm_base_url'] ) && ! Options::isSafeHttpsUrl( (string) $overrides['llm_base_url'] ) ) {
			return array(
				'ok'         => false,
				'lang'       => $lang,
				'message'    => 'API Base URL 必须使用合法的公网 https:// 地址（已拦截非 HTTPS 或内网/回环地址）。',
				'latency_ms' => 0.0,
			);
		}
		if ( ! self::isConfigured( $overrides ) ) {
			$msg = self::hasUnsavedOriginChange( $overrides )
				? '检测到已切换服务商或自定义 Base URL，请重新填写对应服务商的 API Key 再试翻预览。'
				: '请先填写并保存有效的 LLM API Key，再执行语义试翻预览。';
			return array(
				'ok'         => false,
				'lang'       => $lang,
				'message'    => $msg,
				'latency_ms' => 0.0,
			);
		}

		if ( empty( $segments ) ) {
			$brand    = trim( (string) ( $overrides['brand_name'] ?? get_bloginfo( 'name' ) ) );
			$brandTag = '' !== $brand ? $brand : 'BrandStudio';
			$segments = array(
				array(
					'ctx'    => 'title',
					'source' => 'Direct OEM & ODM Manufacturer for Global B2B Buyers — ' . $brandTag,
				),
				array(
					'ctx'    => 'meta_desc',
					'source' => 'Factory-direct production with ISO 9001:2015 certification, flexible MOQ, and 40HQ mixed container export. Request wholesale pricing today.',
				),
				array(
					'ctx'    => 'block',
					'source' => 'Crafted in our <b1>certified production base</b1>, model <a1>M205</a1> combines <em1>commercial-grade durability</em1> with 18-day sample turnaround.',
				),
				array(
					'ctx'    => 'body',
					'source' => 'Request Factory Quote',
				),
			);
		}

		$normalized = array();
		foreach ( array_slice( $segments, 0, 6 ) as $idx => $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$ctx = sanitize_key( (string) ( $s['ctx'] ?? 'body' ) );
			if ( '' === $ctx ) {
				$ctx = 'body';
			}
			$src = mb_substr( trim( (string) ( $s['source'] ?? '' ) ), 0, 1000, 'UTF-8' );
			if ( '' === $src ) {
				continue;
			}
			$h            = ! empty( $s['seg_hash'] ) ? (string) $s['seg_hash'] : sha1( $ctx . "\x1f" . $src . '#' . $idx );
			$normalized[] = array(
				'seg_hash' => $h,
				'ctx'      => $ctx,
				'source'   => $src,
			);
		}

		if ( empty( $normalized ) ) {
			return array(
				'ok'         => false,
				'lang'       => $lang,
				'message'    => '请提供至少一段非空的源文本用于试翻预览。',
				'latency_ms' => 0.0,
			);
		}

		$res = self::translateChunk( $lang, $normalized, 'Live Semantic Quality Preview', $overrides );
		$ms  = round( ( microtime( true ) - $t0 ) * 1000, 1 );
		if ( ! $res['ok'] ) {
			return array(
				'ok'         => false,
				'lang'       => $lang,
				'message'    => (string) $res['error'],
				'latency_ms' => $ms,
			);
		}

		$rows = array();
		foreach ( $normalized as $item ) {
			$h   = $item['seg_hash'];
			$dst = (string) ( $res['translations'][ $h ] ?? '' );
			$chk = '' !== $dst ? Glossary::validateIntegrity( $item['source'], $dst, $item['ctx'] ) : array( 'valid' => false, 'reasons' => array( 'missing_output' ) );
			$rows[] = array(
				'ctx'        => $item['ctx'],
				'source'     => $item['source'],
				'translated' => $dst,
				'char_len'   => mb_strlen( $dst, 'UTF-8' ),
				'valid'      => ! empty( $chk['valid'] ),
				'issues'     => $chk['reasons'] ?? array(),
			);
		}

		return array(
			'ok'         => true,
			'lang'       => $lang,
			'latency_ms' => $ms,
			'repaired'   => (int) ( $res['repaired'] ?? 0 ),
			'rows'       => $rows,
			'message'    => sprintf( '试翻完成（%s ms · %s · 自动修复 %d 条）', (string) $ms, strtoupper( $lang ), (int) ( $res['repaired'] ?? 0 ) ),
		);
	}

	/**
	 * Translate an entire page's dirty segments in coherent page-aware batches.
	 *
	 * @param string                                                  $lang              Target language code.
	 * @param array<int,array{seg_hash:string,ctx:string,source:string}> $dirtyItems     Untranslated segments.
	 * @param string                                                  $pageSummary       Page title / URL context.
	 * @param array<string,mixed>                                     $overrides         Optional runtime overrides.
	 * @param callable|null                                           $onChunkTranslated Optional `function(array $chunkTranslations, array $chunk): void` callback for incremental persistence.
	 * @return array{ok:bool,translations:array<string,string>,error:string,repaired?:int,rejected?:int}
	 */
	public static function translateBundle( string $lang, array $dirtyItems, string $pageSummary = '', array $overrides = array(), ?callable $onChunkTranslated = null ): array {
		if ( empty( $dirtyItems ) ) {
			return array( 'ok' => true, 'translations' => array(), 'error' => '', 'repaired' => 0, 'rejected' => 0 );
		}
		if ( ! self::isConfigured( $overrides ) ) {
			return array( 'ok' => false, 'translations' => array(), 'error' => 'LLM API Key is empty.' );
		}

		// Chunk into <= 25 segments per request: keeps reasoning models well below token limits while preserving full-page coherence.
		$chunks        = array_chunk( array_values( $dirtyItems ), 25 );
		$merged        = array();
		$totalRepaired = 0;
		$totalRejected = 0;

		foreach ( $chunks as $chunk ) {
			$res = self::translateChunk( $lang, $chunk, $pageSummary, $overrides );
			if ( ! $res['ok'] ) {
				return array(
					'ok'           => false,
					'translations' => $merged,
					'error'        => $res['error'],
					'repaired'     => $totalRepaired,
					'rejected'     => $totalRejected,
				);
			}
			foreach ( $res['translations'] as $h => $tr ) {
				$merged[ $h ] = $tr;
			}
			if ( null !== $onChunkTranslated && ! empty( $res['translations'] ) ) {
				$onChunkTranslated( $res['translations'], $chunk );
			}
			$totalRepaired += (int) ( $res['repaired'] ?? 0 );
			$totalRejected += (int) ( $res['rejected'] ?? 0 );
		}

		return array(
			'ok'           => ! empty( $merged ),
			'translations' => $merged,
			'error'        => empty( $merged ) ? 'All translated segments failed integrity verification.' : '',
			'repaired'     => $totalRepaired,
			'rejected'     => $totalRejected,
		);
	}

	/**
	 * Translate one bounded chunk using short numeric IDs + 5D integrity check + targeted repair pass.
	 *
	 * @param string                                                  $lang        Target language.
	 * @param array<int,array{seg_hash:string,ctx:string,source:string}> $chunk       Segments chunk.
	 * @param string                                                  $pageSummary Page summary.
	 * @param array<string,mixed>                                     $overrides   Optional overrides.
	 * @return array{ok:bool,translations:array<string,string>,error:string,repaired?:int,rejected?:int}
	 */
	private static function translateChunk( string $lang, array $chunk, string $pageSummary, array $overrides = array() ): array {
		$rules   = Glossary::buildPromptRules( $lang, $overrides );
		$payload = array();
		$idxMap  = array(); // "1" => item

		foreach ( array_values( $chunk ) as $i => $item ) {
			$shortId            = (string) ( $i + 1 );
			$idxMap[ $shortId ] = $item;
			$payload[]          = array(
				'id'   => $shortId,
				'role' => $item['ctx'],
				'text' => $item['source'],
			);
		}

		$sysPrompt = "You are an elite native localization director and SEO/GEO strategist.\n"
			. $rules . "\n\n"
			. 'Return ONLY a valid JSON object mapping each short numeric string `"id"` (`"1"`, `"2"`, ...) to its translated string: `{"1": "<translated text>", "2": "..."}`. Do not wrap in markdown fences or add commentary.';

		$userPrompt = ( '' !== $pageSummary ? "Page Context: {$pageSummary}\n\n" : '' )
			. "Segments to localize (JSON):\n"
			. wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$rawRes = self::dispatchHttpWithRetry( $sysPrompt, $userPrompt, $overrides );
		if ( ! $rawRes['ok'] ) {
			return array( 'ok' => false, 'translations' => array(), 'error' => $rawRes['error'] );
		}

		$parsed = self::parseJsonObject( $rawRes['content'] );
		if ( ! is_array( $parsed ) || empty( $parsed ) || array_key_exists( 0, $parsed ) || array_key_exists( '0', $parsed ) || array_key_exists( '#0', $parsed ) ) {
			return array(
				'ok'           => false,
				'translations' => array(),
				'error'        => 'LLM returned invalid JSON object (expected 1-based short-ID map).',
			);
		}

		// First-pass integrity audit across all segments; collect any failed/missing items for 1 targeted repair call.
		$candidates = array();
		$toRepair   = array();
		foreach ( $idxMap as $shortId => $item ) {
			$sid    = (string) $shortId;
			$rawOut = self::lookupParsedValue( $parsed, $sid, $item['seg_hash'] );
			if ( '' === $rawOut ) {
				$toRepair[] = array(
					'id'              => $sid,
					'role'            => $item['ctx'],
					'source'          => $item['source'],
					'previous_output' => '',
					'fix_required'    => array( 'missing_from_response' ),
				);
				continue;
			}
			$check = Glossary::validateIntegrity( $item['source'], $rawOut, $item['ctx'] );
			if ( ! $check['valid'] ) {
				$toRepair[] = array(
					'id'              => $sid,
					'role'            => $item['ctx'],
					'source'          => $item['source'],
					'previous_output' => $rawOut,
					'fix_required'    => $check['reasons'],
				);
			}
			$candidates[ $sid ] = $rawOut;
		}

		// Targeted Repair Pass (only fires when >= 1 segment fails 5D integrity or is omitted).
		$repairedCount = 0;
		if ( ! empty( $toRepair ) ) {
			$repairPrompt = "Fix ONLY the failed segments below so EVERY violation in `fix_required` is resolved "
				. "(strictly obey character limits, preserve ALL protected brand names, SKUs, certifications, and exact `<b1>/<a1>` placeholder tag pairs, and genuinely translate untranslated prose). "
				. "Return ONLY a valid JSON object mapping each `id` to its fixed translation:\n"
				. wp_json_encode( $toRepair, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

			$repRes = self::dispatchHttpWithRetry( $sysPrompt, $repairPrompt, $overrides );
			if ( $repRes['ok'] ) {
				$repParsed = self::parseJsonObject( $repRes['content'] );
				if ( is_array( $repParsed ) && ! array_key_exists( 0, $repParsed ) && ! array_key_exists( '0', $repParsed ) && ! array_key_exists( '#0', $repParsed ) ) {
					foreach ( $toRepair as $badItem ) {
						$sid   = (string) $badItem['id'];
						$item  = $idxMap[ $sid ];
						$fixed = self::lookupParsedValue( $repParsed, $sid, $item['seg_hash'] );
						if ( '' !== $fixed ) {
							$wasMissing = ! isset( $candidates[ $sid ] ) || '' === trim( (string) $candidates[ $sid ] );
							$oldChk     = ! $wasMissing
								? Glossary::validateIntegrity( $item['source'], $candidates[ $sid ], $item['ctx'] )
								: array( 'valid' => false, 'reasons' => array( 'missing' ) );
							$newChk     = Glossary::validateIntegrity( $item['source'], $fixed, $item['ctx'] );
							$oldSev     = self::integritySeverity( $oldChk, $wasMissing );
							$newSev     = self::integritySeverity( $newChk, false );
							if ( $newSev < $oldSev || ( $newSev === $oldSev && count( $newChk['reasons'] ) < count( $oldChk['reasons'] ) ) ) {
								$candidates[ $sid ] = $fixed;
								if ( $newSev < 2 ) {
									++$repairedCount;
								}
							}
						}
					}
				}
			}
		}

		// Final gate: NEVER persist broken `<b1>/<a1>` inline tags that would corrupt DOM rendering.
		$validMap = array();
		$rejected = 0;
		foreach ( $idxMap as $shortId => $item ) {
			if ( empty( $candidates[ $shortId ] ) ) {
				++$rejected;
				continue;
			}
			$candidate = trim( (string) $candidates[ $shortId ] );
			$finalChk  = Glossary::validateIntegrity( $item['source'], $candidate, $item['ctx'] );

			if ( ! empty( $finalChk['missing_tags'] ) ) {
				++$rejected;
				continue;
			}
			if ( ! empty( $finalChk['untranslated'] ) ) {
				++$rejected;
				continue;
			}
			if ( ! empty( $finalChk['missing'] ) ) {
				foreach ( $finalChk['missing'] as $missSku ) {
					if ( false === stripos( $candidate, $missSku ) ) {
						$candidate .= ' (' . $missSku . ')';
					}
				}
			}
			$validMap[ $item['seg_hash'] ] = $candidate;
		}

		return array(
			'ok'           => ! empty( $validMap ),
			'translations' => $validMap,
			'error'        => empty( $validMap ) ? 'No valid translated segments passed integrity checks.' : '',
			'repaired'     => $repairedCount,
			'rejected'     => $rejected,
		);
	}

	/**
	 * Grade 5D integrity check severity for Repair Pass comparisons:
	 *  3 = missing from response
	 *  2 = fatal (broken `<b1>/<a1>` tags or untranslated echo)
	 *  1 = soft warning (over-length, missing protected term, or missing SKU/cert code)
	 *  0 = clean pass
	 *
	 * @param array<string,mixed> $chk       Output from `Glossary::validateIntegrity()`.
	 * @param bool                $isMissing Whether pass-1 omitted this segment.
	 */
	private static function integritySeverity( array $chk, bool $isMissing = false ): int {
		if ( $isMissing ) {
			return 3;
		}
		if ( ! empty( $chk['missing_tags'] ) || ! empty( $chk['untranslated'] ) ) {
			return 2;
		}
		if ( empty( $chk['valid'] ) ) {
			return 1;
		}
		return 0;
	}

	/**
	 * Read translated string by short index (`"1"`) with fallback to legacy full `seg_hash`.
	 *
	 * @param array<string,mixed> $parsed  Decoded JSON object.
	 * @param string              $shortId Short numeric string key.
	 * @param string              $segHash 40-char SHA-1 fallback.
	 */
	private static function lookupParsedValue( array $parsed, string $shortId, string $segHash ): string {
		foreach ( array( $shortId, '#' . $shortId, $segHash ) as $k ) {
			if ( isset( $parsed[ $k ] ) && is_string( $parsed[ $k ] ) && '' !== trim( $parsed[ $k ] ) ) {
				return trim( $parsed[ $k ] );
			}
		}
		return '';
	}

	/**
	 * Perform SSRF-safe outbound HTTP POST (falls back to `wp_remote_post` only in standalone unit-test shims).
	 *
	 * @param string              $url  Endpoint URL.
	 * @param array<string,mixed> $args Request args.
	 * @return array<string,mixed>|\WP_Error
	 */
	private static function httpPost( string $url, array $args ) {
		if ( function_exists( 'wp_safe_remote_post' ) ) {
			return wp_safe_remote_post( $url, $args );
		}
		return wp_remote_post( $url, $args );
	}

	/**
	 * Resilient HTTP dispatch with automatic transient-error retry and parameter downgrade fallback.
	 *
	 * @param array<string,mixed> $overrides   Optional overrides.
	 * @param bool                $jsonMode    Whether to request strict JSON object output.
	 * @param float|null          $temperature Optional temperature override (null = default 0.25).
	 * @return array{ok:bool,content:string,error:string,http_code?:int,no_retry?:bool}
	 */
	private static function dispatchHttpWithRetry( string $sysPrompt, string $userPrompt, array $overrides = array(), bool $jsonMode = true, ?float $temperature = null ): array {
		$res = self::dispatchHttp( $sysPrompt, $userPrompt, $overrides, true, $jsonMode, $temperature );
		if ( $res['ok'] || ! empty( $res['no_retry'] ) ) {
			return $res;
		}
		$code = (int) ( $res['http_code'] ?? 0 );
		$err  = strtolower( (string) ( $res['error'] ?? '' ) );

		// If a gateway rejects `response_format` / `json_object` directly, retry cleanly without effort tuning & JSON mode.
		if ( $jsonMode && ( false !== strpos( $err, 'response_format' ) || false !== strpos( $err, 'json_object' ) || false !== strpos( $err, 'responsemimetype' ) ) ) {
			return self::dispatchHttp( $sysPrompt, $userPrompt, $overrides, false, false, $temperature );
		}

		// If a gateway rejects optional `reasoning_effort` or `thinkingConfig` (HTTP 400), retry cleanly without them;
		// if the gateway STILL returns HTTP 400 with JSON mode enabled, drop `response_format` as a final fallback.
		if ( 400 === $code || false !== strpos( $err, 'reasoning_effort' ) || false !== strpos( $err, 'thinking' ) || false !== strpos( $err, 'unknown' ) ) {
			$retry1 = self::dispatchHttp( $sysPrompt, $userPrompt, $overrides, false, $jsonMode, $temperature );
			if ( ! $retry1['ok'] && $jsonMode && 400 === (int) ( $retry1['http_code'] ?? 0 ) && empty( $retry1['no_retry'] ) ) {
				return self::dispatchHttp( $sysPrompt, $userPrompt, $overrides, false, false, $temperature );
			}
			return $retry1;
		}

		// Retry once on transient 429 / 5xx / empty-response truncation while keeping effort/thinking tuning intact.
		if ( in_array( $code, array( 0, 429, 500, 502, 503, 504 ), true ) || false !== strpos( $err, 'empty' ) ) {
			if ( function_exists( 'usleep' ) && empty( $GLOBALS['_evot_skip_retry_sleep'] ) ) {
				usleep( 600000 );
			}
			return self::dispatchHttp( $sysPrompt, $userPrompt, $overrides, true, $jsonMode, $temperature );
		}

		return $res;
	}

	/**
	 * Dispatch HTTP call according to selected preset (`deepseek` / `openai` / `custom` / `gemini` / `anthropic`).
	 *
	 * @param array<string,mixed> $overrides        Optional unsaved overrides.
	 * @param bool                $useEffortTuning  Whether to include provider effort/thinking budget hints.
	 * @param bool                $jsonMode         Whether to request strict JSON object output.
	 * @param float|null          $temperature      Optional sampling temperature override.
	 * @return array{ok:bool,content:string,error:string,http_code?:int,no_retry?:bool}
	 */
	private static function dispatchHttp( string $sysPrompt, string $userPrompt, array $overrides = array(), bool $useEffortTuning = true, bool $jsonMode = true, ?float $temperature = null ): array {
		$preset  = (string) ( $overrides['llm_preset'] ?? Options::get( 'llm_preset', 'deepseek' ) );
		$rawBase = (string) ( $overrides['llm_base_url'] ?? Options::get( 'llm_base_url', 'https://api.deepseek.com/v1' ) );
		$model   = trim( (string) ( $overrides['llm_model'] ?? Options::get( 'llm_model', 'deepseek-flash' ) ) );
		$apiKey  = self::resolveApiKey( $overrides );
		$effort  = (string) ( $overrides['llm_effort'] ?? Options::get( 'llm_effort', 'low' ) );
		$temp    = null === $temperature ? 0.25 : max( 0.0, min( 1.5, $temperature ) );
		if ( ! in_array( $effort, array( 'low', 'high' ), true ) ) {
			$effort = 'low';
		}

		if ( isset( $overrides['llm_base_url'] ) && '' !== trim( (string) $overrides['llm_base_url'] ) && ! Options::isSafeHttpsUrl( (string) $overrides['llm_base_url'] ) ) {
			return array(
				'ok'        => false,
				'content'   => '',
				'error'     => 'Invalid LLM Base URL: must use https:// and a public non-private host.',
				'http_code' => 400,
				'no_retry'  => true,
			);
		}
		if ( '' === $apiKey ) {
			return array(
				'ok'        => false,
				'content'   => '',
				'error'     => self::hasUnsavedOriginChange( $overrides )
					? 'Refusing to send stored API key to a different provider or host; supply explicit llm_api_key.'
					: 'LLM API Key is empty.',
				'http_code' => 400,
				'no_retry'  => true,
			);
		}

		if ( 'gemini' === $preset ) {
			$gModel   = '' !== $model ? $model : 'gemini-3.6-flash';
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $gModel ) . ':generateContent';
			$genCfg   = array(
				'temperature'     => $temp,
				'maxOutputTokens' => 16384,
			);
			if ( $jsonMode ) {
				$genCfg['responseMimeType'] = 'application/json';
			}
			// Verified on Gemini 3.6 Flash: thinkingBudget=0 cuts latency 10x and eliminates excess reasoning tokens.
			if ( $useEffortTuning && 'low' === $effort && false !== stripos( $gModel, 'flash' ) && false === stripos( $gModel, 'lite' ) ) {
				$genCfg['thinkingConfig'] = array( 'thinkingBudget' => 0 );
			}
			$body = array(
				'systemInstruction' => array(
					'parts' => array( array( 'text' => $sysPrompt ) ),
				),
				'contents'          => array(
					array(
						'role'  => 'user',
						'parts' => array( array( 'text' => $userPrompt ) ),
					),
				),
				'generationConfig'  => $genCfg,
			);
			$resp = self::httpPost(
				$endpoint,
				array(
					'timeout' => 90,
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $apiKey,
					),
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message(), 'http_code' => 0 );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = $data['error']['message'] ?? ( 'Gemini HTTP ' . $code );
				return array( 'ok' => false, 'content' => '', 'error' => (string) $msg, 'http_code' => $code );
			}
			$txt   = '';
			$parts = $data['candidates'][0]['content']['parts'] ?? array();
			if ( is_array( $parts ) ) {
				foreach ( $parts as $part ) {
					if ( ! is_array( $part ) || ! empty( $part['thought'] ) ) {
						continue;
					}
					if ( isset( $part['text'] ) && is_string( $part['text'] ) ) {
						$txt .= $part['text'];
					}
				}
			}
			$txt = trim( $txt );
			return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty Gemini response' : '', 'http_code' => $code );
		}

		if ( 'anthropic' === $preset ) {
			$cModel   = '' !== $model ? $model : 'claude-sonnet-4-5';
			$endpoint = 'https://api.anthropic.com/v1/messages';
			$body     = array(
				'model'       => $cModel,
				'max_tokens'  => 8192,
				'temperature' => $temp,
				'system'      => $sysPrompt,
				'messages'    => array(
					array( 'role' => 'user', 'content' => $userPrompt ),
				),
			);
			$resp = self::httpPost(
				$endpoint,
				array(
					'timeout' => 90,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $apiKey,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message(), 'http_code' => 0 );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = $data['error']['message'] ?? ( 'Anthropic HTTP ' . $code );
				return array( 'ok' => false, 'content' => '', 'error' => (string) $msg, 'http_code' => $code );
			}
			$txt    = '';
			$blocks = $data['content'] ?? array();
			if ( is_array( $blocks ) ) {
				foreach ( $blocks as $blk ) {
					if ( is_array( $blk ) && 'text' === ( $blk['type'] ?? '' ) && isset( $blk['text'] ) && is_string( $blk['text'] ) ) {
						$txt .= $blk['text'];
					}
				}
			}
			$txt = trim( $txt );
			return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty Claude response' : '', 'http_code' => $code );
		}

		// Default: OpenAI-compatible `/chat/completions` (DeepSeek, OpenAI, Custom).
		$baseUrl = Options::normalizeLlmBaseUrl( $preset, $rawBase );
		if ( ! Options::isSafeHttpsUrl( $baseUrl ) ) {
			return array(
				'ok'        => false,
				'content'   => '',
				'error'     => 'Invalid LLM Base URL: must use https:// and a public non-private host.',
				'http_code' => 400,
				'no_retry'  => true,
			);
		}
		$endpoint = ( false !== strpos( $baseUrl, '/chat/completions' ) )
			? $baseUrl
			: $baseUrl . '/chat/completions';

		$effModel          = '' !== $model ? $model : ( 'openai' === $preset ? 'gpt-5-mini' : 'deepseek-flash' );
		$isReasoningOpenAi = (bool) preg_match( '/(?:^|\/)(?:gpt-5|o1|o3|o4)/i', $effModel );
		$isDeepSeekChat    = ( false !== stripos( $effModel, 'deepseek-chat' ) && false === stripos( $effModel, 'flash' ) && false === stripos( $effModel, 'reasoner' ) );

		$body = array(
			'model'    => $effModel,
			'messages' => array(
				array( 'role' => 'system', 'content' => $sysPrompt ),
				array( 'role' => 'user', 'content' => $userPrompt ),
			),
		);
		if ( $isReasoningOpenAi ) {
			$body['max_completion_tokens'] = 16384;
			if ( $useEffortTuning ) {
				$body['reasoning_effort'] = $effort;
			}
		} else {
			$body['temperature'] = $temp;
			$body['max_tokens']  = $isDeepSeekChat ? 8192 : 16384;
			if ( $useEffortTuning && ( 'deepseek' === $preset || false !== stripos( $effModel, 'deepseek' ) ) ) {
				$body['reasoning_effort'] = $effort;
			}
		}
		if ( $jsonMode ) {
			$body['response_format'] = array( 'type' => 'json_object' );
		}

		$resp = self::httpPost(
			$endpoint,
			array(
				'timeout' => 90,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $apiKey,
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message(), 'http_code' => 0 );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = $data['error']['message'] ?? ( 'LLM HTTP ' . $code );
			return array( 'ok' => false, 'content' => '', 'error' => (string) $msg, 'http_code' => $code );
		}
		$txt = trim( (string) ( $data['choices'][0]['message']['content'] ?? '' ) );
		return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty LLM response' : '', 'http_code' => $code );
	}

	/**
	 * Resilient JSON object extractor (strips optional ```json fences even with surrounding commentary;
	 * strictly rejects top-level JSON arrays).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function parseJsonObject( string $raw ): ?array {
		$rawTrim    = trim( $raw );
		$candidates = array();
		if ( preg_match_all( '/```(?:json)?\s*([\s\S]*?)\s*```/i', $rawTrim, $matches ) && ! empty( $matches[1] ) ) {
			foreach ( $matches[1] as $block ) {
				$b = trim( (string) $block );
				if ( '' !== $b ) {
					$candidates[] = $b;
				}
			}
		}
		$candidates[] = $rawTrim;

		foreach ( $candidates as $cand ) {
			$objCheck = json_decode( $cand, false );
			if ( is_object( $objCheck ) ) {
				$decoded = json_decode( $cand, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
			// Strictly reject top-level JSON arrays (including arrays of objects like `[{"1":"a"}]`); never carve `{...}` from them.
			if ( is_array( $objCheck ) ) {
				return null;
			}
		}

		// Fallback for prose commentary wrapping an unfenced JSON object.
		$first = strpos( $rawTrim, '{' );
		$last  = strrpos( $rawTrim, '}' );
		if ( false !== $first && false !== $last && $last > $first ) {
			$sub      = substr( $rawTrim, $first, $last - $first + 1 );
			$objCheck = json_decode( $sub, false );
			if ( is_object( $objCheck ) ) {
				$decoded = json_decode( $sub, true );
				if ( is_array( $decoded ) ) {
					return $decoded;
				}
			}
		}
		return null;
	}
}
