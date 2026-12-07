<?php
/**
 * Full-funnel form localization, AJAX modal context injection, and Contact Form 7 inquiry language attribution (Q9).
 *
 * Capabilities:
 *  1) Emits ultra-lightweight `window.EVOT_LANG` in `<head>` on translated requests so lazy-loaded modals
 *     can fetch `/<lang>/contact/` automatically.
 *  2) Localizes Contact Form 7 AJAX feedback messages (`mail_sent_ok`, `validation_error`, etc.) using
 *     the site's compiled dictionary or built-in idiomatic native fallbacks (`fr/es/ru/ar/pt/de/it/ja/ko`).
 *  3) Tags every submitted inquiry with `evot_visitor_lang` + `evot_source_url` in `wpcf7_posted_data` (CFDB7/Flamingo)
 *     and appends a clean `[Visitor Language]` attribution line to sales notification emails.
 *
 * @package EvolutionTranslate
 */

namespace EvolutionTranslate;

defined( 'ABSPATH' ) || exit;

final class FormBridge {

	/**
	 * Built-in native CF7 status fallbacks when a site hasn't custom-translated CF7 system notices yet.
	 *
	 * @var array<string,array<string,string>>
	 */
	private static $cf7Fallbacks = array(
		'mail_sent_ok'     => array(
			'fr' => 'Merci pour votre message. Notre équipe vous répondra sous 24 heures.',
			'es' => 'Gracias por su consulta. Nuestro equipo comercial le responderá en un plazo de 24 horas.',
			'ru' => 'Спасибо за ваш запрос. Наш отдел продаж свяжется с вами в течение 24 часов.',
			'ar' => 'شكراً لتواصلكم معنا. سيرد فريقنا التجاري على استفساركم خلال 24 ساعة.',
			'pt' => 'Obrigado pelo seu contacto. A nossa equipa comercial responderá dentro de 24 horas.',
			'de' => 'Vielen Dank für Ihre Anfrage. Unser Team meldet sich innerhalb von 24 Stunden bei Ihnen.',
			'it' => 'Grazie per la tua richiesta. Il nostro team ti risponderà entro 24 ore.',
		),
		'validation_error' => array(
			'fr' => 'Un ou plusieurs champs contiennent une erreur. Veuillez vérifier et réessayer.',
			'es' => 'Uno o más campos tienen un error. Por favor, revíselos e inténtelo de nuevo.',
			'ru' => 'Одно или несколько полей заполнены с ошибкой. Пожалуйста, проверьте и отправьте снова.',
			'ar' => 'يوجد خطأ في حقل واحد أو أكثر. يرجى المراجعة والمحاولة مرة أخرى.',
			'pt' => 'Um ou mais campos contêm erros. Por favor, verifique e tente novamente.',
			'de' => 'Ein oder mehrere Felder weisen einen Fehler auf. Bitte überprüfen Sie Ihre Eingaben.',
			'it' => 'Uno o più campi contengono un errore. Controlla e riprova.',
		),
	);

	/**
	 * Boot frontend context script & Contact Form 7 attribution hooks.
	 */
	public static function boot(): void {
		if ( ! Options::get( 'enabled', 1 ) || ! Options::get( 'cf7_attribution', 1 ) ) {
			return;
		}

		add_action( 'wp_head', array( __CLASS__, 'emitFrontendLangContext' ), 3 );
		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'injectHiddenLangFields' ) );
		add_filter( 'wpcf7_display_message', array( __CLASS__, 'localizeCf7Message' ), 20, 2 );
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'tagPostedData' ), 20 );
		add_filter( 'wpcf7_mail_components', array( __CLASS__, 'appendMailAttribution' ), 20, 3 );
	}

	/**
	 * Output `window.EVOT_LANG` on frontend so lazy-loaded contact modals fetch `/<lang>/contact/` cleanly.
	 */
	public static function emitFrontendLangContext(): void {
		if ( is_admin() ) {
			return;
		}
		$lang    = Router::currentLang();
		$isTrans = Router::isTranslatedRequest();
		$prefix  = $isTrans ? '/' . $lang : '';
		$payload = array(
			'code'       => $lang,
			'isSource'   => ! $isTrans,
			'prefix'     => $prefix,
			'rtl'        => Languages::isRtl( $lang ),
			'contactUrl' => Router::urlForLang( home_url( '/contact/' ), $lang ),
		);
		echo '<script id="evot-lang-ctx" data-ec-keep="1">window.EVOT_LANG=' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES ) . ';</script>' . "\n";
	}

	/**
	 * Inject hidden `_evot_lang` & `_evot_url` fields into CF7 forms so AJAX REST submissions preserve visitor language.
	 *
	 * @param array<string,string> $fields Hidden fields map.
	 * @return array<string,string>
	 */
	public static function injectHiddenLangFields( array $fields ): array {
		$fields['_evot_lang'] = Router::currentLang();
		$fields['_evot_url']  = home_url( Router::originalUri() );
		return $fields;
	}

	/**
	 * Detect active language during a CF7 submission (checks `_evot_lang` POST field, Referer prefix, and Router state).
	 */
	public static function detectSubmissionLang(): string {
		if ( ! empty( $_POST['_evot_lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$c = sanitize_key( wp_unslash( (string) $_POST['_evot_lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( null !== Languages::get( $c ) ) {
				return $c;
			}
		}
		if ( Router::isTranslatedRequest() ) {
			return Router::currentLang();
		}
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? (string) $_SERVER['HTTP_REFERER'] : '';
		if ( '' !== $ref ) {
			$path = (string) parse_url( $ref, PHP_URL_PATH );
			if ( preg_match( '#^/([a-z]{2})(/|$)#i', $path, $m ) ) {
				$cand = strtolower( $m[1] );
				if ( in_array( $cand, Options::targetLangs(), true ) ) {
					return $cand;
				}
			}
		}
		return Router::sourceLang();
	}

	/**
	 * Localize CF7 validation / submission response messages on foreign-language pages.
	 *
	 * @param string $message Raw CF7 message.
	 * @param string $status  CF7 status key (`mail_sent_ok`, `validation_error`, etc.).
	 */
	public static function localizeCf7Message( string $message, string $status = '' ): string {
		$lang = self::detectSubmissionLang();
		if ( $lang === Router::sourceLang() || '' === trim( $message ) ) {
			return $message;
		}
		$map  = BundleStore::loadRenderMap( $lang, 0 );
		$hash = BundleStore::hash( $message );
		if ( isset( $map[ $hash ] ) && '' !== $map[ $hash ] ) {
			return $map[ $hash ];
		}
		if ( isset( self::$cf7Fallbacks[ $status ][ $lang ] ) ) {
			return self::$cf7Fallbacks[ $status ][ $lang ];
		}
		return $message;
	}

	/**
	 * Record `evot_visitor_lang` into CF7 `$posted_data` (automatically persisted in CFDB7 / Flamingo / CRM hooks).
	 *
	 * @param array<string,mixed> $posted_data CF7 posted data.
	 * @return array<string,mixed>
	 */
	public static function tagPostedData( array $posted_data ): array {
		$lang = self::detectSubmissionLang();
		$info = Languages::get( $lang );
		$lbl  = $info ? "{$info['native']} [{$info['upper']}]" : strtoupper( $lang );
		$url  = ! empty( $_POST['_evot_url'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? esc_url_raw( wp_unslash( (string) $_POST['_evot_url'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: ( isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( (string) $_SERVER['HTTP_REFERER'] ) : '' );

		$posted_data['evot_visitor_lang'] = $lbl . ( '' !== $url ? ' — ' . $url : '' );
		return $posted_data;
	}

	/**
	 * Append clean visitor language attribution line to CF7 sales notification emails (`mail`, `mail_2`).
	 *
	 * @param array<string,mixed> $components CF7 mail components (`subject`, `sender`, `body`, `recipient`, `additional_headers`).
	 * @param mixed               $form       WPCF7_ContactForm instance.
	 * @param mixed               $mailer     WPCF7_Mail instance.
	 * @return array<string,mixed>
	 */
	public static function appendMailAttribution( array $components, $form = null, $mailer = null ): array {
		if ( empty( $components['body'] ) || ! is_string( $components['body'] ) ) {
			return $components;
		}
		// Do not append internal sales attribution to autoresponder `mail_2` ONLY if `mail_2` goes to `[your-email]`;
		// if `mail_2` goes to internal management (like `jason@...`), include it!
		if ( is_object( $mailer ) && method_exists( $mailer, 'name' ) && 'mail_2' === $mailer->name() ) {
			$rcpt = isset( $components['recipient'] ) ? (string) $components['recipient'] : '';
			if ( false !== strpos( $rcpt, '[' ) ) {
				return $components;
			}
		}
		if ( false !== strpos( $components['body'], 'Visitor Language:' ) ) {
			return $components;
		}

		$lang = self::detectSubmissionLang();
		$info = Languages::get( $lang );
		$lbl  = $info ? "{$info['native']} ({$info['name_en']}) [{$info['upper']}]" : strtoupper( $lang );
		$url  = ! empty( $_POST['_evot_url'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			? esc_url_raw( wp_unslash( (string) $_POST['_evot_url'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			: ( isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( (string) $_SERVER['HTTP_REFERER'] ) : '' );

		$isHtml = false !== stripos( (string) ( $components['additional_headers'] ?? '' ), 'text/html' )
			|| false !== stripos( $components['body'], '<br' )
			|| false !== stripos( $components['body'], '</p>' );

		if ( $isHtml ) {
			$components['body'] .= '<hr style="border:0;border-top:1px solid #e4e4e7;margin:16px 0;" />'
				. '<p style="font-size:12px;color:#52525b;margin:0;"><strong>Visitor Language:</strong> ' . esc_html( $lbl )
				. ( '' !== $url ? '<br /><strong>Source URL:</strong> ' . esc_html( $url ) : '' )
				. '</p>';
		} else {
			$components['body'] .= "\n\n---\nVisitor Language: " . $lbl
				. ( '' !== $url ? "\nSource URL: " . $url : '' );
		}

		return $components;
	}
}
