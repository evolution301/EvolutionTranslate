<?php
/**
 * Multi-provider LLM client for autonomous whole-page semantic translation.
 *
 * Supports:
 *  - OpenAI-compatible `/chat/completions` (DeepSeek V3, OpenAI GPT-4o, Qwen, Moonshot, OpenRouter, vLLM)
 *  - Google Gemini native (`generativelanguage.googleapis.com`)
 *  - Anthropic Claude native (`api.anthropic.com/v1/messages`)
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class LlmClient {

	/**
	 * Whether an autonomous LLM API key is configured.
	 */
	public static function isConfigured(): bool {
		return '' !== trim( (string) Options::get( 'llm_api_key', '' ) );
	}

	/**
	 * Quick connectivity & JSON-output health test for the Admin panel.
	 *
	 * @return array{ok:bool,message:string,latency_ms:float}
	 */
	public static function testConnection(): array {
		$t0 = microtime( true );
		if ( ! self::isConfigured() ) {
			return array(
				'ok'         => false,
				'message'    => '未填写 LLM API Key（你仍可随时使用「反重力 AI 接管」零 API 费模式）。',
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
			'Connection verification test'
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
	 * Translate an entire page's dirty segments in coherent page-aware batches.
	 *
	 * @param string                                                  $lang        Target language code.
	 * @param array<int,array{seg_hash:string,ctx:string,source:string}> $dirtyItems Untranslated segments.
	 * @param string                                                  $pageSummary Page title / URL context.
	 * @return array{ok:bool,translations:array<string,string>,error:string}
	 */
	public static function translateBundle( string $lang, array $dirtyItems, string $pageSummary = '' ): array {
		if ( empty( $dirtyItems ) ) {
			return array( 'ok' => true, 'translations' => array(), 'error' => '' );
		}
		if ( ! self::isConfigured() ) {
			return array( 'ok' => false, 'translations' => array(), 'error' => 'LLM API Key is empty.' );
		}

		// Chunk into batches of <= 35 segments so output never hits max_tokens truncation while keeping full page context.
		$chunks = array_chunk( array_values( $dirtyItems ), 35 );
		$merged = array();

		foreach ( $chunks as $chunk ) {
			$res = self::translateChunk( $lang, $chunk, $pageSummary );
			if ( ! $res['ok'] ) {
				return array(
					'ok'           => false,
					'translations' => $merged,
					'error'        => $res['error'],
				);
			}
			foreach ( $res['translations'] as $h => $tr ) {
				$merged[ $h ] = $tr;
			}
		}

		return array(
			'ok'           => true,
			'translations' => $merged,
			'error'        => '',
		);
	}

	/**
	 * Translate one bounded chunk with full page summary & glossary rules.
	 *
	 * @param string                                                  $lang        Target language.
	 * @param array<int,array{seg_hash:string,ctx:string,source:string}> $chunk       Segments chunk.
	 * @param string                                                  $pageSummary Page summary.
	 * @return array{ok:bool,translations:array<string,string>,error:string}
	 */
	private static function translateChunk( string $lang, array $chunk, string $pageSummary ): array {
		$rules   = Glossary::buildPromptRules( $lang );
		$payload = array();
		foreach ( $chunk as $item ) {
			$payload[] = array(
				'id'   => $item['seg_hash'],
				'role' => $item['ctx'],
				'text' => $item['source'],
			);
		}

		$sysPrompt = "You are an elite native localization editor and SEO/GEO strategist.\n"
			. $rules . "\n\n"
			. 'Return ONLY a valid JSON object mapping each input `"id"` to its translated string: `{"<id>": "<translated text>", ...}`. Do not wrap in markdown fences or add commentary.';

		$userPrompt = ( '' !== $pageSummary ? "Page Context: {$pageSummary}\n\n" : '' )
			. "Segments to localize (JSON):\n"
			. wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );

		$rawRes = self::dispatchHttp( $sysPrompt, $userPrompt );
		if ( ! $rawRes['ok'] ) {
			return array( 'ok' => false, 'translations' => array(), 'error' => $rawRes['error'] );
		}

		$parsed = self::parseJsonObject( $rawRes['content'] );
		if ( ! is_array( $parsed ) || empty( $parsed ) ) {
			return array(
				'ok'           => false,
				'translations' => array(),
				'error'        => 'LLM returned invalid JSON payload.',
			);
		}

		$validMap = array();
		foreach ( $chunk as $item ) {
			$h = $item['seg_hash'];
			if ( isset( $parsed[ $h ] ) && is_string( $parsed[ $h ] ) && '' !== trim( $parsed[ $h ] ) ) {
				$candidate = trim( $parsed[ $h ] );
				$check     = Glossary::validateIntegrity( $item['source'], $candidate );
				// If an uppercase SKU was accidentally dropped, append or keep safe; if valid, accept directly.
				if ( ! $check['valid'] ) {
					foreach ( $check['missing'] as $missSku ) {
						if ( false === stripos( $candidate, $missSku ) ) {
							$candidate .= ' (' . $missSku . ')';
						}
					}
				}
				$validMap[ $h ] = $candidate;
			}
		}

		return array(
			'ok'           => ! empty( $validMap ),
			'translations' => $validMap,
			'error'        => empty( $validMap ) ? 'No matching segment IDs in LLM response.' : '',
		);
	}

	/**
	 * Dispatch HTTP call according to selected preset (`deepseek` / `openai` / `custom` / `gemini` / `anthropic`).
	 *
	 * @return array{ok:bool,content:string,error:string}
	 */
	private static function dispatchHttp( string $sysPrompt, string $userPrompt ): array {
		$preset  = (string) Options::get( 'llm_preset', 'deepseek' );
		$baseUrl = rtrim( (string) Options::get( 'llm_base_url', 'https://api.deepseek.com/v1' ), '/' );
		$model   = trim( (string) Options::get( 'llm_model', 'deepseek-chat' ) );
		$apiKey  = trim( (string) Options::get( 'llm_api_key', '' ) );

		if ( 'gemini' === $preset ) {
			$gModel   = '' !== $model ? $model : 'gemini-2.5-flash';
			$endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $gModel ) . ':generateContent?key=' . rawurlencode( $apiKey );
			$body     = array(
				'systemInstruction' => array(
					'parts' => array( array( 'text' => $sysPrompt ) ),
				),
				'contents'          => array(
					array(
						'role'  => 'user',
						'parts' => array( array( 'text' => $userPrompt ) ),
					),
				),
				'generationConfig'  => array(
					'temperature'      => 0.2,
					'responseMimeType' => 'application/json',
				),
			);
			$resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 60,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = $data['error']['message'] ?? ( 'Gemini HTTP ' . $code );
				return array( 'ok' => false, 'content' => '', 'error' => (string) $msg );
			}
			$txt = (string) ( $data['candidates'][0]['content']['parts'][0]['text'] ?? '' );
			return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty Gemini response' : '' );
		}

		if ( 'anthropic' === $preset ) {
			$cModel   = '' !== $model ? $model : 'claude-3-5-sonnet-latest';
			$endpoint = 'https://api.anthropic.com/v1/messages';
			$body     = array(
				'model'       => $cModel,
				'max_tokens'  => 4096,
				'temperature' => 0.2,
				'system'      => $sysPrompt,
				'messages'    => array(
					array( 'role' => 'user', 'content' => $userPrompt ),
				),
			);
			$resp = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 60,
					'headers' => array(
						'Content-Type'      => 'application/json',
						'x-api-key'         => $apiKey,
						'anthropic-version' => '2023-06-01',
					),
					'body'    => wp_json_encode( $body ),
				)
			);
			if ( is_wp_error( $resp ) ) {
				return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message() );
			}
			$code = (int) wp_remote_retrieve_response_code( $resp );
			$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
			if ( $code < 200 || $code >= 300 ) {
				$msg = $data['error']['message'] ?? ( 'Anthropic HTTP ' . $code );
				return array( 'ok' => false, 'content' => '', 'error' => (string) $msg );
			}
			$txt = (string) ( $data['content'][0]['text'] ?? '' );
			return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty Claude response' : '' );
		}

		// Default: OpenAI-compatible `/chat/completions` (DeepSeek, OpenAI, Custom).
		if ( 'openai' === $preset && false !== strpos( $baseUrl, 'deepseek' ) ) {
			$baseUrl = 'https://api.openai.com/v1';
		}
		$endpoint = ( false !== strpos( $baseUrl, '/chat/completions' ) )
			? $baseUrl
			: $baseUrl . '/chat/completions';

		$body = array(
			'model'           => '' !== $model ? $model : 'deepseek-chat',
			'temperature'     => 0.2,
			'response_format' => array( 'type' => 'json_object' ),
			'messages'        => array(
				array( 'role' => 'system', 'content' => $sysPrompt ),
				array( 'role' => 'user', 'content' => $userPrompt ),
			),
		);

		$resp = wp_remote_post(
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $apiKey,
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array( 'ok' => false, 'content' => '', 'error' => $resp->get_error_message() );
		}
		$code = (int) wp_remote_retrieve_response_code( $resp );
		$data = json_decode( (string) wp_remote_retrieve_body( $resp ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = $data['error']['message'] ?? ( 'LLM HTTP ' . $code );
			return array( 'ok' => false, 'content' => '', 'error' => (string) $msg );
		}
		$txt = (string) ( $data['choices'][0]['message']['content'] ?? '' );
		return array( 'ok' => '' !== $txt, 'content' => $txt, 'error' => '' === $txt ? 'Empty LLM response' : '' );
	}

	/**
	 * Resilient JSON object extractor (strips optional ```json fences if a model adds them).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function parseJsonObject( string $raw ): ?array {
		$t = trim( $raw );
		if ( preg_match( '/^```(?:json)?\s*([\s\S]*?)\s*```$/i', $t, $m ) ) {
			$t = trim( $m[1] );
		}
		$decoded = json_decode( $t, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		$first = strpos( $t, '{' );
		$last  = strrpos( $t, '}' );
		if ( false !== $first && false !== $last && $last > $first ) {
			$sub     = substr( $t, $first, $last - $first + 1 );
			$decoded = json_decode( $sub, true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return null;
	}
}
