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

$GLOBALS['_evot_mock_view'] = array(
	'is_singular'   => true,
	'is_front_page' => false,
	'is_home'       => false,
	'is_404'        => false,
	'is_search'     => false,
	'queried_id'    => 42,
);
function is_singular(): bool {
	return (bool) $GLOBALS['_evot_mock_view']['is_singular'];
}
function is_front_page(): bool {
	return (bool) $GLOBALS['_evot_mock_view']['is_front_page'];
}
function is_home(): bool {
	return (bool) $GLOBALS['_evot_mock_view']['is_home'];
}
function is_404(): bool {
	return (bool) $GLOBALS['_evot_mock_view']['is_404'];
}
function is_search(): bool {
	return (bool) $GLOBALS['_evot_mock_view']['is_search'];
}
function get_queried_object_id(): int {
	return (int) $GLOBALS['_evot_mock_view']['queried_id'];
}
function url_to_postid( string $url ): int {
	return ( false !== strpos( $url, '/modular-sofas/' ) ) ? 42 : 0;
}
function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
	return '';
}

require_once EVOT_DIR . 'includes/Languages.php';
require_once EVOT_DIR . 'includes/Options.php';
require_once EVOT_DIR . 'includes/BundleStore.php';
require_once EVOT_DIR . 'includes/Glossary.php';
require_once EVOT_DIR . 'includes/Router.php';
require_once EVOT_DIR . 'includes/DomExtractor.php';
require_once EVOT_DIR . 'includes/FormBridge.php';
require_once EVOT_DIR . 'includes/SeoHead.php';
require_once EVOT_DIR . 'includes/Updater.php';

use EvolutionTranslate\BundleStore;
use EvolutionTranslate\DomExtractor;
use EvolutionTranslate\FormBridge;
use EvolutionTranslate\Glossary;
use EvolutionTranslate\Languages;
use EvolutionTranslate\Options;
use EvolutionTranslate\Router;
use EvolutionTranslate\SeoHead;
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

// 9. Regression: Inline `<script>` containing `<` (`for(i=0;i<n;i++)`) & `<style>` must NOT lock `$skipDepth`,
//    and `<textarea placeholder="...">` opening-tag attributes MUST be extracted & translated (inner value untouched).
$scriptHtml = '<!doctype html><html lang="en"><head><title>Test</title></head><body>'
	. '<script>for(var i=0;i<boxes.length;i++){var tpl="<p><strong>Do Not Touch</strong></p>";}</script>'
	. '<style>.a > .b::after{content:"<p><em>CSS</em></p>";}</style>'
	. '<div id="cookie-bar"><p>We use cookies to improve experience.</p><a href="/privacy-policy/">Privacy Policy</a></div>'
	. '<textarea name="msg" placeholder="Your Requirement*" aria-label="Project details">Keep raw textarea value</textarea>'
	. '<p>View Details →</p><code>a → b</code>'
	. '</body></html>';

$scriptSegs = DomExtractor::scanHtmlSegments( $scriptHtml );
evot_assert( isset( $scriptSegs[ BundleStore::hash( 'We use cookies to improve experience.' ) ] ), 'Text after <script> with < operator extracted' );
evot_assert( isset( $scriptSegs[ BundleStore::hash( 'Privacy Policy' ) ] ), 'Link text after <script> extracted' );
evot_assert( isset( $scriptSegs[ BundleStore::hash( 'Your Requirement*' ) ] ), '<textarea placeholder> extracted' );
evot_assert( isset( $scriptSegs[ BundleStore::hash( 'Project details' ) ] ), '<textarea aria-label> extracted' );
evot_assert( ! isset( $scriptSegs[ BundleStore::hash( 'Keep raw textarea value' ) ] ), '<textarea> inner text remains skipped' );
evot_assert( ! isset( $scriptSegs[ BundleStore::hash( 'Do Not Touch' ) ] ), 'HTML string inside <script> never extracted' );

$esDir = BundleStore::ensureCacheDir( 'es' );
$esMap = array(
	BundleStore::hash( 'We use cookies to improve experience.' ) => 'Usamos cookies para mejorar la experiencia.',
	BundleStore::hash( 'Privacy Policy' )                        => 'Política de privacidad',
	BundleStore::hash( 'Your Requirement*' )                     => 'Sus requisitos*',
	BundleStore::hash( 'Project details' )                       => 'Detalles del proyecto',
	BundleStore::hash( 'View Details →' )                        => 'Ver detalles →',
);
file_put_contents( $esDir . 'global.php', "<?php\nreturn " . var_export( $esMap, true ) . ";\n" );
file_put_contents( $esDir . 'bundle-99.php', "<?php\nreturn array();\n" );
file_put_contents( $esDir . 'media-0.php', "<?php\nreturn array();\n" );

$renderedEs = DomExtractor::renderTranslatedPage( $scriptHtml, 'es', 99 );
evot_assert( false !== strpos( $renderedEs, 'for(var i=0;i<boxes.length;i++){var tpl="<p><strong>Do Not Touch</strong></p>";}' ), 'Inline <script> preserved byte-for-byte' );
evot_assert( false !== strpos( $renderedEs, 'Usamos cookies para mejorar la experiencia.' ), 'Cookie text after <script> translated cleanly' );
evot_assert( false !== strpos( $renderedEs, 'href="https://example.com/es/privacy-policy/"' ), 'Privacy Policy link localized after <script>' );
evot_assert( false !== strpos( $renderedEs, 'placeholder="Sus requisitos*"' ), '<textarea placeholder> translated' );
evot_assert( false !== strpos( $renderedEs, 'aria-label="Detalles del proyecto"' ), '<textarea aria-label> translated' );
evot_assert( false !== strpos( $renderedEs, '>Keep raw textarea value</textarea>' ), '<textarea> inner value untouched' );

// Standalone HTML fragment rendering (AJAX modals/cards without <body>).
$fragRendered = DomExtractor::renderTranslatedPage( '<div class="modal"><a href="/privacy-policy/">Privacy Policy</a></div>', 'es', 99 );
evot_assert( false !== strpos( $fragRendered, 'Política de privacidad' ) && false !== strpos( $fragRendered, '/es/privacy-policy/' ), 'HTML fragment without <body> translated and link-localized' );

// HTML comment containing an unclosed <script> must NEVER swallow visible HTML before the next real </script>.
$commentScriptHtml = '<!doctype html><html><body>'
	. '<!-- legacy <script> var old = 1; -->'
	. '<h2>Factory Direct Craftsmanship</h2>'
	. '<script>for(var i=0;i<5;i++){}</script>'
	. '<p>We use cookies to improve experience.</p>'
	. '</body></html>';
$commentScriptSegs = DomExtractor::scanHtmlSegments( $commentScriptHtml );
evot_assert( isset( $commentScriptSegs[ BundleStore::hash( 'Factory Direct Craftsmanship' ) ] ), 'Text between HTML comment <script> and real <script> extracted' );
evot_assert( isset( $commentScriptSegs[ BundleStore::hash( 'We use cookies to improve experience.' ) ] ), 'Text after real <script> still extracted when preceded by comment <script>' );
$esMap[ BundleStore::hash( 'Factory Direct Craftsmanship' ) ] = 'Artesanía directa de fábrica';
file_put_contents( $esDir . 'global.php', "<?php\nreturn " . var_export( $esMap, true ) . ";\n" );
$renderedCommentScript = DomExtractor::renderTranslatedPage( $commentScriptHtml, 'es', 99 );
evot_assert( false !== strpos( $renderedCommentScript, '<h2>Artesanía directa de fábrica</h2>' ), 'Visible heading after commented <script> translated cleanly' );
evot_assert( false !== strpos( $renderedCommentScript, 'for(var i=0;i<5;i++){}' ), 'Real <script> still preserved after commented <script>' );

// Arabic RTL arrow flip in prose while preserving <code>.
$renderedArScript = DomExtractor::renderTranslatedPage( $scriptHtml, 'ar', 42 );
evot_assert( false !== strpos( $renderedArScript, '<p>View Details ←</p>' ), 'Arabic RTL flips → to ← in text nodes' );
evot_assert( false !== strpos( $renderedArScript, '<code>a → b</code>' ), 'Arabic RTL leaves → inside <code> untouched' );

// 10. Regression: SeoHead archive gating & Rank Math sitemap term/author filtering (P0-2).
Options::patch( array( 'target_langs' => array( 'es', 'ar' ) ) );
BundleStore::updateCoverage( 'es', 0, 100.0 );
BundleStore::updateCoverage( 'es', 42, 100.0 );
BundleStore::updateCoverage( 'ar', 0, 100.0 );

// Simulate translated category archive request (`/es/category/guides/`).
$refLang = new ReflectionProperty( Router::class, 'currentLang' );
$refLang->setAccessible( true );
$refLang->setValue( null, 'es' );
$refIsTrans = new ReflectionProperty( Router::class, 'isTranslatedRequest' );
$refIsTrans->setAccessible( true );
$refIsTrans->setValue( null, true );

$GLOBALS['_evot_mock_view'] = array(
	'is_singular'   => false,
	'is_front_page' => false,
	'is_home'       => false,
	'is_404'        => false,
	'is_search'     => false,
	'queried_id'    => 0,
);
evot_assert( SeoHead::isCurrentRequestGated(), 'Translated non-singular archive is gated even when postId=0 is 100%' );
$rmRobots = SeoHead::filterRankMathRobots( array( 'index' => 'index', 'follow' => 'follow', 'max-snippet' => 'max-snippet:-1' ) );
evot_assert( 'noindex' === ( $rmRobots['index'] ?? '' ), 'Rank Math robots forced to noindex on untranslated archive' );
evot_assert( 'follow' === ( $rmRobots['follow'] ?? '' ), 'Rank Math robots keeps follow on untranslated archive' );
evot_assert( 'max-snippet:-1' === ( $rmRobots['max-snippet'] ?? '' ), 'Rank Math robots preserves associative keys (max-snippet)' );
evot_assert( 1 === count( array_keys( $rmRobots, 'follow', true ) ), 'Rank Math robots has no duplicate follow values' );

// Singular indexable post passes gate.
$GLOBALS['_evot_mock_view']['is_singular'] = true;
$GLOBALS['_evot_mock_view']['queried_id']  = 42;
evot_assert( ! SeoHead::isCurrentRequestGated(), 'Singular post with 100% coverage passes gate' );

// Sitemap filtering: `term` / `user` / unknown archive URLs must NOT receive foreign URLs; verified `post` DOES.
$termEntry = SeoHead::filterRankMathSitemapEntry( array( 'loc' => 'https://example.com/category/guides/' ), 'term', (object) array( 'term_id' => 5 ) );
$termXml   = SeoHead::appendRankMathMultilangUrls( "<url><loc>https://example.com/category/guides/</loc></url>\n", $termEntry );
evot_assert( false === strpos( $termXml, '/es/category/guides/' ), 'Category term sitemap entry does NOT emit foreign URLs' );

$unknownXml = SeoHead::appendRankMathMultilangUrls( "<url><loc>https://example.com/author/admin/</loc></url>\n", array( 'loc' => 'https://example.com/author/admin/' ) );
evot_assert( false === strpos( $unknownXml, '/es/author/admin/' ), 'Unresolved author URL does NOT inherit postId=0 in sitemap' );

$postEntry = SeoHead::filterRankMathSitemapEntry( array( 'loc' => 'https://example.com/modular-sofas/' ), 'post', (object) array( 'ID' => 42, 'post_type' => 'page' ) );
$postXml   = SeoHead::appendRankMathMultilangUrls( "<url><loc>https://example.com/modular-sofas/</loc></url>\n", $postEntry );
evot_assert( false !== strpos( $postXml, 'https://example.com/es/modular-sofas/' ), 'Verified 100% page DOES emit foreign URL in sitemap' );

// 11. Regression: FormBridge expanded CF7 fallback messages across languages (P1-4).
foreach ( array( 'es', 'ru', 'ar', 'fr', 'de', 'pt', 'it' ) as $lCode ) {
	$_POST['_evot_lang'] = $lCode;
	foreach ( array( 'invalid_required', 'invalid_email', 'invalid_tel', 'invalid_number', 'invalid_too_long', 'invalid_too_short', 'mail_sent_ng', 'spam' ) as $st ) {
		$locMsg = FormBridge::localizeCf7Message( 'Default English CF7 message', $st );
		evot_assert( 'Default English CF7 message' !== $locMsg && '' !== $locMsg, "CF7 fallback {$st} localized for {$lCode}" );
	}
}

// 12. Regression: Dedicated mobile switcher placement (`header` / `bottom-left` / `bottom-right` / `none`).
require_once EVOT_DIR . 'includes/FrontendSwitcher.php';

$mbClean = Options::sanitize(
	array(
		'switcher_mobile_mode'            => 'header',
		'switcher_mobile_breakpoint'      => 960,
		'switcher_mobile_bottom_offset'   => 24,
		'switcher_mobile_header_selector' => '.nvh-burger<script>{};',
	)
);
evot_assert( 'header' === $mbClean['switcher_mobile_mode'], 'Mobile mode header accepted' );
evot_assert( 960 === $mbClean['switcher_mobile_breakpoint'], 'Mobile breakpoint 960 accepted' );
evot_assert( 24 === $mbClean['switcher_mobile_bottom_offset'], 'Mobile bottom offset 24 accepted' );
evot_assert( '.nvh-burger' === $mbClean['switcher_mobile_header_selector'], 'Mobile header selector strips HTML tags and braces cleanly' );

$mbClamp = Options::sanitize(
	array(
		'switcher_mobile_mode'          => 'invalid-pos',
		'switcher_mobile_breakpoint'    => 9999,
		'switcher_mobile_bottom_offset' => 2,
	)
);
evot_assert( 'none' === $mbClamp['switcher_mobile_mode'] || 'header' === $mbClamp['switcher_mobile_mode'], 'Invalid mobile mode rejected' );
evot_assert( 1280 === $mbClamp['switcher_mobile_breakpoint'], 'Mobile breakpoint clamped to 1280 max' );
evot_assert( 8 === $mbClamp['switcher_mobile_bottom_offset'], 'Mobile bottom offset clamped to 8 min' );

$noneHtml = \EvolutionTranslate\FrontendSwitcher::renderMobilePlacement( array( 'switcher_mobile_mode' => 'none' ) );
evot_assert( '' === $noneHtml, 'Mobile placement none emits empty HTML' );

$hdrHtml = \EvolutionTranslate\FrontendSwitcher::renderMobilePlacement(
	array(
		'switcher_mobile_mode'            => 'header',
		'switcher_mobile_header_selector' => '.nvh-burger',
		'switcher_mobile_bottom_offset'   => 20,
	)
);
evot_assert( false !== strpos( $hdrHtml, 'evot-mobile-header-slot' ), 'Mobile header placement renders slot container' );
evot_assert( false !== strpos( $hdrHtml, 'data-evot-target=".nvh-burger"' ), 'Mobile header placement embeds custom target selector' );
evot_assert( false !== strpos( $hdrHtml, 'min-width:74px' ), 'Mobile header placement uses compact 74px trigger' );

$blHtml = \EvolutionTranslate\FrontendSwitcher::renderMobilePlacement(
	array(
		'switcher_mobile_mode'          => 'bottom-left',
		'switcher_mobile_bottom_offset' => 26,
	)
);
evot_assert( false !== strpos( $blHtml, 'evot-mobile-dock is-left' ), 'Mobile bottom-left renders dock with is-left' );
evot_assert( false !== strpos( $blHtml, '--evot-mb-bottom:26px' ), 'Mobile bottom-left applies custom bottom offset' );

$brHtml = \EvolutionTranslate\FrontendSwitcher::renderMobilePlacement( array( 'switcher_mobile_mode' => 'bottom-right' ) );
evot_assert( false !== strpos( $brHtml, 'evot-mobile-dock is-right' ), 'Mobile bottom-right renders dock with is-right' );

Options::patch(
	array(
		'switcher_mobile_mode'          => 'header',
		'switcher_mobile_breakpoint'    => 960,
		'switcher_mobile_bottom_offset' => 22,
	)
);
ob_start();
\EvolutionTranslate\FrontendSwitcher::renderFooterWidgetsAndAssets();
$footerOut = (string) ob_get_clean();
evot_assert( false !== strpos( $footerOut, '@media (min-width:961px){.evot-mobile-dock,.evot-mobile-header-slot' ), 'Desktop media query hides mobile switcher above breakpoint' );
evot_assert( false !== strpos( $footerOut, 'function mountMobileHeader()' ), 'Header mode injects mobile burger auto-mount JS' );
preg_match( '#<script[^>]*id="evot-switcher-js"[^>]*>(.*?)</script>#s', $footerOut, $jsM );
evot_assert( ! empty( $jsM[1] ) && false === strpos( $jsM[1], '&&' ), 'Inline switcher JS contains zero bare && operators' );
evot_assert( false !== strpos( $footerOut, '<style id="evot-switcher-css" data-ec-keep="1">' ), 'Inline switcher CSS carries data-ec-keep=1 for EvolutionCache preservation' );

// 13. Regression: EvolutionCache CacheBridge synergy (zero trp_settings pollution on fresh sites + mirrors when present).
require_once EVOT_DIR . 'includes/CacheBridge.php';
unset( $GLOBALS['_evot_mock_options']['trp_settings'] );
\EvolutionTranslate\CacheBridge::onSettingsUpdated();
evot_assert( ! isset( $GLOBALS['_evot_mock_options']['trp_settings'] ), 'CacheBridge::syncLangPrefixes does not create orphan trp_settings on fresh sites' );

$GLOBALS['_evot_mock_options']['trp_settings'] = array( 'url-slugs' => array( 'en' => 'en' ) );
\EvolutionTranslate\CacheBridge::syncLangPrefixes();
evot_assert( isset( $GLOBALS['_evot_mock_options']['trp_settings']['url-slugs']['es'] ), 'CacheBridge::syncLangPrefixes mirrors language slugs when legacy trp_settings already exists' );

// 14. Regression: Zero-API BrandProfiler extraction from Home / About / Contact & non-destructive term merge.
require_once EVOT_DIR . 'includes/BrandProfiler.php';

$sampleSources = array(
	'site_name' => 'AcmeStudio Furniture | OEM Factory',
	'tagline'   => 'Direct B2B Upholstered Furniture Manufacturer',
	'home_url'  => 'https://acmestudio.example/',
	'pages'     => array(
		array(
			'role'      => 'home',
			'post_id'   => 2,
			'slug'      => 'home',
			'title'     => 'Home',
			'meta_desc' => 'Direct upholstered furniture manufacturer since 2006.',
			'html'      => '<h1>Whole-Home Upholstered Furniture Manufacturer From Milan Italy</h1>'
				. '<p>100,000 m2 factory producing OEM sofas (model AC-550, M2059) under ISO 9001:2015 and FSC-C099999 with BS 5852 options and 40HQ container export.</p>'
				. '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Organization","name":"AcmeStudio","address":{"addressLocality":"Milan","addressRegion":"Lombardy","addressCountry":"Italy"}}</script>',
		),
		array(
			'role'      => 'about',
			'post_id'   => 10,
			'slug'      => 'about',
			'title'     => 'About Us',
			'meta_desc' => '',
			'html'      => '<h1>About AcmeStudio</h1><p>Operating a 100,000 m2 production base and 20,000 m2 showroom for global hospitality and wholesale buyers with MOQ 10 pcs.</p>',
		),
		array(
			'role'      => 'contact',
			'post_id'   => 12,
			'slug'      => 'contact-us',
			'title'     => 'Contact Us',
			'meta_desc' => '',
			'html'      => '<h1>Contact Us</h1><p>Email our export desk at sales@acmestudio.example for FOB and DDP quotes.</p>',
		),
	),
);

$prof = \EvolutionTranslate\BrandProfiler::analyzeFromSources( $sampleSources );
evot_assert( true === $prof['ok'], 'BrandProfiler returns ok=true' );
evot_assert( 'AcmeStudio' === $prof['brand_name'], 'BrandProfiler extracts Organization name from JSON-LD' );
evot_assert( 'Milan, Lombardy, Italy' === $prof['location'], 'BrandProfiler extracts location from JSON-LD address' );
evot_assert( true === $prof['is_b2b'], 'BrandProfiler detects B2B trade vocabulary' );
evot_assert( 3 === count( $prof['sources'] ), 'BrandProfiler tracks all 3 scanned pages (Home, About, Contact)' );
evot_assert( false !== strpos( $prof['brand_context'], 'Whole-Home Upholstered Furniture Manufacturer' ), 'BrandProfiler incorporates Homepage H1 into brand_context' );
evot_assert( false !== strpos( $prof['brand_context'], 'Milan, Lombardy, Italy' ), 'BrandProfiler incorporates location into brand_context' );
evot_assert( in_array( 'ISO 9001:2015', $prof['terms'], true ), 'BrandProfiler detects ISO 9001:2015 certification' );
evot_assert( in_array( 'FSC-C099999', $prof['terms'], true ), 'BrandProfiler detects FSC-C099999 code' );
evot_assert( in_array( 'BS 5852', $prof['terms'], true ), 'BrandProfiler detects BS 5852 standard' );
evot_assert( in_array( '40HQ', $prof['terms'], true ) && in_array( 'MOQ', $prof['terms'], true ), 'BrandProfiler detects B2B trade acronyms (40HQ, MOQ)' );
evot_assert( in_array( 'AC-550', $prof['terms'], true ) && in_array( 'M2059', $prof['terms'], true ), 'BrandProfiler detects model SKU codes' );
evot_assert( in_array( 'sales@acmestudio.example', $prof['terms'], true ), 'BrandProfiler protects Contact page email verbatim' );

$mergedTerms = \EvolutionTranslate\BrandProfiler::mergeProtectedTerms( "CustomManualBrand\niso 9001:2015", $prof['terms'] );
evot_assert( 0 === strpos( $mergedTerms, 'CustomManualBrand' ), 'mergeProtectedTerms preserves manual user terms first' );
evot_assert( 1 === substr_count( strtolower( $mergedTerms ), 'iso 9001:2015' ), 'mergeProtectedTerms deduplicates case-insensitively' );
evot_assert( false !== strpos( $mergedTerms, 'FSC-C099999' ), 'mergeProtectedTerms appends newly detected terms' );

// Test 18: Mode B multi-type defaults/sanitization, QueueWorker backfill API, and generic Glossary prompt examples (v1.0.8).
$v108Defs = \EvolutionTranslate\Options::defaults();
evot_assert( in_array( 'post', $v108Defs['auto_translate_types'], true ) && in_array( 'page', $v108Defs['auto_translate_types'], true ), 'v1.0.8 default auto_translate_types includes post and page' );
$v108San = \EvolutionTranslate\Options::sanitize( array( 'auto_translate_types' => array( 'post', 'page', 'product', 'Bad Type!' ) ) );
evot_assert( array( 'post', 'page', 'product', 'badtype' ) === $v108San['auto_translate_types'], 'Options::sanitize cleans custom CPT slugs in auto_translate_types' );
require_once EVOT_DIR . 'includes/QueueWorker.php';
evot_assert( method_exists( '\\EvolutionTranslate\\QueueWorker', 'enqueueUntranslated' ), 'QueueWorker::enqueueUntranslated backfill helper exists' );
$promptRulesCheck = \EvolutionTranslate\Glossary::buildPromptRules( 'es' );
evot_assert( false === strpos( $promptRulesCheck, 'FSC-C023485' ) && false === strpos( $promptRulesCheck, 'G2059' ) && false === strpos( $promptRulesCheck, 'B2601' ), 'Glossary prompt rules contain zero client SKU/cert identifiers' );

// Test 19: Mobile header auto-mount uses language-independent selectors + data-ec-live (v1.0.10).
$mobHdrHtml = \EvolutionTranslate\FrontendSwitcher::renderMobilePlacement( array( 'switcher_mobile_mode' => 'header' ) );
evot_assert( false !== strpos( $mobHdrHtml, 'data-ec-live="1"' ), 'v1.0.10 mobile header slot includes data-ec-live="1" for 0ms Click-1 under cache' );
$fsSrc = file_get_contents( EVOT_DIR . 'includes/FrontendSwitcher.php' );
evot_assert( false !== strpos( $fsSrc, '.mobile-toggle' ) && false !== strpos( $fsSrc, '.nv-menu-toggle' ) && false !== strpos( $fsSrc, 'aria-controls*=\"nav\"' ), 'v1.0.10 mountMobileHeader includes language-independent burger selectors for AR/RU/CJK' );

// 15. Regression: Admin.php HTML tag balance (prevents closing WP #wpbody-content & floating #wpfooter) and `?evot_v=` cache-busting immunity.
$adminSrc = (string) file_get_contents( EVOT_DIR . 'includes/Admin.php' );
$renderPos = strpos( $adminSrc, 'function renderPage' );
$renderSrc = false !== $renderPos ? substr( $adminSrc, $renderPos ) : $adminSrc;
foreach ( array( 'div', 'section', 'form', 'aside' ) as $tagName ) {
	$opens  = preg_match_all( '/<' . $tagName . '\b/i', $renderSrc );
	$closes = preg_match_all( '/<\/' . $tagName . '>/i', $renderSrc );
	evot_assert( $opens === $closes, "Admin::renderPage <{$tagName}> balanced (opens={$opens}, closes={$closes})" );
}
evot_assert( false !== strpos( $adminSrc, "add_query_arg( 'evot_v', EVOT_VERSION" ), 'Admin::enqueueAssets appends evot_v cache-buster immune to ?ver= strippers' );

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
