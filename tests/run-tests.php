<?php
/**
 * Self-contained portable unit & pipeline test suite for EvolutionTranslate v1.1.0.
 * Runs in pure PHP 7.4+ without requiring a live MySQL instance (for CI & pre-packaging gates).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/evot_test_wp_content_' . getmypid() );
define( 'EVOT_VERSION', '1.1.0' );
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
$GLOBALS['_evot_mock_post_meta'] = array();
function get_post_meta( int $post_id, string $key = '', bool $single = false ) {
	if ( '' === $key ) {
		return $GLOBALS['_evot_mock_post_meta'][ $post_id ] ?? array();
	}
	return $GLOBALS['_evot_mock_post_meta'][ $post_id ][ $key ] ?? '';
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

// Test 20: v1.1.0 Mode A Zero-API-Key Incremental Guard, Email Digest, Coverage Recalc & Admin Columns.
$GLOBALS['_evot_mock_options']['admin_email'] = 'owner@example.com';
$GLOBALS['_evot_mock_mails']                  = array();
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, string $subject, string $message, $headers = '' ): bool {
		$GLOBALS['_evot_mock_mails'][] = array(
			'to'      => $to,
			'subject' => $subject,
			'message' => $message,
			'headers' => $headers,
		);
		return true;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component );
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( int $post_id ): string {
		return 'https://example.com/post-' . $post_id . '/';
	}
}
if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'https://example.com/wp-admin/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( string $path = '' ): string {
		return 'https://example.com/wp-json/' . ltrim( $path, '/' );
	}
}
if ( ! function_exists( 'get_post_status' ) ) {
	function get_post_status( int $post_id ): string {
		return 'publish';
	}
}

require_once EVOT_DIR . 'includes/LlmClient.php';
require_once EVOT_DIR . 'includes/Notifier.php';
require_once EVOT_DIR . 'includes/Rest.php';
require_once EVOT_DIR . 'includes/Admin.php';

$v110Defs = \EvolutionTranslate\Options::defaults();
evot_assert( 'daily' === $v110Defs['notify_mode'], 'v1.1.0 default notify_mode is daily' );
evot_assert( '' === $v110Defs['notify_email'], 'v1.1.0 default notify_email is empty (auto-falls back to admin_email)' );
evot_assert( array( 'owner@example.com' ) === \EvolutionTranslate\Options::notifyRecipients(), 'Options::notifyRecipients falls back to WP site admin_email when empty' );
$sanEmails = \EvolutionTranslate\Options::sanitizeEmailList( "ops@example.com, invalid-email; OPS@example.com\nsales@example.com" );
evot_assert( 'ops@example.com, sales@example.com' === $sanEmails, 'Options::sanitizeEmailList deduplicates and drops invalid addresses' );

// 20b. Local coverage recalc on edited pages (0 HTTP loopback):
//      - Real `bundle-{id}.php` snapshot verification
//      - Heavy edit drops <95% gate, minor edit stays >=95% with dirty_count=1
//      - Empty-body custom PHP template page is NOT overwritten to 0%
//      - SKU-only title + empty body is NOT falsely marked 100%
//      - Hidden-title pages (GeneratePress meta OR inline <h1>) are NOT penalized
//      - Rank Math `%title% %sep% %sitename%` template variables are ignored cleanly
$editedPostId = 777;
$origPost     = (object) array(
	'ID'           => $editedPostId,
	'post_title'   => 'Architectural Sofa Guide',
	'post_content' => '<p>First paragraph describing modular frames.</p><p>Second paragraph describing upholstery stitching.</p><p>Third paragraph describing export crating.</p>',
);
$origHtml = \EvolutionTranslate\DomExtractor::buildLocalPostHtml( $origPost );
$origSegs = \EvolutionTranslate\DomExtractor::scanHtmlSegments( $origHtml );
$fakeDict = array();
foreach ( $origSegs as $h => $seg ) {
	$fakeDict[ $h ] = 'ES_' . $seg['source'];
}
$snapDir = EVOT_CACHE_DIR . 'es/';
wp_mkdir_p( $snapDir );
file_put_contents( $snapDir . 'bundle-' . $editedPostId . '.php', "<?php\nreturn " . var_export( $fakeDict, true ) . ";\n" );
$preStatus = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $origPost, array( 'es' ) );
evot_assert( 100.0 === (float) $preStatus['es']['coverage_pct'] && 0 === (int) $preStatus['es']['dirty_count'], 'v1.1.0 pre-edit local recalc hits real 100% with bundle-777.php' );
evot_assert( true === \EvolutionTranslate\BundleStore::isIndexable( 'es', $editedPostId ), 'v1.1.0 pre-edit page starts indexable at 100%' );

$heavyEditPost = (object) array(
	'ID'           => $editedPostId,
	'post_title'   => 'Architectural Sofa Guide',
	'post_content' => '<p>First paragraph describing modular frames.</p><p>Completely rewritten second paragraph with brand new specifications.</p><p>Brand new third paragraph about 2026 fabric testing.</p>',
);
$heavyStatus = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $heavyEditPost, array( 'es' ) );
evot_assert( 50.0 === (float) $heavyStatus['es']['coverage_pct'] && 2 === (int) $heavyStatus['es']['dirty_count'], 'v1.1.0 heavy edit drops coverage to 50% with 2 dirty segments' );
evot_assert( false === \EvolutionTranslate\BundleStore::isIndexable( 'es', $editedPostId ), 'v1.1.0 heavily edited page automatically re-engages 95% noindex gate' );

// Minor edit (20/21 = 95.2% >= 95%) stays indexable while flagging dirty_count=1 for incremental queue.
$minorPostId = 778;
$paras       = array();
for ( $pi = 1; $pi <= 20; $pi++ ) {
	$paras[] = '<p>Detailed furniture specification paragraph number ' . $pi . ' for global hotel buyers.</p>';
}
$minorOrigPost = (object) array(
	'ID'           => $minorPostId,
	'post_title'   => 'Hospitality Seating Specification',
	'post_content' => implode( '', $paras ),
);
$minorOrigSegs = \EvolutionTranslate\DomExtractor::scanHtmlSegments( \EvolutionTranslate\DomExtractor::buildLocalPostHtml( $minorOrigPost ) );
$minorDict     = array();
foreach ( $minorOrigSegs as $h => $seg ) {
	$minorDict[ $h ] = 'ES_' . $seg['source'];
}
file_put_contents( $snapDir . 'bundle-' . $minorPostId . '.php', "<?php\nreturn " . var_export( $minorDict, true ) . ";\n" );
$paras[19]     = '<p>Updated 2026 warranty clause for hospitality seating orders worldwide.</p>';
$minorEditPost = (object) array(
	'ID'           => $minorPostId,
	'post_title'   => 'Hospitality Seating Specification',
	'post_content' => implode( '', $paras ),
);
$minorStatus = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $minorEditPost, array( 'es' ) );
evot_assert( (float) $minorStatus['es']['coverage_pct'] >= 95.0 && 1 === (int) $minorStatus['es']['dirty_count'], 'v1.1.0 minor edit stays >=95% with dirty_count=1' );
evot_assert( true === \EvolutionTranslate\BundleStore::isIndexable( 'es', $minorPostId ), 'v1.1.0 minor edit preserves Google indexation without false noindex' );

// Custom PHP template page with empty post_content must NOT overwrite existing 100% coverage to 0%.
$tplPostId = 779;
\EvolutionTranslate\BundleStore::updateCoverage( 'es', $tplPostId, 100.0 );
$tplPost   = (object) array( 'ID' => $tplPostId, 'post_title' => 'Showroom Home', 'post_content' => '' );
$tplStatus = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $tplPost, array( 'es' ) );
evot_assert( empty( $tplStatus ), 'v1.1.0 empty-body custom PHP template skips local coverage overwrite' );
evot_assert( 100.0 === \EvolutionTranslate\BundleStore::getCoverage( 'es', $tplPostId ) && \EvolutionTranslate\BundleStore::isIndexable( 'es', $tplPostId ), 'v1.1.0 custom PHP template retains existing 100% indexable coverage' );

// SKU-only title + empty body must NOT be falsely marked 100% / indexable.
$skuPostId = 780;
$skuPost   = (object) array( 'ID' => $skuPostId, 'post_title' => 'M2059', 'post_content' => '' );
$skuLocal  = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $skuPost, array( 'es' ) );
evot_assert( empty( $skuLocal ) && ! \EvolutionTranslate\BundleStore::isIndexable( 'es', $skuPostId ), 'v1.1.0 SKU-only empty post is not marked 100% locally' );
$skuBundle = \EvolutionTranslate\DomExtractor::extractBundle( $skuPostId, 'https://example.com/m2059/', array( 'es' ), '<!doctype html><html><body><h1>M2059</h1></body></html>' );
evot_assert( 0 === (int) $skuBundle['lang_status']['es']['total'] && 0.0 === (float) $skuBundle['lang_status']['es']['coverage_pct'] && false === $skuBundle['lang_status']['es']['indexable'], 'v1.1.0 extractBundle with 0 segments never fabricates 100% indexable' );
evot_assert( ! \EvolutionTranslate\BundleStore::isIndexable( 'es', $skuPostId ), 'v1.1.0 0-segment extractBundle leaves BundleStore::isIndexable false' );

// GeneratePress hidden-title page & inline-H1 page must NOT suffer synthetic <h1> penalty (15/16 = 93.8% < 95%).
$gpPostId = 781;
$gpParas  = array();
for ( $gi = 1; $gi <= 15; $gi++ ) {
	$gpParas[] = '<p>GeneratePress custom landing section paragraph ' . $gi . ' with full translation.</p>';
}
$GLOBALS['_evot_mock_post_meta'][ $gpPostId ] = array(
	'_generate-disable-headline' => 'true',
	'rank_math_title'            => '%title% %sep% %sitename%',
	'rank_math_description'      => '%excerpt%',
);
$gpPost = (object) array(
	'ID'           => $gpPostId,
	'post_title'   => 'Internal WP Admin Page Title Never Rendered',
	'post_content' => implode( '', $gpParas ),
);
$gpHtml = \EvolutionTranslate\DomExtractor::buildLocalPostHtml( $gpPost );
evot_assert( false === strpos( $gpHtml, 'Internal WP Admin Page Title Never Rendered' ), 'v1.1.0 hidden-title page omits synthetic <h1>' );
evot_assert( false === strpos( $gpHtml, '%title%' ) && false === strpos( $gpHtml, '%excerpt%' ), 'v1.1.0 unresolved Rank Math template variables are ignored' );
$gpDict = array();
foreach ( \EvolutionTranslate\DomExtractor::scanHtmlSegments( $gpHtml ) as $h => $seg ) {
	$gpDict[ $h ] = 'ES_' . $seg['source'];
}
file_put_contents( $snapDir . 'bundle-' . $gpPostId . '.php', "<?php\nreturn " . var_export( $gpDict, true ) . ";\n" );
$gpStatus = \EvolutionTranslate\DomExtractor::recalcPostCoverageLocal( $gpPost, array( 'es' ) );
evot_assert( 100.0 === (float) $gpStatus['es']['coverage_pct'] && 0 === (int) $gpStatus['es']['dirty_count'] && true === $gpStatus['es']['indexable'], 'v1.1.0 hidden-title page stays 100% instead of dropping to 93.8%' );

// Inline <h1> inside post_content also suppresses duplicate synthetic post_title <h1>.
$h1PostId = 782;
$h1Post   = (object) array(
	'ID'           => $h1PostId,
	'post_title'   => 'Unrendered Admin Title',
	'post_content' => '<h1>Hero Custom Heading</h1>' . implode( '', array_slice( $gpParas, 0, 14 ) ),
);
$h1Html = \EvolutionTranslate\DomExtractor::buildLocalPostHtml( $h1Post );
evot_assert( false === strpos( $h1Html, 'Unrendered Admin Title' ) && false !== strpos( $h1Html, 'Hero Custom Heading' ), 'v1.1.0 body with explicit <h1> suppresses synthetic post_title <h1>' );

// 20c. Self-healing email digest + invalid override rejection + duplicate suppression + zero plaintext API key leakage.
evot_assert( array() === \EvolutionTranslate\Options::notifyRecipients( 'typo-not-email' ), 'v1.1.0 invalid override email returns empty list (no silent admin_email fallback)' );
$badMailRes = \EvolutionTranslate\Notifier::sendTestEmail( 'typo-not-email' );
evot_assert( false === $badMailRes['ok'] && 0 === count( $GLOBALS['_evot_mock_mails'] ), 'v1.1.0 sendTestEmail rejects invalid override email without sending' );

\EvolutionTranslate\Options::patch( array( 'notify_mode' => 'debounce_30m', 'notify_email' => '' ) );
$emptyRes = \EvolutionTranslate\Notifier::dispatchPendingDigest( 'debounce_30m', false, array( 'pending_posts' => 0, 'pending_jobs' => 0, 'digest_hash' => sha1( 'empty' ), 'items' => array() ) );
evot_assert( false === $emptyRes['sent'] && 'queue_empty' === $emptyRes['reason'], 'v1.1.0 Notifier stays silent when local AI already drained the queue' );

$mockPending = array(
	'pending_posts' => 35,
	'pending_jobs'  => 70,
	'digest_hash'   => sha1( '201:es,fr|202:es,fr' ),
	'items'         => array(
		array( 'post_id' => 201, 'post_type' => 'post', 'title' => 'New Trade Fair Recap', 'url' => 'https://example.com/trade-fair/', 'reason' => 'publish', 'langs' => array( 'es', 'fr' ) ),
		array( 'post_id' => 202, 'post_type' => 'page', 'title' => '', 'url' => 'https://example.com/about/', 'reason' => 'modified', 'langs' => array( 'es', 'fr' ) ),
	),
);
$sentRes = \EvolutionTranslate\Notifier::dispatchPendingDigest( 'debounce_30m', false, $mockPending );
evot_assert( true === $sentRes['sent'] && 1 === count( $GLOBALS['_evot_mock_mails'] ), 'v1.1.0 Notifier sends consolidated HTML digest to admin_email fallback' );
$mailBody = (string) $GLOBALS['_evot_mock_mails'][0]['message'];
$apiSecret = (string) \EvolutionTranslate\Options::get( 'api_key', '' );
evot_assert( false !== strpos( $mailBody, 'New Trade Fair Recap' ) && false !== strpos( $mailBody, '/queue/pending' ), 'v1.1.0 digest email lists pending articles and incremental /queue/pending prompt' );
evot_assert( false !== strpos( $mailBody, 'Untitled #202' ), 'v1.1.0 digest email handles empty post title with Untitled #pid fallback' );
evot_assert( false !== strpos( $mailBody, '<code>/queue/pending</code>' ) && false === strpos( $mailBody, '`/queue/pending`' ), 'v1.1.0 digest email uses HTML <code> tag instead of markdown backticks' );
evot_assert( '' === $apiSecret || false === strpos( $mailBody, $apiSecret ), 'v1.1.0 digest email NEVER leaks plaintext X-EvolutionTranslate-Key' );
$dupRes = \EvolutionTranslate\Notifier::dispatchPendingDigest( 'debounce_30m', false, $mockPending );
evot_assert( false === $dupRes['sent'] && 'duplicate_digest' === $dupRes['reason'], 'v1.1.0 debounce digest deduplicates identical pending set within 24h' );

\EvolutionTranslate\Options::patch( array( 'notify_mode' => 'off' ) );
$offRes = \EvolutionTranslate\Notifier::dispatchPendingDigest( 'daily', false, $mockPending );
evot_assert( false === $offRes['sent'] && 'notify_disabled' === $offRes['reason'], 'v1.1.0 notify_mode=off cleanly suppresses emails' );

// 20d. WP Admin list O(1) "多语言状态" column + upgrade/uninstall/REST/QueueWorker wiring assertions.
$cols = \EvolutionTranslate\Admin::addPostListColumn( array( 'cb' => '', 'title' => 'Title', 'date' => 'Date' ) );
evot_assert( array_keys( $cols ) === array( 'cb', 'title', 'evot_i18n', 'date' ), 'v1.1.0 inserts evot_i18n column directly before date' );
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'fr' ) ) );
\EvolutionTranslate\BundleStore::updateCoverage( 'es', 888, 100.0 );
\EvolutionTranslate\BundleStore::updateCoverage( 'fr', 888, 100.0 );
ob_start();
\EvolutionTranslate\Admin::renderPostListColumn( 'evot_i18n', 888 );
$colReadyHtml = (string) ob_get_clean();
evot_assert( false !== strpos( $colReadyHtml, '2/2 完稿' ) && false !== strpos( $colReadyHtml, 'is-ok' ), 'v1.1.0 post column renders 2/2 完稿 badge when all langs pass gate' );

\EvolutionTranslate\BundleStore::updateCoverage( 'fr', 888, 40.0 );
ob_start();
\EvolutionTranslate\Admin::renderPostListColumn( 'evot_i18n', 888 );
$colWarnHtml = (string) ob_get_clean();
evot_assert( false !== strpos( $colWarnHtml, '1/2 待补翻' ) && false !== strpos( $colWarnHtml, 'is-warn' ), 'v1.1.0 post column renders 1/2 待补翻 badge when partially ready' );

$restSrc = (string) file_get_contents( EVOT_DIR . 'includes/Rest.php' );
evot_assert( false !== strpos( $restSrc, "'/queue/pending'" ) && false !== strpos( $restSrc, "'/notify/test'" ) && false !== strpos( $restSrc, "'purged_urls'" ), 'v1.1.0 Rest registers /queue/pending, /notify/test, and returns purged_urls' );
$qwSrc = (string) file_get_contents( EVOT_DIR . 'includes/QueueWorker.php' );
evot_assert( false !== strpos( $qwSrc, 'transition_post_status' ) && false !== strpos( $qwSrc, 'wp_trash_post' ) && false !== strpos( $qwSrc, 'before_delete_post' ), 'v1.1.0 QueueWorker registers unpublish/trash/delete cleanup hooks' );
$bootSrc = (string) file_get_contents( EVOT_DIR . 'evolution-translate.php' );
evot_assert( false !== strpos( $bootSrc, 'Notifier::syncSchedule()' ) && substr_count( $bootSrc, 'Notifier::syncSchedule()' ) >= 2, 'v1.1.0 Plugin::boot upgrade path schedules Notifier::syncSchedule()' );
$uninstSrc = (string) file_get_contents( EVOT_DIR . 'uninstall.php' );
evot_assert( false !== strpos( $uninstSrc, 'evot_notify_debounce' ) && false !== strpos( $uninstSrc, 'evot_notify_daily' ) && false !== strpos( $uninstSrc, 'evot_notify_state' ), 'v1.1.0 uninstall.php cleans up notify cron hooks and state option' );

// 20e. In-memory $wpdb + WP_REST integration tests: target_langs filtering, untruncated summary totals,
//      HTTP 400 on invalid test email, and partial push NOT draining wp_evot_queue.
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( string $type = 'mysql' ): string {
		return '2026-12-09 01:00:00';
	}
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action( string $hook, ...$args ): void {}
}
if ( ! function_exists( 'clean_post_cache' ) ) {
	function clean_post_cache( int $post_id ): void {}
}
if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {
		private $json;
		private $params;
		private $body;
		public function __construct( array $json = array(), array $params = array(), array $body = array() ) {
			$this->json   = $json;
			$this->params = $params;
			$this->body   = $body;
		}
		public function get_json_params(): array {
			return $this->json;
		}
		public function get_body_params(): array {
			return ! empty( $this->body ) ? $this->body : $this->json;
		}
		public function get_param( string $k ) {
			return $this->params[ $k ] ?? null;
		}
		public function get_header( string $k ): string {
			return '';
		}
	}
}
if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		private $data;
		private $status;
		public function __construct( $data = null, int $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}
		public function get_data() {
			return $this->data;
		}
		public function get_status(): int {
			return $this->status;
		}
	}
}

$mockDb = new class() {
	public $prefix   = 'wp_';
	public $posts    = 'wp_posts';
	public $queue    = array();
	public $segments = array();
	public $postsMap = array();
	private $nextId  = 1;

	public function prepare( string $query, ...$args ): array {
		return array( 'sql' => $query, 'args' => $args );
	}
	public function get_var( $q ) {
		$sql  = is_array( $q ) ? $q['sql'] : (string) $q;
		$args = is_array( $q ) ? $q['args'] : array();
		if ( false !== strpos( $sql, 'COUNT(DISTINCT q.post_id)' ) ) {
			$pids = array();
			foreach ( $this->queue as $r ) {
				$st = $this->postsMap[ $r['post_id'] ]['post_status'] ?? '';
				if ( in_array( $r['status'], array( 'pending', 'failed' ), true ) && 'publish' === $st && in_array( $r['lang'], $args, true ) ) {
					$pids[ $r['post_id'] ] = true;
				}
			}
			return count( $pids );
		}
		return 0;
	}
	public function get_row( $q, $output = ARRAY_A ) {
		$sql  = is_array( $q ) ? $q['sql'] : (string) $q;
		$args = is_array( $q ) ? $q['args'] : array();
		if ( false !== strpos( $sql, 'evot_segments' ) ) {
			foreach ( $this->segments as $s ) {
				if ( $s['lang'] === $args[0] && $s['seg_hash'] === $args[1] ) {
					return $s;
				}
			}
		}
		return null;
	}
	public function get_results( $q, $output = ARRAY_A ): array {
		$sql  = is_array( $q ) ? $q['sql'] : (string) $q;
		$args = is_array( $q ) ? $q['args'] : array();
		if ( false !== strpos( $sql, 'evot_queue' ) ) {
			$isProcessTick = false !== strpos( $sql, 'attempts < 3' );
			$limit         = $isProcessTick ? (int) array_pop( $args ) : 9999;
			$out           = array();
			foreach ( $this->queue as $idx => $r ) {
				$attempts = (int) ( $r['attempts'] ?? 0 );
				if ( $isProcessTick && $attempts >= 3 ) {
					continue;
				}
				if ( in_array( $r['status'], array( 'pending', 'failed' ), true ) && in_array( $r['lang'], $args, true ) ) {
					$p     = $this->postsMap[ $r['post_id'] ] ?? array();
					$out[] = array(
						'id'          => (int) ( $r['id'] ?? ( $idx + 1 ) ),
						'post_id'     => $r['post_id'],
						'lang'        => $r['lang'],
						'reason'      => $r['reason'],
						'status'      => $r['status'],
						'attempts'    => $attempts,
						'updated_at'  => $r['updated_at'],
						'post_status' => $p['post_status'] ?? null,
						'post_type'   => $p['post_type'] ?? null,
						'post_title'  => $p['post_title'] ?? null,
					);
					if ( count( $out ) >= $limit ) {
						break;
					}
				}
			}
			return $out;
		}
		if ( false !== strpos( $sql, 'evot_segments' ) ) {
			$out = array();
			foreach ( $this->segments as $s ) {
				if ( $s['lang'] !== $args[0] ) {
					continue;
				}
				if ( count( $args ) >= 2 && (int) $s['post_id'] !== (int) $args[1] ) {
					continue;
				}
				$out[] = array( 'seg_hash' => $s['seg_hash'], 'translated_text' => $s['translated_text'] );
			}
			return $out;
		}
		return array();
	}
	public function insert( string $tbl, array $data ): int {
		$data['id'] = $this->nextId++;
		if ( false !== strpos( $tbl, 'evot_segments' ) ) {
			$this->segments[] = $data;
		} elseif ( false !== strpos( $tbl, 'evot_queue' ) ) {
			$this->queue[] = $data;
		}
		return 1;
	}
	public function update( string $tbl, array $data, array $where ): int {
		$cnt = 0;
		if ( false !== strpos( $tbl, 'evot_segments' ) ) {
			foreach ( $this->segments as &$s ) {
				if ( (int) $s['id'] === (int) $where['id'] ) {
					$s = array_merge( $s, $data );
					++$cnt;
				}
			}
		} elseif ( false !== strpos( $tbl, 'evot_queue' ) ) {
			foreach ( $this->queue as $idx => &$qRow ) {
				$rowId = (int) ( $qRow['id'] ?? ( $idx + 1 ) );
				if ( $rowId === (int) $where['id'] ) {
					$qRow = array_merge( $qRow, $data );
					++$cnt;
				}
			}
		}
		return $cnt;
	}
	public function query( $q ): int {
		$sql  = is_array( $q ) ? $q['sql'] : (string) $q;
		$args = is_array( $q ) ? $q['args'] : array();
		$cnt  = 0;
		if ( false !== strpos( $sql, 'DELETE FROM wp_evot_queue' ) ) {
			$pid = (int) $args[0];
			foreach ( $this->queue as $k => $r ) {
				if ( (int) $r['post_id'] === $pid && in_array( $r['status'], array( 'pending', 'failed', 'processing' ), true ) ) {
					unset( $this->queue[ $k ] );
					++$cnt;
				}
			}
			return $cnt;
		}
		if ( false !== strpos( $sql, "UPDATE wp_evot_queue SET status = 'done'" ) ) {
			$pid  = (int) $args[1];
			$lang = (string) $args[2];
			foreach ( $this->queue as &$r ) {
				if ( (int) $r['post_id'] === $pid && $r['lang'] === $lang && in_array( $r['status'], array( 'pending', 'failed', 'processing' ), true ) ) {
					$r['status'] = 'done';
					++$cnt;
				}
			}
			return $cnt;
		}
		return 0;
	}
};

$GLOBALS['wpdb'] = $mockDb;
for ( $i = 901; $i <= 905; $i++ ) {
	$mockDb->postsMap[ $i ] = array( 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Post ' . $i );
	$mockDb->queue[]        = array( 'post_id' => $i, 'lang' => 'es', 'reason' => 'publish', 'status' => 'pending', 'updated_at' => '2026-12-09 01:00:00' );
	$mockDb->queue[]        = array( 'post_id' => $i, 'lang' => 'fr', 'reason' => 'publish', 'status' => 'pending', 'updated_at' => '2026-12-09 01:00:00' );
}
// Add an inactive language ('de') and a trashed/draft ghost post (906).
$mockDb->queue[]        = array( 'post_id' => 901, 'lang' => 'de', 'reason' => 'publish', 'status' => 'pending', 'updated_at' => '2026-12-09 01:00:00' );
$mockDb->postsMap[906]  = array( 'post_status' => 'draft', 'post_type' => 'post', 'post_title' => 'Ghost Draft' );
$mockDb->queue[]        = array( 'post_id' => 906, 'lang' => 'es', 'reason' => 'publish', 'status' => 'pending', 'updated_at' => '2026-12-09 01:00:00' );

\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'fr' ) ) );
evot_assert( 5 === \EvolutionTranslate\QueueWorker::countPendingPosts( true ), 'v1.1.0 countPendingPosts counts only active target_langs + published posts' );
$sumSmall = \EvolutionTranslate\QueueWorker::getPendingSummary( 2 );
$sumFull  = \EvolutionTranslate\QueueWorker::getPendingSummary( 100 );
evot_assert( 5 === (int) $sumSmall['pending_posts'] && 10 === (int) $sumSmall['pending_jobs'] && 2 === count( $sumSmall['items'] ), 'v1.1.0 getPendingSummary(2) preserves true totals while bounding items to limit' );
evot_assert( $sumSmall['digest_hash'] === $sumFull['digest_hash'], 'v1.1.0 digest_hash is identical regardless of $limit' );

// Empty target_langs returns 0 / empty cleanly.
\EvolutionTranslate\Options::patch( array( 'target_langs' => array() ) );
evot_assert( 0 === \EvolutionTranslate\QueueWorker::countPendingPosts( true ), 'v1.1.0 countPendingPosts returns 0 when target_langs is empty' );
$sumNoLangs = \EvolutionTranslate\QueueWorker::getPendingSummary( 10 );
evot_assert( 0 === (int) $sumNoLangs['pending_posts'] && empty( $sumNoLangs['items'] ), 'v1.1.0 getPendingSummary returns empty when target_langs is empty' );
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'fr' ) ) );

// REST POST /notify/test with invalid override email returns HTTP 400 (JSON & form-encoded body).
$badNotifyResp = \EvolutionTranslate\Rest::postNotifyTest( new WP_REST_Request( array( 'email' => 'typo-not-email' ) ) );
evot_assert( 400 === $badNotifyResp->get_status() && false === $badNotifyResp->get_data()['ok'], 'v1.1.0 POST /notify/test returns HTTP 400 on invalid JSON override email' );
$badNotifyForm = \EvolutionTranslate\Rest::postNotifyTest( new WP_REST_Request( array(), array(), array( 'email' => 'typo-form-email' ) ) );
evot_assert( 400 === $badNotifyForm->get_status() && false === $badNotifyForm->get_data()['ok'], 'v1.1.0 POST /notify/test returns HTTP 400 on invalid form-encoded override email' );

// REST POST /push with partial segments (1 of 4 -> 25% < 95%) must NOT drain queue row for post 901/es.
$partialHtml = '<!doctype html><html><body><h1>Partial Push Heading</h1><p>Segment Alpha</p><p>Segment Beta</p><p>Segment Gamma</p></body></html>';
$partialReq  = new WP_REST_Request(
	array(
		'lang'     => 'es',
		'post_id'  => 901,
		'status'   => 2,
		'raw_html' => $partialHtml,
		'segments' => array(
			array( 'source' => 'Partial Push Heading', 'translated' => 'Encabezado parcial', 'ctx' => 'body' ),
		),
	)
);
$partialResp = \EvolutionTranslate\Rest::postPush( $partialReq );
$partialCov  = $partialResp->get_data()['results'][0]['coverage'] ?? array();
evot_assert( 25.0 === (float) ( $partialCov['coverage_pct'] ?? 0 ) && false === (bool) ( $partialCov['indexable'] ?? true ), 'v1.1.0 partial push computes 25% non-indexable coverage' );
$row901EsStatus = '';
foreach ( $mockDb->queue as $qr ) {
	if ( 901 === (int) $qr['post_id'] && 'es' === $qr['lang'] ) {
		$row901EsStatus = $qr['status'];
	}
}
evot_assert( 'pending' === $row901EsStatus, 'v1.1.0 partial push leaves wp_evot_queue row pending (does NOT falsely drain queue)' );

// Completing the remaining 3 segments hits 100% and marks post 901/es done.
$completeReq  = new WP_REST_Request(
	array(
		'lang'     => 'es',
		'post_id'  => 901,
		'status'   => 2,
		'raw_html' => $partialHtml,
		'segments' => array(
			array( 'source' => 'Segment Alpha', 'translated' => 'Segmento Alfa', 'ctx' => 'body' ),
			array( 'source' => 'Segment Beta', 'translated' => 'Segmento Beta', 'ctx' => 'body' ),
			array( 'source' => 'Segment Gamma', 'translated' => 'Segmento Gamma', 'ctx' => 'body' ),
		),
	)
);
$completeResp = \EvolutionTranslate\Rest::postPush( $completeReq );
$completeCov  = $completeResp->get_data()['results'][0]['coverage'] ?? array();
evot_assert( 100.0 === (float) ( $completeCov['coverage_pct'] ?? 0 ) && true === (bool) ( $completeCov['indexable'] ?? false ), 'v1.1.0 full push reaches 100% indexable coverage' );
$row901EsStatus = '';
foreach ( $mockDb->queue as $qr ) {
	if ( 901 === (int) $qr['post_id'] && 'es' === $qr['lang'] ) {
		$row901EsStatus = $qr['status'];
	}
}
evot_assert( 'done' === $row901EsStatus, 'v1.1.0 completed push marks wp_evot_queue row done' );

// REST GET /batches self-heals queue rows ONLY when live extractBundle confirms total > 0 && dirty_count === 0.
$GLOBALS['_evot_mock_http_body'] = '';
if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( string $url, array $args = array() ): array {
		return array( 'code' => 200, 'body' => (string) $GLOBALS['_evot_mock_http_body'] );
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return false;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $resp ): int {
		return is_array( $resp ) ? (int) ( $resp['code'] ?? 200 ) : 0;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $resp ): string {
		return is_array( $resp ) ? (string) ( $resp['body'] ?? '' ) : '';
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( int $pid ) {
		return $GLOBALS['_evot_mock_post_objects'][ $pid ] ?? null;
	}
}

// 902/es has live HTML already 100% covered in bundle-902.php -> GET /batches marks 902/es done.
file_put_contents(
	$snapDir . 'bundle-902.php',
	"<?php\nreturn " . var_export(
		array(
			\EvolutionTranslate\BundleStore::hash( 'Clean Live Heading' )   => 'Encabezado limpio',
			\EvolutionTranslate\BundleStore::hash( 'Clean Live Paragraph' ) => 'Párrafo limpio',
		),
		true
	) . ";\n"
);
$GLOBALS['_evot_mock_http_body'] = '<!doctype html><html><body><h1>Clean Live Heading</h1><p>Clean Live Paragraph</p></body></html>';
\EvolutionTranslate\Rest::getBatches( new WP_REST_Request( array(), array( 'post_id' => 902, 'lang' => 'es', 'only_dirty' => '1' ) ) );
$row902EsStatus = '';
foreach ( $mockDb->queue as $qr ) {
	if ( 902 === (int) $qr['post_id'] && 'es' === $qr['lang'] ) {
		$row902EsStatus = $qr['status'];
	}
}
evot_assert( 'done' === $row902EsStatus, 'v1.1.0 GET /batches marks queue row done when live extractBundle confirms total>0 and dirty_count===0' );

// 903/es has empty/SKU-only live HTML (total === 0) -> GET /batches MUST NOT falsely mark 903/es done.
$GLOBALS['_evot_mock_http_body'] = '<!doctype html><html><body><h1>M2059</h1></body></html>';
\EvolutionTranslate\Rest::getBatches( new WP_REST_Request( array(), array( 'post_id' => 903, 'lang' => 'es', 'only_dirty' => '1' ) ) );
$row903EsStatus = '';
foreach ( $mockDb->queue as $qr ) {
	if ( 903 === (int) $qr['post_id'] && 'es' === $qr['lang'] ) {
		$row903EsStatus = $qr['status'];
	}
}
evot_assert( 'pending' === $row903EsStatus, 'v1.1.0 GET /batches does NOT falsely drain queue row when total===0' );

// 20f. DomExtractor::buildLocalPostHtml() isolation against crashing/mutating Gutenberg dynamic blocks + nested OB.
if ( ! function_exists( 'has_blocks' ) ) {
	function has_blocks( string $content ): bool {
		return false !== strpos( $content, '<!-- wp:' );
	}
}
if ( ! function_exists( 'do_blocks' ) ) {
	function do_blocks( string $content ): string {
		$GLOBALS['post'] = (object) array( 'ID' => 99999, 'post_title' => 'Corrupted Global' );
		ob_start();
		echo 'LEAKED_BLOCK_ECHO';
		throw new \RuntimeException( 'Simulated faulty dynamic block' );
	}
}
$savedPostSentinel = (object) array( 'ID' => 123, 'post_title' => 'Original Global' );
$GLOBALS['post']   = $savedPostSentinel;
$obBefore          = ob_get_level();
$faultyPost        = (object) array(
	'ID'           => 783,
	'post_title'   => 'Block Isolation Title',
	'post_content' => '<!-- wp:paragraph --><p>Safe paragraph surviving dynamic block crash.</p><!-- /wp:paragraph -->',
);
$isolatedHtml = \EvolutionTranslate\DomExtractor::buildLocalPostHtml( $faultyPost );
evot_assert( ob_get_level() === $obBefore, 'v1.1.0 buildLocalPostHtml drains nested output buffers on block exception' );
evot_assert( $GLOBALS['post'] === $savedPostSentinel, 'v1.1.0 buildLocalPostHtml restores mutated global $post after do_blocks' );
evot_assert( false !== strpos( $isolatedHtml, 'Safe paragraph surviving dynamic block crash.' ) && false === strpos( $isolatedHtml, 'LEAKED_BLOCK_ECHO' ), 'v1.1.0 buildLocalPostHtml falls back cleanly without leaking echoed block output' );

// 20g. QueueWorker::onSavePost() clears stale pending rows when an author reverts an edit back to 100% clean copy.
if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( int $pid ): bool { return false; }
}
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( int $pid ): bool { return false; }
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( int $pid, string $key, $val ): bool {
		$GLOBALS['_evot_mock_post_meta'][ $pid ][ $key ] = $val;
		return true;
	}
}
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es' ), 'auto_translate_posts' => 1, 'auto_translate_types' => array( 'post', 'page' ) ) );
$mockDb->queue = array(
	array( 'id' => 501, 'post_id' => $editedPostId, 'lang' => 'es', 'reason' => 'modified', 'status' => 'pending', 'attempts' => 0, 'updated_at' => '2026-12-09 01:00:00' ),
);
$mockDb->postsMap[ $editedPostId ] = array( 'post_status' => 'publish', 'post_type' => 'page', 'post_title' => $origPost->post_title );
$origPost->post_status             = 'publish';
$origPost->post_type               = 'page';
$GLOBALS['_evot_mock_post_meta'][ $editedPostId ]['_evot_content_hash'] = 'previous-dirty-edit-hash';
\EvolutionTranslate\QueueWorker::onSavePost( $editedPostId, $origPost, true );
evot_assert( 'done' === $mockDb->queue[0]['status'], 'v1.1.0 onSavePost clears stale pending queue row when reverted back to 100% translated copy' );

// 20h. Mode B QueueWorker::processTick() filters inactive target_langs AND does NOT mark incomplete LLM output done.
$GLOBALS['_evot_mock_post_objects'] = array(
	910 => (object) array( 'ID' => 910, 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Mode B Post' ),
);
$GLOBALS['_evot_mock_llm_payload']  = array();
if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( string $url, array $args = array() ): array {
		return array(
			'code' => 200,
			'body' => wp_json_encode(
				array(
					'choices' => array(
						array(
							'message' => array(
								'content' => wp_json_encode( $GLOBALS['_evot_mock_llm_payload'] ),
							),
						),
					),
				)
			),
		);
	}
}
$modeBHtml = '<!doctype html><html><body><h1>Mode B Title</h1><p>Mode B First</p><p>Mode B Second</p><p>Mode B Third</p></body></html>';
$GLOBALS['_evot_mock_http_body'] = $modeBHtml;
$modeBSegs = \EvolutionTranslate\DomExtractor::scanHtmlSegments( $modeBHtml );
$modeBHashes = array_keys( $modeBSegs );
$mockDb->postsMap[910] = array( 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Mode B Post' );
$mockDb->queue = array(
	array( 'id' => 601, 'post_id' => 910, 'lang' => 'de', 'reason' => 'publish', 'status' => 'pending', 'attempts' => 0, 'updated_at' => '2026-12-09 01:00:00' ),
	array( 'id' => 602, 'post_id' => 910, 'lang' => 'es', 'reason' => 'publish', 'status' => 'pending', 'attempts' => 0, 'updated_at' => '2026-12-09 01:00:01' ),
);
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es' ), 'llm_preset' => 'deepseek', 'llm_api_key' => 'evot-unit-mock-token-local' ) );
// Return only 1 of 4 segments -> 25% (<95%) must be marked failed, NOT done, and inactive 'de' row must be untouched.
$GLOBALS['_evot_mock_llm_payload'] = array( $modeBHashes[0] => 'Título Modo B' );
$tickPartial = \EvolutionTranslate\QueueWorker::processTick( 5 );
evot_assert( 0 === (int) $tickPartial['processed'], 'v1.1.0 Mode B processTick does not count incomplete LLM output as processed' );
evot_assert( 'pending' === $mockDb->queue[0]['status'], 'v1.1.0 Mode B processTick skips disabled language de (does not spend paid API calls)' );
evot_assert( 'failed' === $mockDb->queue[1]['status'] && false !== strpos( (string) ( $mockDb->queue[1]['last_error'] ?? '' ), 'Incomplete LLM translation' ), 'v1.1.0 Mode B processTick marks incomplete LLM output failed instead of falsely marking done' );

// Retry returns remaining 3 segments -> reaches 100% and marks 910/es done!
$GLOBALS['_evot_mock_llm_payload'] = array(
	$modeBHashes[1] => 'Modo B Primero',
	$modeBHashes[2] => 'Modo B Segundo',
	$modeBHashes[3] => 'Modo B Tercero',
);
$tickComplete = \EvolutionTranslate\QueueWorker::processTick( 5 );
evot_assert( 1 === (int) $tickComplete['processed'] && 'done' === $mockDb->queue[1]['status'], 'v1.1.0 Mode B processTick marks row done once full coverage passes gate' );
evot_assert( 'pending' === $mockDb->queue[0]['status'], 'v1.1.0 Mode B processTick still leaves disabled language de untouched' );
unset( $GLOBALS['wpdb'] );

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
