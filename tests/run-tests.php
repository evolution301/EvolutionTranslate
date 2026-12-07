<?php
/**
 * Self-contained portable unit & pipeline test suite for EvolutionTranslate v1.0.0.
 * Runs in pure PHP 7.4+ without requiring a live MySQL instance (for CI & pre-packaging gates).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/evot_test_wp_content_' . getmypid() );
define( 'EVOT_VERSION', '1.0.1' );
define( 'EVOT_FILE', dirname( __DIR__ ) . '/evolution-translate.php' );
define( 'EVOT_DIR', dirname( __DIR__ ) . '/' );
define( 'EVOT_CACHE_DIR', WP_CONTENT_DIR . '/cache/evolution-translate/' );

// Minimal WordPress function shims for standalone CI execution.
$GLOBALS['_evot_mock_options'] = array(
	'home'          => 'https://example.com',
	'page_on_front' => 10,
);

function get_option( string $k, $def = false ) {
	return array_key_exists( $k, $GLOBALS['_evot_mock_options'] ) ? $GLOBALS['_evot_mock_options'][ $k ] : $def;
}
function update_option( string $k, $v, $autoload = null ): bool {
	$GLOBALS['_evot_mock_options'][ $k ] = $v;
	return true;
}
function home_url( string $path = '/' ): string {
	return 'https://example.com/' . ltrim( $path, '/' );
}
function sanitize_key( string $key ): string {
	return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) );
}
function sanitize_text_field( string $str ): string {
	return trim( strip_tags( $str ) );
}
function wp_kses_post( string $str ): string {
	return $str;
}
function wp_strip_all_tags( string $str ): string {
	return trim( strip_tags( $str ) );
}
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_attr( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_url( string $url ): string {
	return htmlspecialchars( trim( $url ), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}
function esc_url_raw( string $url ): string {
	return filter_var( trim( $url ), FILTER_SANITIZE_URL ) ?: '';
}
function wp_json_encode( $data, int $options = 0 ) {
	return json_encode( $data, $options );
}
function wp_mkdir_p( string $dir ): bool {
	return is_dir( $dir ) || mkdir( $dir, 0777, true );
}
function wp_unslash( $v ) {
	return is_string( $v ) ? stripslashes( $v ) : $v;
}
function is_admin(): bool {
	return false;
}
function add_query_arg( array $args, string $url ): string {
	$sep = ( false === strpos( $url, '?' ) ) ? '?' : '&';
	return $url . $sep . http_build_query( $args );
}

require_once EVOT_DIR . 'includes/Languages.php';
require_once EVOT_DIR . 'includes/Options.php';
require_once EVOT_DIR . 'includes/BundleStore.php';
require_once EVOT_DIR . 'includes/Glossary.php';
require_once EVOT_DIR . 'includes/Router.php';
require_once EVOT_DIR . 'includes/DomExtractor.php';
require_once EVOT_DIR . 'includes/FormBridge.php';
require_once EVOT_DIR . 'includes/Updater.php';

use EvolutionTranslate\BundleStore;
use EvolutionTranslate\DomExtractor;
use EvolutionTranslate\FormBridge;
use EvolutionTranslate\Glossary;
use EvolutionTranslate\Languages;
use EvolutionTranslate\Options;
use EvolutionTranslate\Router;
use EvolutionTranslate\Updater;

$assertions = 0;
function evot_assert( bool $cond, string $msg ): void {
	global $assertions;
	++$assertions;
	if ( ! $cond ) {
		fwrite( STDERR, "ASSERTION FAILED: {$msg}\n" );
		exit( 1 );
	}
}

// 1. Languages & Vector Flags
evot_assert( count( Languages::catalog() ) >= 20, 'Catalog must contain >= 20 languages' );
evot_assert( Languages::isRtl( 'ar' ) && ! Languages::isRtl( 'es' ), 'Arabic RTL detection' );
evot_assert( false !== strpos( Languages::flagSvg( 'es' ), '<svg' ), 'Inline SVG flag rendering' );

// 2. Options defaults (VI 2.0 V1 0px switcher + 95% gate + snapshot rollback)
Options::ensureDefaults();
evot_assert( 0 === (int) Options::get( 'switcher_radius' ), 'Default switcher radius locked at 0px' );
evot_assert( 'v1' === Options::get( 'switcher_preset' ), 'Default switcher preset locked at v1' );
evot_assert( 95 === (int) Options::get( 'indexation_gate_pct' ), 'Default 95% indexation gate' );
$origKey = (string) Options::get( 'api_key' );
evot_assert( 48 === strlen( $origKey ) && 0 === strpos( $origKey, 'evot_' ), '48-char high-entropy key' );

Options::patch( array( 'llm_api_key' => 'sk-real-secret-1234', 'switcher_radius' => 6 ) );
Options::patch( array( 'llm_api_key' => 'sk-••••••••••••1234', 'switcher_radius' => 8 ) );
evot_assert( 'sk-real-secret-1234' === Options::get( 'llm_api_key' ), 'Masked password submission must preserve real API key' );
Options::rollback();
evot_assert( 6 === (int) Options::get( 'switcher_radius' ), 'Settings rollback restores previous snapshot' );

// 3. Router clean English slug localization
evot_assert(
	'https://example.com/es/modular-sofas/' === Router::urlForLang( 'https://example.com/modular-sofas/', 'es' ),
	'Clean English slug preserved under /es/'
);
evot_assert(
	'https://example.com/modular-sofas/' === Router::urlForLang( 'https://example.com/ar/modular-sofas/', 'en' ),
	'Strip foreign prefix cleanly back to source lang'
);

// 4. Q11 Block-Level `<b1>` / `<a1>` Tag Reordering & Zero-XSS Reconstruction
$sampleInner = 'Built with <strong>kiln-dried Russian larch</strong> and <a href="/quality-control/" class="lnk">25-point QC</a>.';
$enc         = DomExtractor::encodeInlineBlock( $sampleInner );
evot_assert( null !== $enc, 'Compound inline block encoded' );
evot_assert(
	'Built with <b1>kiln-dried Russian larch</b1> and <a1>25-point QC</a1>.' === $enc['encoded'],
	'Exact numbered <b1>/<a1> placeholders'
);

// Reorder `<a1>` BEFORE `<b1>` AND inject malicious `<script>alert(1)</script>` to verify XSS immunity!
$reorderedEs = 'Con <a1>control QC de 25 puntos</a1> sobre <b1>alerce ruso secado al horno</b1> <script>alert(1)</script>.';
$rebuilt     = DomExtractor::reconstructSafeInlineHtml( $reorderedEs, $enc['tag_map'], 'es', 'example.com', false );
evot_assert(
	false !== strpos( $rebuilt, 'href="https://example.com/es/quality-control/"' ),
	'Internal <a href> inside reordered block localized to /es/'
);
evot_assert(
	strpos( $rebuilt, '<a ' ) < strpos( $rebuilt, '<strong>' ),
	'Phrase reordering (<a1> moved ahead of <b1>) preserved cleanly'
);
evot_assert(
	false === strpos( $rebuilt, '<script>' ) && false !== strpos( $rebuilt, '&lt;script&gt;' ),
	'Hallucinated/injected <script> neutralized via esc_html whitelist'
);

// 5. Full HTML5 Extraction, 95% Indexation Gate, Media/PDF Replacement & RTL Phone Guard
$fullHtml = '<!doctype html><html lang="en"><head>'
	. '<title>Modular Sofas Manufacturer</title>'
	. '<meta name="description" content="Direct OEM sofa factory.">'
	. '<script type="application/ld+json">{"@context":"https://schema.org","@type":"FAQPage","mainEntity":[{"@type":"Question","name":"What is your MOQ?","acceptedAnswer":{"@type":"Answer","text":"10 pieces per model."}}]}</script>'
	. '</head><body>'
	. '<div popover="auto" hidden="until-found">Modern HTML5 Kept</div>'
	. '<p>' . $sampleInner . '</p>'
	. '<p>Engineering hotline: +1-415-555-0199</p>'
	. '<img src="https://example.com/uploads/diagram-en.webp" srcset="https://example.com/uploads/diagram-en-800.webp 800w" alt="Foam density chart">'
	. '<a href="https://example.com/uploads/catalog-en.pdf">Download PDF Catalog</a>'
	. '</body></html>';

// Pre-seed compiled O(1) snapshot files directly (simulating BundleStore snapshots without MySQL).
$arDir = BundleStore::ensureCacheDir( 'ar' );
$arMap = array(
	BundleStore::hash( 'Modular Sofas Manufacturer' )    => 'مصنع الكنب الموديلار المخصص',
	BundleStore::hash( 'Direct OEM sofa factory.' )      => 'مصنع مباشر للكنب المخصص للمشاريع.',
	BundleStore::hash( 'What is your MOQ?' )             => 'ما هو الحد الأدنى للطلب؟',
	BundleStore::hash( '10 pieces per model.' )          => '10 قطع لكل موديل.',
	sha1( $enc['encoded'] )                              => 'مع <a1>فحص جودة من 25 نقطة</a1> وإطار <b1>خشب اللارش الروسي</b1>.',
	BundleStore::hash( 'Engineering hotline: +1-415-555-0199' ) => 'خط الهندسة: +1-415-555-0199',
	BundleStore::hash( 'Foam density chart' )            => 'مخطط كثافة الإسفنج',
	BundleStore::hash( 'Download PDF Catalog' )          => 'تحميل كتالوج PDF',
	BundleStore::hash( 'Modern HTML5 Kept' )             => 'حفظ خصائص HTML5 الحديثة',
);
file_put_contents( $arDir . 'global.php', "<?php\nreturn " . var_export( $arMap, true ) . ";\n" );
file_put_contents( $arDir . 'bundle-42.php', "<?php\nreturn array();\n" );
file_put_contents(
	$arDir . 'media-42.php',
	"<?php\nreturn " . var_export(
		array(
			'https://example.com/uploads/diagram-en.webp' => 'https://example.com/uploads/diagram-ar.webp',
			'https://example.com/uploads/catalog-en.pdf'  => 'https://example.com/uploads/catalog-ar.pdf',
		),
		true
	) . ";\n"
);
file_put_contents( $arDir . 'media-0.php', "<?php\nreturn array();\n" );

// Before 95% coverage: post 42 in `fr` (0%) must NOT be indexable; after extractBundle on `ar` (100%), `ar` MUST be indexable!
evot_assert( ! BundleStore::isIndexable( 'fr', 42 ), 'Untranslated 0% page blocked by 95% Indexation Gate' );
$bundle = DomExtractor::extractBundle( 42, 'https://example.com/modular-sofas/', array( 'ar', 'fr' ), $fullHtml );
evot_assert( 100.0 === (float) $bundle['lang_status']['ar']['coverage_pct'], '100% Arabic bundle coverage' );
evot_assert( BundleStore::isIndexable( 'ar', 42 ), '100% Arabic page passes 95% Indexation Gate' );
evot_assert( ! BundleStore::isIndexable( 'fr', 42 ), '0% French page remains gated (noindex)' );

$renderedAr = DomExtractor::renderTranslatedPage( $fullHtml, 'ar', 42 );
evot_assert( false !== strpos( $renderedAr, '<html lang="ar" dir="rtl">' ), 'Arabic <html lang="ar" dir="rtl"> enforced' );
evot_assert( false !== strpos( $renderedAr, 'popover="auto" hidden="until-found"' ), 'Modern HTML5 attributes preserved 100% intact' );
evot_assert( false !== strpos( $renderedAr, '<bdi dir="ltr">+1-415-555-0199</bdi>' ), 'RTL <bdi> phone number reversal guard' );
evot_assert( false !== strpos( $renderedAr, 'diagram-ar.webp' ) && false === strpos( $renderedAr, 'diagram-en-800.webp' ), 'Q13 localized image swap + stale srcset removal' );
evot_assert( false !== strpos( $renderedAr, 'href="https://example.com/uploads/catalog-ar.pdf"' ), 'Q13 localized PDF brochure link swap' );
evot_assert( false !== strpos( $renderedAr, 'ما هو الحد الأدنى للطلب؟' ), 'FAQPage JSON-LD localized' );

// 6. Glossary SKU & <b1> placeholder integrity check
$chkBad = Glossary::validateIntegrity( 'Model G2059 with <b1>40HQ</b1>', 'Modelo con <b1>contenedor</b1>' );
evot_assert( ! $chkBad['valid'] && in_array( 'G2059', $chkBad['missing'], true ), 'Detects dropped SKU G2059' );
$chkTag = Glossary::validateIntegrity( 'Text <a1>link</a1>', 'Texto sin etiqueta' );
evot_assert( ! $chkTag['valid'] && in_array( 'a1', $chkTag['missing_tags'], true ), 'Detects dropped <a1> placeholder' );

// 7. FormBridge CF7 inquiry language attribution
$_POST['_evot_lang'] = 'es';
$_POST['_evot_url']  = 'https://example.com/es/contact/';
$tagged = FormBridge::tagPostedData( array( 'your-name' => 'Carlos' ) );
evot_assert( false !== strpos( (string) $tagged['evot_visitor_lang'], 'Español [ES]' ), 'CF7 posted_data tagged with Español [ES]' );
$mail = FormBridge::appendMailAttribution( array( 'body' => 'Hello team', 'recipient' => 'sales@example.com' ) );
evot_assert( false !== strpos( (string) $mail['body'], 'Visitor Language: Español' ), 'Sales email appended with Visitor Language' );

// 8. GitHub Updater URL security gates
evot_assert(
	Updater::isAllowedPackageUrl( 'https://github.com/evolution301/EvolutionTranslate/releases/download/v1.0.0/evolution-translate.zip' ),
	'Official GitHub Release ZIP allowed'
);
evot_assert(
	! Updater::isAllowedPackageUrl( 'http://github.com/evolution301/EvolutionTranslate/releases/download/v1.0.0/evolution-translate.zip' ),
	'Non-HTTPS package URL rejected'
);
evot_assert(
	! Updater::isAllowedPackageUrl( 'https://github.com/evil-org/EvolutionTranslate/releases/download/v1.0.0/evolution-translate.zip' ),
	'Foreign GitHub repo package URL rejected'
);
evot_assert(
	! Updater::isAllowedPackageUrl( 'https://evil.example.com/evolution-translate.zip' ),
	'Arbitrary external host rejected'
);

// Clean temporary test directory.
$it = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( WP_CONTENT_DIR, RecursiveDirectoryIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::CHILD_FIRST
);
foreach ( $it as $f ) {
	if ( $f->isDir() ) {
		@rmdir( $f->getRealPath() );
	} else {
		@unlink( $f->getRealPath() );
	}
}
@rmdir( WP_CONTENT_DIR );

echo "EvolutionTranslate portable test suite: ALL {$assertions} ASSERTIONS PASSED!\n";
