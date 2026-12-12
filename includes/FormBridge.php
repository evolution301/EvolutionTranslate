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
		'mail_sent_ok'             => array(
			'fr' => 'Merci pour votre message. Notre équipe vous répondra sous 24 heures.',
			'es' => 'Gracias por su consulta. Nuestro equipo comercial le responderá en un plazo de 24 horas.',
			'ru' => 'Спасибо за ваш запрос. Наш отдел продаж свяжется с вами в течение 24 часов.',
			'ar' => 'شكراً لتواصلكم معنا. سيرد فريقنا التجاري على استفساركم خلال 24 ساعة.',
			'pt' => 'Obrigado pelo seu contacto. A nossa equipa comercial responderá dentro de 24 horas.',
			'de' => 'Vielen Dank für Ihre Anfrage. Unser Team meldet sich innerhalb von 24 Stunden bei Ihnen.',
			'it' => 'Grazie per la tua richiesta. Il nostro team ti risponderà entro 24 ore.',
		),
		'mail_sent_ng'             => array(
			'fr' => 'Une erreur s’est produite lors de l’envoi de votre message. Veuillez réessayer plus tard.',
			'es' => 'Hubo un error al intentar enviar su mensaje. Por favor, inténtelo de nuevo más tarde.',
			'ru' => 'При отправке сообщения произошла ошибка. Пожалуйста, попробуйте позже.',
			'ar' => 'حدث خطأ أثناء محاولة إرسال رسالتك. يرجى المحاولة مرة أخرى لاحقاً.',
			'pt' => 'Ocorreu um erro ao tentar enviar a sua mensagem. Por favor, tente novamente mais tarde.',
			'de' => 'Beim Senden Ihrer Nachricht ist ein Fehler aufgetreten. Bitte versuchen Sie es später erneut.',
			'it' => 'Si è verificato un errore durante l’invio del messaggio. Riprova più tardi.',
		),
		'validation_error'         => array(
			'fr' => 'Un ou plusieurs champs contiennent une erreur. Veuillez vérifier et réessayer.',
			'es' => 'Uno o más campos tienen un error. Por favor, revíselos e inténtelo de nuevo.',
			'ru' => 'Одно или несколько полей заполнены с ошибкой. Пожалуйста, проверьте и отправьте снова.',
			'ar' => 'يوجد خطأ في حقل واحد أو أكثر. يرجى المراجعة والمحاولة مرة أخرى.',
			'pt' => 'Um ou mais campos contêm erros. Por favor, verifique e tente novamente.',
			'de' => 'Ein oder mehrere Felder weisen einen Fehler auf. Bitte überprüfen Sie Ihre Eingaben.',
			'it' => 'Uno o più campi contengono un errore. Controlla e riprova.',
		),
		'spam'                     => array(
			'fr' => 'Une erreur s’est produite lors de l’envoi de votre message. Veuillez réessayer plus tard.',
			'es' => 'Hubo un error al intentar enviar su mensaje. Por favor, inténtelo de nuevo más tarde.',
			'ru' => 'Не удалось отправить сообщение из-за проверки защиты от спама. Пожалуйста, попробуйте позже.',
			'ar' => 'تعذر إرسال رسالتك بسبب التحقق من الحماية. يرجى المحاولة مرة أخرى لاحقاً.',
			'pt' => 'Ocorreu um erro ao enviar a sua mensagem. Por favor, tente novamente mais tarde.',
			'de' => 'Ihre Nachricht konnte nicht gesendet werden. Bitte versuchen Sie es später erneut.',
			'it' => 'Si è verificato un errore durante l’invio del messaggio. Riprova più tardi.',
		),
		'accept_terms'             => array(
			'fr' => 'Vous devez accepter les conditions générales avant d’envoyer votre message.',
			'es' => 'Debe aceptar los términos y condiciones antes de enviar su mensaje.',
			'ru' => 'Вы должны принять условия перед отправкой сообщения.',
			'ar' => 'يجب الموافقة على الشروط والأحكام قبل إرسال رسالتك.',
			'pt' => 'Tem de aceitar os termos e condições antes de enviar a sua mensagem.',
			'de' => 'Sie müssen die Bedingungen akzeptieren, bevor Sie Ihre Nachricht senden.',
			'it' => 'Devi accettare i termini e le condizioni prima di inviare il messaggio.',
		),
		'invalid_required'         => array(
			'fr' => 'Veuillez remplir ce champ obligatoire.',
			'es' => 'Por favor, rellene este campo obligatorio.',
			'ru' => 'Пожалуйста, заполните это обязательное поле.',
			'ar' => 'يرجى ملء هذا الحقل المطلوب.',
			'pt' => 'Por favor, preencha este campo obrigatório.',
			'de' => 'Bitte füllen Sie dieses Pflichtfeld aus.',
			'it' => 'Compila questo campo obbligatorio.',
		),
		'invalid_too_long'         => array(
			'fr' => 'Ce champ contient une valeur trop longue.',
			'es' => 'Este campo tiene una entrada demasiado larga.',
			'ru' => 'Введённое значение слишком длинное.',
			'ar' => 'النص المدخل في هذا الحقل طويل جداً.',
			'pt' => 'Este campo tem um valor demasiado longo.',
			'de' => 'Die Eingabe in diesem Feld ist zu lang.',
			'it' => 'Il testo inserito in questo campo è troppo lungo.',
		),
		'invalid_too_short'        => array(
			'fr' => 'Ce champ contient une valeur trop courte.',
			'es' => 'Este campo tiene una entrada demasiado corta.',
			'ru' => 'Введённое значение слишком короткое.',
			'ar' => 'النص المدخل في هذا الحقل قصير جداً.',
			'pt' => 'Este campo tem um valor demasiado curto.',
			'de' => 'Die Eingabe in diesem Feld ist zu kurz.',
			'it' => 'Il testo inserito in questo campo è troppo corto.',
		),
		'invalid_email'            => array(
			'fr' => 'Veuillez saisir une adresse e-mail valide.',
			'es' => 'Por favor, introduzca una dirección de correo electrónico válida.',
			'ru' => 'Пожалуйста, введите корректный адрес электронной почты.',
			'ar' => 'يرجى إدخال عنوان بريد إلكتروني صحيح.',
			'pt' => 'Por favor, introduza um endereço de e-mail válido.',
			'de' => 'Bitte geben Sie eine gültige E-Mail-Adresse ein.',
			'it' => 'Inserisci un indirizzo email valido.',
		),
		'invalid_url'              => array(
			'fr' => 'Veuillez saisir une URL valide.',
			'es' => 'Por favor, introduzca una URL válida.',
			'ru' => 'Пожалуйста, введите корректный URL.',
			'ar' => 'يرجى إدخال رابط إلكتروني صحيح.',
			'pt' => 'Por favor, introduza um URL válido.',
			'de' => 'Bitte geben Sie eine gültige URL ein.',
			'it' => 'Inserisci un URL valido.',
		),
		'invalid_tel'              => array(
			'fr' => 'Veuillez saisir un numéro de téléphone valide.',
			'es' => 'Por favor, introduzca un número de teléfono válido.',
			'ru' => 'Пожалуйста, введите корректный номер телефона.',
			'ar' => 'يرجى إدخال رقم هاتف صحيح.',
			'pt' => 'Por favor, introduza um número de telefone válido.',
			'de' => 'Bitte geben Sie eine gültige Telefonnummer ein.',
			'it' => 'Inserisci un numero di telefono valido.',
		),
		'invalid_number'           => array(
			'fr' => 'Veuillez saisir un nombre valide.',
			'es' => 'Por favor, introduzca un número válido.',
			'ru' => 'Пожалуйста, введите корректное число.',
			'ar' => 'يرجى إدخال رقم صحيح.',
			'pt' => 'Por favor, introduza um número válido.',
			'de' => 'Bitte geben Sie eine gültige Zahl ein.',
			'it' => 'Inserisci un numero valido.',
		),
		'number_too_small'         => array(
			'fr' => 'Ce nombre est inférieur au minimum autorisé.',
			'es' => 'Este campo tiene un número demasiado pequeño.',
			'ru' => 'Введённое число меньше допустимого минимума.',
			'ar' => 'الرقم المدخل أصغر من الحد الأدنى المسموح به.',
			'pt' => 'Este número é inferior ao mínimo permitido.',
			'de' => 'Diese Zahl liegt unter dem zulässigen Minimum.',
			'it' => 'Il numero inserito è inferiore al minimo consentito.',
		),
		'number_too_large'         => array(
			'fr' => 'Ce nombre dépasse le maximum autorisé.',
			'es' => 'Este campo tiene un número demasiado grande.',
			'ru' => 'Введённое число превышает допустимый максимум.',
			'ar' => 'الرقم المدخل أكبر من الحد الأقصى المسموح به.',
			'pt' => 'Este número é superior ao máximo permitido.',
			'de' => 'Diese Zahl überschreitet das zulässige Maximum.',
			'it' => 'Il numero inserito supera il massimo consentito.',
		),
		'invalid_date'             => array(
			'fr' => 'Veuillez saisir une date au format AAAA-MM-JJ.',
			'es' => 'Por favor, introduzca una fecha válida (AAAA-MM-DD).',
			'ru' => 'Пожалуйста, введите дату в формате ГГГГ-ММ-ДД.',
			'ar' => 'يرجى إدخال تاريخ صحيح بالصيغة YYYY-MM-DD.',
			'pt' => 'Por favor, introduza uma data válida (AAAA-MM-DD).',
			'de' => 'Bitte geben Sie ein gültiges Datum im Format JJJJ-MM-TT ein.',
			'it' => 'Inserisci una data valida nel formato AAAA-MM-GG.',
		),
		'date_too_early'           => array(
			'fr' => 'Cette date est antérieure à la date minimale autorisée.',
			'es' => 'Esta fecha es anterior a la fecha mínima permitida.',
			'ru' => 'Эта дата раньше минимально допустимой.',
			'ar' => 'التاريخ المدخل أقدم من الحد الأدنى المسموح به.',
			'pt' => 'Esta data é anterior à data mínima permitida.',
			'de' => 'Dieses Datum liegt vor dem frühestmöglichen Datum.',
			'it' => 'Questa data è precedente alla data minima consentita.',
		),
		'date_too_late'            => array(
			'fr' => 'Cette date est postérieure à la date maximale autorisée.',
			'es' => 'Esta fecha es posterior a la fecha máxima permitida.',
			'ru' => 'Эта дата позже максимально допустимой.',
			'ar' => 'التاريخ المدخل أحدث من الحد الأقصى المسموح به.',
			'pt' => 'Esta data é posterior à data máxima permitida.',
			'de' => 'Dieses Datum liegt nach dem spätestmöglichen Datum.',
			'it' => 'Questa data è successiva alla data massima consentita.',
		),
		'upload_failed'            => array(
			'fr' => 'Une erreur inconnue s’est produite lors du téléchargement du fichier.',
			'es' => 'Se produjo un error desconocido al subir el archivo.',
			'ru' => 'При загрузке файла произошла неизвестная ошибка.',
			'ar' => 'حدث خطأ غير معروف أثناء رفع الملف.',
			'pt' => 'Ocorreu um erro desconhecido ao carregar o ficheiro.',
			'de' => 'Beim Hochladen der Datei ist ein unbekannter Fehler aufgetreten.',
			'it' => 'Si è verificato un errore sconosciuto durante il caricamento del file.',
		),
		'upload_file_type_invalid' => array(
			'fr' => 'Ce type de fichier n’est pas autorisé.',
			'es' => 'No está permitido subir archivos de este tipo.',
			'ru' => 'Загрузка файлов данного типа не разрешена.',
			'ar' => 'غير مسموح برفع هذا النوع من الملفات.',
			'pt' => 'Não é permitido carregar ficheiros deste tipo.',
			'de' => 'Dateien dieses Typs dürfen nicht hochgeladen werden.',
			'it' => 'Non è consentito caricare file di questo tipo.',
		),
		'upload_file_too_large'    => array(
			'fr' => 'Le fichier téléchargé est trop volumineux.',
			'es' => 'El archivo subido es demasiado grande.',
			'ru' => 'Загруженный файл слишком большой.',
			'ar' => 'حجم الملف المرفوع كبير جداً.',
			'pt' => 'O ficheiro carregado é demasiado grande.',
			'de' => 'Die hochgeladene Datei ist zu groß.',
			'it' => 'Il file caricato è troppo grande.',
		),
		'upload_failed_php_error'  => array(
			'fr' => 'Une erreur s’est produite lors du téléchargement du fichier.',
			'es' => 'Hubo un error al subir el archivo.',
			'ru' => 'Произошла ошибка при загрузке файла.',
			'ar' => 'حدث خطأ أثناء رفع الملف.',
			'pt' => 'Ocorreu um erro ao carregar o ficheiro.',
			'de' => 'Beim Hochladen der Datei ist ein Fehler aufgetreten.',
			'it' => 'Si è verificato un errore durante il caricamento del file.',
		),
		'quiz_answer_not_correct'  => array(
			'fr' => 'La réponse à la question de vérification est incorrecte.',
			'es' => 'La respuesta a la pregunta de verificación no es correcta.',
			'ru' => 'Ответ на контрольный вопрос неверен.',
			'ar' => 'الإجابة على سؤال التحقق غير صحيحة.',
			'pt' => 'A resposta à pergunta de verificação está incorreta.',
			'de' => 'Die Antwort auf die Sicherheitsfrage ist nicht korrekt.',
			'it' => 'La risposta alla domanda di verifica non è corretta.',
		),
	);

	/**
	 * Registered JS UI string groups (`group => [source strings]`) for the 0-SQL JS Dictionary Bridge (v1.4.0).
	 *
	 * @var array<string,array<int,string>>
	 */
	private static $jsGroups = array();

	/**
	 * Boot frontend context + 0-SQL JS dictionary bridge & Contact Form 7 attribution hooks.
	 */
	public static function boot(): void {
		if ( ! Options::get( 'enabled', 1 ) ) {
			return;
		}

		add_action( 'wp_head', array( __CLASS__, 'emitFrontendLangContext' ), 3 );

		if ( ! Options::get( 'cf7_attribution', 1 ) ) {
			return;
		}

		add_filter( 'wpcf7_form_hidden_fields', array( __CLASS__, 'injectHiddenLangFields' ) );
		add_filter( 'wpcf7_display_message', array( __CLASS__, 'localizeCf7Message' ), 20, 2 );
		add_filter( 'wpcf7_posted_data', array( __CLASS__, 'tagPostedData' ), 20 );
		add_filter( 'wpcf7_mail_components', array( __CLASS__, 'appendMailAttribution' ), 20, 3 );
	}

	/**
	 * Register a named group of dynamic JS UI strings so EvolutionTranslate extracts (`ctx = 'js_ui'`),
	 * translates via AI/API, and exposes them in `window.EVOT_DICT` with zero SQL queries.
	 *
	 * @param string            $group   Group key (e.g. `'inquiry-drawer'`, `'filters'`).
	 * @param array<int,string> $strings Source-language UI strings (may include `{count}` placeholders).
	 */
	public static function registerJsStrings( string $group, array $strings ): void {
		$gKey = sanitize_key( $group );
		if ( '' === $gKey ) {
			$gKey = 'default';
		}
		if ( ! isset( self::$jsGroups[ $gKey ] ) ) {
			self::$jsGroups[ $gKey ] = array();
		}
		foreach ( $strings as $str ) {
			if ( ! is_string( $str ) ) {
				continue;
			}
			$clean = BundleStore::normalize( $str );
			if ( '' !== $clean && ! in_array( $clean, self::$jsGroups[ $gKey ], true ) ) {
				self::$jsGroups[ $gKey ][] = $clean;
			}
		}
	}

	/**
	 * Reset in-memory JS string registrations (used by automated tests).
	 */
	public static function clearJsStrings(): void {
		self::$jsGroups = array();
	}

	/**
	 * Return all active registered JS UI string groups (merging `evot_register_js_strings()` + `evot_js_strings` filter).
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function registeredJsGroups(): array {
		$groups = self::$jsGroups;
		if ( function_exists( 'apply_filters' ) ) {
			$filtered = apply_filters( 'evot_js_strings', $groups );
			if ( is_array( $filtered ) ) {
				$groups = $filtered;
			}
		}
		$clean = array();
		foreach ( $groups as $gName => $list ) {
			if ( ! is_array( $list ) ) {
				continue;
			}
			$gKey = sanitize_key( (string) $gName );
			if ( '' === $gKey ) {
				$gKey = 'default';
			}
			$items = array();
			foreach ( $list as $s ) {
				if ( ! is_string( $s ) ) {
					continue;
				}
				$n = BundleStore::normalize( $s );
				if ( '' !== $n && ! in_array( $n, $items, true ) ) {
					$items[] = $n;
				}
			}
			if ( ! empty( $items ) ) {
				$clean[ $gKey ] = $items;
			}
		}
		return $clean;
	}

	/**
	 * Flatten all distinct registered JS UI strings across all groups.
	 *
	 * @return array<int,string>
	 */
	public static function allRegisteredStrings(): array {
		$out  = array();
		$seen = array();
		foreach ( self::registeredJsGroups() as $items ) {
			foreach ( $items as $s ) {
				if ( ! isset( $seen[ $s ] ) ) {
					$seen[ $s ] = true;
					$out[]      = $s;
				}
			}
		}
		return $out;
	}

	/**
	 * O(1) compiled-snapshot string lookup for PHP templates, `wp_localize_script()`, and `evot_t()`.
	 */
	public static function translateText( string $text, string $lang = '' ): string {
		$norm = BundleStore::normalize( $text );
		if ( '' === $norm ) {
			return $text;
		}
		$target = '' !== trim( $lang ) ? sanitize_key( $lang ) : Router::currentLang();
		if ( '' === $target || $target === Router::sourceLang() ) {
			return $text;
		}
		$postId = ( ! is_admin() && function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object_id' ) )
			? (int) get_queried_object_id()
			: 0;
		$map  = BundleStore::loadRenderMap( $target, $postId );
		$hash = sha1( $norm );
		if ( isset( $map[ $hash ] ) && '' !== trim( (string) $map[ $hash ] ) ) {
			return (string) $map[ $hash ];
		}
		return $text;
	}

	/**
	 * Build lightweight `[source => translated]` dictionary strictly for the currently registered JS strings on `$lang` (0 SQL).
	 *
	 * @return array<string,string>
	 */
	public static function buildJsDictForLang( string $lang ): array {
		$lang = sanitize_key( $lang );
		if ( '' === $lang || $lang === Router::sourceLang() ) {
			return array();
		}
		$strings = self::allRegisteredStrings();
		if ( empty( $strings ) ) {
			return array();
		}
		$postId = ( ! is_admin() && function_exists( 'is_singular' ) && is_singular() && function_exists( 'get_queried_object_id' ) )
			? (int) get_queried_object_id()
			: 0;
		$map  = BundleStore::loadRenderMap( $lang, $postId );
		$dict = array();
		foreach ( $strings as $src ) {
			$h = sha1( $src );
			if ( isset( $map[ $h ] ) && '' !== trim( (string) $map[ $h ] ) ) {
				$dict[ $src ] = (string) $map[ $h ];
			}
		}
		return $dict;
	}

	/**
	 * Build XSS-safe `<script id="evot-lang-ctx">` tag containing `window.EVOT_LANG`, `window.EVOT_DICT`, and `window.EVOT_T()`.
	 */
	public static function renderFrontendLangContextHtml( ?string $overrideLang = null ): string {
		$lang    = ( null !== $overrideLang && '' !== trim( $overrideLang ) ) ? sanitize_key( $overrideLang ) : Router::currentLang();
		$isTrans = ( '' !== $lang && $lang !== Router::sourceLang() );
		$prefix  = $isTrans ? '/' . $lang : '';
		$payload = array(
			'code'       => $lang,
			'isSource'   => ! $isTrans,
			'prefix'     => $prefix,
			'rtl'        => Languages::isRtl( $lang ),
			'contactUrl' => Router::urlForLang( home_url( '/contact/' ), $lang ),
		);
		$dict    = $isTrans ? self::buildJsDictForLang( $lang ) : array();
		$flags   = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
		$langJs  = (string) wp_json_encode( $payload, $flags );
		$dictJs  = empty( $dict ) ? '{}' : (string) wp_json_encode( $dict, $flags );

		// Zero bare `&&` inside inline script (strictly nested `if`s for WordPress entity hygiene).
		$helperJs = 'window.EVOT_T=function(s,v){var d=window.EVOT_DICT||{};var t=Object.prototype.hasOwnProperty.call(d,s)?d[s]:String(s==null?"":s);if(v){if(typeof v==="object"){t=t.replace(/\{([a-zA-Z0-9_]+)\}/g,function(m,k){return Object.prototype.hasOwnProperty.call(v,k)?String(v[k]):m;});}}return t;};';

		return '<script id="evot-lang-ctx" data-ec-keep="1">window.EVOT_LANG=' . $langJs . ';window.EVOT_DICT=' . $dictJs . ';' . $helperJs . '</script>' . "\n";
	}

	/**
	 * Output `window.EVOT_LANG`, `window.EVOT_DICT`, and `window.EVOT_T()` in `<head>` (0 SQL, XSS-safe JSON).
	 */
	public static function emitFrontendLangContext(): void {
		if ( is_admin() ) {
			return;
		}
		echo self::renderFrontendLangContextHtml(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Inject hidden `_evot_lang` & `_evot_url` fields into CF7 forms so AJAX REST submissions preserve visitor language.
	 *
	 * @param array<string,string> $fields Hidden fields map.
	 * @return array<string,string>
	 */
	public static function injectHiddenLangFields( array $fields ): array {
		$fields['_evot_lang'] = Router::currentLang();
		$fields['_evot_url']  = Router::absoluteOriginalUrl();
		return $fields;
	}

	/**
	 * Validate submitted `_evot_url` / `HTTP_REFERER` strictly against same-origin host to prevent phishing URL injection into sales emails.
	 */
	private static function safeSubmittedSourceUrl(): string {
		$candidates = array();
		if ( ! empty( $_POST['_evot_url'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$candidates[] = esc_url_raw( wp_unslash( (string) $_POST['_evot_url'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$candidates[] = esc_url_raw( (string) $_SERVER['HTTP_REFERER'] );
		}
		foreach ( $candidates as $cand ) {
			if ( '' !== $cand && DomExtractor::isSameOriginUrl( $cand ) ) {
				return $cand;
			}
		}
		return '';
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
			$path = Router::stripHomePath( (string) parse_url( $ref, PHP_URL_PATH ) );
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
		$url  = self::safeSubmittedSourceUrl();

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
		// if `mail_2` goes to internal management (like `manager@example.com`), include it!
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
		$url  = self::safeSubmittedSourceUrl();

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
