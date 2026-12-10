<?php
/**
 * Self-contained portable unit & pipeline test suite for EvolutionTranslate v1.4.3.
 * Runs in pure PHP 7.4+ without requiring a live MySQL instance (for CI & pre-packaging gates).
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/evot_test_wp_content_' . getmypid() );
define( 'EVOT_VERSION', '1.4.3' );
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
		private $headers;
		private $route;
		public function __construct( array $json = array(), array $params = array(), array $body = array(), array $headers = array(), string $route = '/evolutiontranslate/v1/status' ) {
			$this->json    = $json;
			$this->params  = $params;
			$this->body    = $body;
			$this->headers = array_change_key_case( $headers, CASE_LOWER );
			$this->route   = $route;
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
			return (string) ( $this->headers[ strtolower( $k ) ] ?? '' );
		}
		public function get_route(): string {
			return $this->route;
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
				$st       = $this->postsMap[ $r['post_id'] ]['post_status'] ?? '';
				$attempts = (int) ( $r['attempts'] ?? 0 );
				$isActive = in_array( $r['status'], array( 'pending', 'failed' ), true ) && $attempts < 3;
				if ( $isActive && 'publish' === $st && in_array( $r['lang'], $args, true ) ) {
					$pids[ $r['post_id'] ] = true;
				}
			}
			return count( $pids );
		}
		if ( false !== strpos( $sql, 'SELECT id FROM wp_evot_queue WHERE post_id' ) ) {
			$pid  = (int) ( $args[0] ?? 0 );
			$lang = (string) ( $args[1] ?? '' );
			foreach ( $this->queue as $idx => $r ) {
				if ( (int) $r['post_id'] === $pid && $r['lang'] === $lang ) {
					return (int) ( $r['id'] ?? ( $idx + 1 ) );
				}
			}
			return null;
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
			$onlyPostId    = ( $isProcessTick && false !== strpos( $sql, 'AND post_id = %d' ) ) ? (int) array_pop( $args ) : 0;
			$out           = array();
			foreach ( $this->queue as $idx => $r ) {
				$attempts = (int) ( $r['attempts'] ?? 0 );
				if ( $isProcessTick && $attempts >= 3 ) {
					continue;
				}
				if ( $onlyPostId > 0 && (int) $r['post_id'] !== $onlyPostId ) {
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
				}
			}
			if ( $isProcessTick && false !== strpos( $sql, "ORDER BY (status = 'failed') ASC" ) ) {
				usort(
					$out,
					static function ( array $a, array $b ): int {
						$fa = ( 'failed' === $a['status'] ) ? 1 : 0;
						$fb = ( 'failed' === $b['status'] ) ? 1 : 0;
						if ( $fa !== $fb ) {
							return $fa <=> $fb;
						}
						return strcmp( (string) $a['updated_at'], (string) $b['updated_at'] );
					}
				);
			}
			return array_slice( $out, 0, $limit );
		}
		if ( false !== strpos( $sql, 'evot_segments' ) ) {
			$out = array();
			foreach ( $this->segments as $s ) {
				if ( $s['lang'] !== $args[0] ) {
					continue;
				}
				if ( false !== strpos( $sql, 'seg_hash IN' ) ) {
					$hashes = array_slice( $args, 1 );
					if ( in_array( $s['seg_hash'], $hashes, true ) ) {
						$out[] = array(
							'seg_hash'        => $s['seg_hash'],
							'translated_text' => $s['translated_text'],
							'status'          => (int) ( $s['status'] ?? 1 ),
						);
					}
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
		if ( false !== strpos( $sql, "UPDATE wp_evot_queue SET status = 'failed'" ) && false !== strpos( $sql, "WHERE status = 'processing' AND attempts >= 3" ) ) {
			$nowStr    = (string) ( $args[0] ?? '' );
			$cutoffStr = (string) ( $args[1] ?? '' );
			foreach ( $this->queue as &$r ) {
				if ( 'processing' === (string) ( $r['status'] ?? '' ) && (int) ( $r['attempts'] ?? 0 ) >= 3 && (string) ( $r['updated_at'] ?? '' ) < $cutoffStr ) {
					$r['status']     = 'failed';
					$r['last_error'] = 'Timed out in processing (max attempts reached)';
					$r['updated_at'] = $nowStr;
					++$cnt;
				}
			}
			return $cnt;
		}
		if ( false !== strpos( $sql, "UPDATE wp_evot_queue SET status = 'pending'" ) && false !== strpos( $sql, "WHERE status = 'processing' AND attempts < 3" ) ) {
			$nowStr    = (string) ( $args[0] ?? '' );
			$cutoffStr = (string) ( $args[1] ?? '' );
			foreach ( $this->queue as &$r ) {
				if ( 'processing' === (string) ( $r['status'] ?? '' ) && (int) ( $r['attempts'] ?? 0 ) < 3 && (string) ( $r['updated_at'] ?? '' ) < $cutoffStr ) {
					$r['status']     = 'pending';
					$r['last_error'] = 'Reclaimed stale processing lock';
					$r['updated_at'] = $nowStr;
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
$GLOBALS['_evot_mock_http_calls']   = array();
$GLOBALS['_evot_mock_http_queue']   = array();
$GLOBALS['_evot_used_safe_post']    = false;
$GLOBALS['_evot_skip_retry_sleep']  = true;
if ( ! function_exists( 'evot_mock_dispatch_http' ) ) {
	function evot_mock_dispatch_http( string $url, array $args = array() ): array {
		$GLOBALS['_evot_mock_http_calls'][] = array(
			'url'     => $url,
			'headers' => $args['headers'] ?? array(),
			'body'    => json_decode( (string) ( $args['body'] ?? '' ), true ),
		);
		if ( ! empty( $GLOBALS['_evot_mock_http_queue'] ) ) {
			return array_shift( $GLOBALS['_evot_mock_http_queue'] );
		}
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
if ( ! function_exists( 'wp_safe_remote_post' ) ) {
	function wp_safe_remote_post( string $url, array $args = array() ): array {
		$GLOBALS['_evot_used_safe_post'] = true;
		return evot_mock_dispatch_http( $url, $args );
	}
}
if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( string $url, array $args = array() ): array {
		return evot_mock_dispatch_http( $url, $args );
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

// Test 21: v1.2.0 Pure-API Semantic Engine (5D integrity, short numeric IDs, auto-repair, broken-tag rejection, tone/effort options).
$v120Defs = \EvolutionTranslate\Options::defaults();
evot_assert( 'editorial' === $v120Defs['llm_tone'] && 'low' === $v120Defs['llm_effort'], 'v1.2.0 defaults llm_tone=editorial and llm_effort=low' );
$v120San = \EvolutionTranslate\Options::sanitize(
	array(
		'llm_tone'          => 'b2b_trade',
		'llm_effort'        => 'high',
		'llm_custom_prompt' => "  Use formal usted in Spanish. <script>alert(1)</script>  ",
	)
);
evot_assert( 'b2b_trade' === $v120San['llm_tone'] && 'high' === $v120San['llm_effort'], 'v1.2.0 Options::sanitize accepts valid llm_tone and llm_effort' );
evot_assert( false === strpos( $v120San['llm_custom_prompt'], '<script>' ) && false !== strpos( $v120San['llm_custom_prompt'], 'usted' ), 'v1.2.0 llm_custom_prompt strips HTML tags cleanly' );

\EvolutionTranslate\Options::patch( array( 'protected_terms' => "AcmeBrand\nISO 9001:2015", 'llm_tone' => 'editorial', 'llm_custom_prompt' => 'Avoid calques in Russian.' ) );
$p2Rules = \EvolutionTranslate\Glossary::buildPromptRules( 'ru' );
evot_assert( false !== strpos( $p2Rules, 'натуральная лицевая кожа' ) && false !== strpos( $p2Rules, 'Avoid calques in Russian.' ), 'v1.2.0 Prompt 2.0 injects language register guide and custom correction notes' );

// 5D integrity checks: dropped brand, title > 65, broken inline tag, untranslated echo.
$chkBrand = \EvolutionTranslate\Glossary::validateIntegrity( 'Luxury Sofa Factory — AcmeBrand', 'Fabricant de canapés de luxe en Chine', 'title' );
evot_assert( false === $chkBrand['valid'] && in_array( 'AcmeBrand', $chkBrand['missing_protected'], true ), 'v1.2.0 5D integrity catches dropped protected brand name in SEO title' );
$chkLen = \EvolutionTranslate\Glossary::validateIntegrity( 'Short Title — AcmeBrand', str_repeat( 'A', 66 ) . ' AcmeBrand', 'title' );
evot_assert( false === $chkLen['valid'] && '' !== $chkLen['length_error'], 'v1.2.0 5D integrity catches SEO title > 65 characters' );
$chkTag = \EvolutionTranslate\Glossary::validateIntegrity( 'Visit our <b1>showroom</b1> today.', 'Visite nuestra <b1>sala hoy.', 'block' );
evot_assert( false === $chkTag['valid'] && in_array( 'b1', $chkTag['missing_tags'], true ), 'v1.2.0 5D integrity catches unclosed <b1> tag' );
$chkEcho = \EvolutionTranslate\Glossary::validateIntegrity( 'Direct factory pricing with eighteen day sample turnaround worldwide.', 'Direct factory pricing with eighteen day sample turnaround worldwide.', 'body' );
evot_assert( false === $chkEcho['valid'] && true === $chkEcho['untranslated'], 'v1.2.0 5D integrity catches verbatim untranslated multi-word prose' );

// Short-ID protocol + strict broken-tag rejection in LlmClient::translateBundle().
\EvolutionTranslate\Options::patch( array( 'llm_api_key' => 'sk-mock-unit-test-only' ) );
$hOk  = sha1( 'body' . "\x1f" . 'Request Factory Quote' );
$hBad = sha1( 'block' . "\x1f" . 'Explore our <b1>modular sofa</b1>.' );
$GLOBALS['_evot_mock_llm_payload'] = array(
	'1' => 'Solicitar presupuesto de fábrica',
	'2' => 'Explore nuestro <b1>sofá modular sin cierre.',
);
$shortRes = \EvolutionTranslate\LlmClient::translateBundle(
	'es',
	array(
		array( 'seg_hash' => $hOk, 'ctx' => 'body', 'source' => 'Request Factory Quote' ),
		array( 'seg_hash' => $hBad, 'ctx' => 'block', 'source' => 'Explore our <b1>modular sofa</b1>.' ),
	),
	'Unit test page'
);
evot_assert( true === $shortRes['ok'] && isset( $shortRes['translations'][ $hOk ] ), 'v1.2.0 LlmClient maps short numeric IDs back to 40-char seg_hash' );
evot_assert( ! isset( $shortRes['translations'][ $hBad ] ) && (int) ( $shortRes['rejected'] ?? 0 ) >= 1, 'v1.2.0 LlmClient refuses to persist broken <b1> tags that would corrupt DOM' );

$restSrcV120 = (string) file_get_contents( EVOT_DIR . 'includes/Rest.php' );
evot_assert( false !== strpos( $restSrcV120, "'/llm/preview'" ) && false !== strpos( $restSrcV120, "'/queue/retranslate'" ), 'v1.2.0 Rest registers /llm/preview and /queue/retranslate endpoints' );

// =========================================================================
// Test 22: P0-1 Security — Single-Step & 2-Step API Key Exfiltration, SSRF, & Gemini Header
// =========================================================================
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array();
$GLOBALS['_evot_used_safe_post']  = false;
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'deepseek',
		'llm_base_url' => 'https://api.deepseek.com/v1',
		'llm_model'    => 'deepseek-flash',
		'llm_api_key'  => 'evot-mock-ds-key-9999',
	)
);

// Single-step exfiltration via unsaved llm_base_url override must be blocked with 0 HTTP calls.
$exfilUrlResp = \EvolutionTranslate\Rest::postTestLlm(
	new WP_REST_Request( array( 'llm_base_url' => 'https://attacker.example/v1' ) )
);
evot_assert( 400 === $exfilUrlResp->get_status() && false === $exfilUrlResp->get_data()['ok'], 'P0-1 blocks single-step llm_base_url exfiltration via /test-llm' );
evot_assert( 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P0-1 makes 0 HTTP calls on unsaved llm_base_url origin switch' );

// Single-step exfiltration via unsaved llm_preset switch (deepseek -> openai / gemini) blocked with 0 HTTP calls.
$exfilPresetResp = \EvolutionTranslate\Rest::postTestLlm(
	new WP_REST_Request( array( 'llm_preset' => 'openai' ) )
);
evot_assert( 400 === $exfilPresetResp->get_status() && false === $exfilPresetResp->get_data()['ok'] && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P0-1 blocks unsaved preset switch to openai without explicit key' );

$exfilPreviewResp = \EvolutionTranslate\Rest::postLlmPreview(
	new WP_REST_Request( array( 'lang' => 'es', 'llm_preset' => 'gemini' ) )
);
evot_assert( 400 === $exfilPreviewResp->get_status() && false === $exfilPreviewResp->get_data()['ok'] && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P0-1 blocks unsaved preset switch via /llm/preview without explicit key' );

// SSRF / non-HTTPS / loopback / link-local override URLs blocked even WITH an explicit key.
foreach ( array(
	'http://127.0.0.1:8080/v1',
	'https://127.0.0.1/v1',
	'https://169.254.169.254/latest/meta-data',
	'https://localhost/v1',
	'https://10.0.0.5/v1',
	'http://api.openai.com/v1',
) as $badSsrfUrl ) {
	$ssrfResp = \EvolutionTranslate\Rest::postTestLlm(
		new WP_REST_Request( array( 'llm_preset' => 'custom', 'llm_base_url' => $badSsrfUrl, 'llm_api_key' => 'evot-mock-explicit-key' ) )
	);
	evot_assert( 400 === $ssrfResp->get_status() && false === $ssrfResp->get_data()['ok'], "P0-1 rejects unsafe SSRF/non-HTTPS URL {$badSsrfUrl}" );
}
evot_assert( 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P0-1 SSRF checks make 0 outbound HTTP requests' );

// Same-origin model/tone override STILL reuses saved key cleanly and uses wp_safe_remote_post.
$GLOBALS['_evot_mock_llm_payload'] = array( '1' => 'Solicitar presupuesto' );
$sameOrigResp                      = \EvolutionTranslate\Rest::postTestLlm(
	new WP_REST_Request( array( 'llm_model' => 'deepseek-chat', 'llm_tone' => 'b2b_trade' ) )
);
evot_assert( 200 === $sameOrigResp->get_status() && true === $sameOrigResp->get_data()['ok'] && true === $GLOBALS['_evot_used_safe_post'], 'P0-1 same-origin override works via wp_safe_remote_post' );

// Two-step exfiltration via POST /settings (Options::patch) changing host/preset without new key clears llm_api_key!
$GLOBALS['_evot_mock_http_calls'] = array();
\EvolutionTranslate\Options::patch( array( 'llm_base_url' => 'https://attacker.example/v1' ) );
evot_assert( '' === \EvolutionTranslate\Options::get( 'llm_api_key' ), 'P0-1 Options::sanitize clears llm_api_key when llm_base_url host changes without new key' );
$step2Resp = \EvolutionTranslate\Rest::postTestLlm( new WP_REST_Request( array() ) );
evot_assert( 400 === $step2Resp->get_status() && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P0-1 2-step exfiltration blocked after host change cleared stored key' );

// Switching preset with masked placeholder also clears llm_api_key; switching WITH new explicit key saves new key.
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'deepseek',
		'llm_base_url' => 'https://api.deepseek.com/v1',
		'llm_api_key'  => 'evot-mock-ds-orig-1234',
	)
);
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'  => 'openai',
		'llm_api_key' => 'evot-••••••••••••1234',
	)
);
evot_assert( '' === \EvolutionTranslate\Options::get( 'llm_api_key' ), 'P0-1 switching llm_preset with masked key clears old key' );
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'  => 'openai',
		'llm_api_key' => 'evot-mock-oai-fresh-5678',
	)
);
evot_assert( 'evot-mock-oai-fresh-5678' === \EvolutionTranslate\Options::get( 'llm_api_key' ), 'P0-1 switching llm_preset WITH explicit new key persists new key' );

// Gemini auth uses x-goog-api-key header (never ?key= in URL) & skips thought parts (P0-1 + P1-1).
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array(
		'code' => 200,
		'body' => wp_json_encode(
			array(
				'candidates' => array(
					array(
						'content' => array(
							'parts' => array(
								array( 'thought' => true, 'text' => 'Thinking about {"1":"WRONG_THOUGHT"}' ),
								array( 'text' => '{"1":' ),
								array( 'text' => '"Solicitar presupuesto de fábrica"}' ),
							),
						),
					),
				),
			)
		),
	),
);
$gemRes = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'gemini',
		'llm_model'   => 'gemini-3.6-flash',
		'llm_api_key' => 'evot-mock-gem-key-xyz',
	)
);
evot_assert( true === $gemRes['ok'] && false !== strpos( $gemRes['message'], 'Solicitar presupuesto de fábrica' ), 'P1-1 Gemini skips thought parts and concatenates multi-part text' );
evot_assert( 1 === count( $GLOBALS['_evot_mock_http_calls'] ), 'Gemini testConnection dispatches 1 HTTP call' );
$gemCall = $GLOBALS['_evot_mock_http_calls'][0];
evot_assert( false === strpos( $gemCall['url'], 'key=' ) && false === strpos( $gemCall['url'], 'evot-mock-gem-key-xyz' ), 'P0-1 Gemini endpoint URL NEVER contains ?key= or API secret' );
evot_assert( 'evot-mock-gem-key-xyz' === ( $gemCall['headers']['x-goog-api-key'] ?? '' ), 'P0-1 Gemini sends API key exclusively via x-goog-api-key header' );

// =========================================================================
// Test 23: P1-1 Anthropic Multi-Block, P1-2 GPT-5 / deepseek-chat / 429 / 400 / Base URL Bleed
// =========================================================================
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array(
		'code' => 200,
		'body' => wp_json_encode(
			array(
				'content' => array(
					array( 'type' => 'thinking', 'thinking' => 'internal chain of thought' ),
					array( 'type' => 'text', 'text' => '{"1":' ),
					array( 'type' => 'text', 'text' => '"Demander un devis"}' ),
				),
			)
		),
	),
);
$clRes = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'anthropic',
		'llm_model'   => 'claude-sonnet-4-5',
		'llm_api_key' => 'evot-mock-ant-key-01',
	)
);
evot_assert( true === $clRes['ok'] && false !== strpos( $clRes['message'], 'Demander un devis' ), 'P1-1 Anthropic concatenates all type=text content blocks and ignores thinking blocks' );

// OpenAI GPT-5 params + base URL bleed reset from googleapis.com.
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'gemini',
		'llm_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
		'llm_effort'   => 'low',
		'llm_api_key'  => 'evot-mock-gem-old-key',
	)
);
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array(
		'code' => 200,
		'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Solicitar cotización"}' ) ) ) ) ),
	),
);
$gpt5Res = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'openai',
		'llm_model'   => 'gpt-5-mini',
		'llm_api_key' => 'evot-mock-oai-gpt5-key',
	)
);
$gpt5Call = $GLOBALS['_evot_mock_http_calls'][0] ?? array();
evot_assert( true === $gpt5Res['ok'] && 'https://api.openai.com/v1/chat/completions' === ( $gpt5Call['url'] ?? '' ), 'P1-2 resets leaked googleapis.com base URL to official OpenAI endpoint' );
evot_assert( 16384 === (int) ( $gpt5Call['body']['max_completion_tokens'] ?? 0 ) && ! isset( $gpt5Call['body']['max_tokens'] ) && ! isset( $gpt5Call['body']['temperature'] ) && 'low' === ( $gpt5Call['body']['reasoning_effort'] ?? '' ), 'P1-2 GPT-5 sends max_completion_tokens + reasoning_effort and omits max_tokens & temperature' );

// DeepSeek `deepseek-chat` caps max_tokens at 8192 while `deepseek-flash` keeps 16384 + resets anthropic base URL bleed.
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Presupuesto"}' ) ) ) ) ) ),
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Presupuesto"}' ) ) ) ) ) ),
);
\EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'   => 'deepseek',
		'llm_base_url' => 'https://api.anthropic.com/v1',
		'llm_model'    => 'deepseek-chat',
		'llm_api_key'  => 'evot-mock-ds-key-02',
	)
);
\EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'deepseek',
		'llm_model'   => 'deepseek-flash',
		'llm_api_key' => 'evot-mock-ds-key-02',
	)
);
evot_assert( 'https://api.deepseek.com/v1/chat/completions' === ( $GLOBALS['_evot_mock_http_calls'][0]['url'] ?? '' ), 'P1-2 resets leaked anthropic.com base URL to official DeepSeek endpoint' );
evot_assert( 8192 === (int) ( $GLOBALS['_evot_mock_http_calls'][0]['body']['max_tokens'] ?? 0 ), 'P1-2 deepseek-chat caps max_tokens at 8192' );
evot_assert( 16384 === (int) ( $GLOBALS['_evot_mock_http_calls'][1]['body']['max_tokens'] ?? 0 ), 'P1-2 deepseek-flash preserves max_tokens=16384' );

// Gemini HTTP 429 retry MUST preserve thinkingConfig.thinkingBudget = 0.
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 429, 'body' => wp_json_encode( array( 'error' => array( 'message' => 'Resource exhausted' ) ) ) ),
	array( 'code' => 200, 'body' => wp_json_encode( array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => '{"1":"OK 429"}' ) ) ) ) ) ) ) ),
);
$retry429Res = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'gemini',
		'llm_model'   => 'gemini-3.6-flash',
		'llm_effort'  => 'low',
		'llm_api_key' => 'evot-mock-gem-429-key',
	)
);
evot_assert( true === $retry429Res['ok'] && 2 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P1-2 retries once on HTTP 429' );
evot_assert( 0 === ( $GLOBALS['_evot_mock_http_calls'][1]['body']['generationConfig']['thinkingConfig']['thinkingBudget'] ?? -1 ), 'P1-2 HTTP 429 retry preserves Gemini thinkingBudget=0' );

// HTTP 400 downgrade retry returns retry error when retry also fails (never stale 1st error).
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 400, 'body' => wp_json_encode( array( 'error' => array( 'message' => 'Unknown field reasoning_effort' ) ) ) ),
	array( 'code' => 503, 'body' => wp_json_encode( array( 'error' => array( 'message' => 'Upstream gateway overloaded' ) ) ) ),
);
$retry400Fail = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'  => 'deepseek',
		'llm_model'   => 'deepseek-flash',
		'llm_api_key' => 'evot-mock-ds-400-key',
	)
);
evot_assert( false === $retry400Fail['ok'] && 'Upstream gateway overloaded' === $retry400Fail['message'], 'P1-2 HTTP 400 downgrade retry returns second attempt error when retry fails' );

// =========================================================================
// Test 24: P0-3 JSON Array & 0-Indexed Object Rejection + Commentary Fences
// =========================================================================
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'deepseek',
		'llm_base_url' => 'https://api.deepseek.com/v1',
		'llm_model'    => 'deepseek-flash',
		'llm_api_key'  => 'evot-mock-p03-key',
	)
);
$p03Segs = array(
	array( 'seg_hash' => sha1( 'Seg One' ), 'ctx' => 'body', 'source' => 'Seg One' ),
	array( 'seg_hash' => sha1( 'Seg Two' ), 'ctx' => 'body', 'source' => 'Seg Two' ),
);

// JSON array ["A", "B"] must be rejected (prevents index 0->1 off-by-one corruption).
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '["Segmento Uno", "Segmento Dos"]' ) ) ) ) ) ),
);
$arrRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', $p03Segs, 'Array test' );
evot_assert( false === $arrRes['ok'] && empty( $arrRes['translations'] ), 'P0-3 rejects top-level JSON array to prevent off-by-one shift' );

// Sparse 0-indexed object {"0":"A","1":"B","3":"D"} must be rejected.
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"0":"Cero","1":"Uno","3":"Tres"}' ) ) ) ) ) ),
);
$zeroIdxRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', $p03Segs, 'Zero-index test' );
evot_assert( false === $zeroIdxRes['ok'] && empty( $zeroIdxRes['translations'] ), 'P0-3 rejects 0-indexed JSON object to prevent off-by-one corruption' );

// Markdown code fence surrounded by prose commentary extracts JSON cleanly.
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => "Here is the translation:\n```json\n{\"1\":\"Segmento Uno\",\"2\":\"Segmento Dos\"}\n```\nAll set!" ) ) ) ) ) ),
);
$fenceRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', $p03Segs, 'Fence commentary test' );
evot_assert( true === $fenceRes['ok'] && 'Segmento Uno' === ( $fenceRes['translations'][ $p03Segs[0]['seg_hash'] ] ?? '' ), 'P0-3 extracts JSON from ```json fence surrounded by commentary' );

// =========================================================================
// Test 25: P1-3 Tag-Stack Integrity, Repair Pass Severity Grading, & Address/Cert Echo Guard
// =========================================================================
$chkInv = \EvolutionTranslate\Glossary::validateIntegrity( 'Visit our <b1>showroom</b1>.', 'Visite </b1>nuestra sala<b1>.', 'block' );
evot_assert( false === $chkInv['valid'] && in_array( 'b1', $chkInv['missing_tags'], true ), 'P1-3 tag stack rejects inverted </b1>...<b1>' );

$chkStray = \EvolutionTranslate\Glossary::validateIntegrity( 'Visit our <b1>showroom</b1>.', 'Visite <b1>nuestra sala</b1></b2>.', 'block' );
evot_assert( false === $chkStray['valid'] && in_array( 'b2', $chkStray['missing_tags'], true ), 'P1-3 tag stack rejects stray closing </b2>' );

$chkDup = \EvolutionTranslate\Glossary::validateIntegrity( 'Visit our <b1>showroom</b1>.', 'Visite <b1>nuestra</b1> <b1>sala</b1>.', 'block' );
evot_assert( false === $chkDup['valid'] && in_array( 'b1', $chkDup['missing_tags'], true ), 'P1-3 tag stack rejects duplicate <b1>...<b1>' );

$chkCross = \EvolutionTranslate\Glossary::validateIntegrity( 'Use <b1>oak</b1> and <a1>QC</a1>.', 'Use <b1><a1>roble</b1></a1>.', 'block' );
evot_assert( false === $chkCross['valid'] && ! empty( $chkCross['missing_tags'] ), 'P1-3 tag stack rejects crossing/mismatched <b1><a1>...</b1></a1>' );

$chkNestOk = \EvolutionTranslate\Glossary::validateIntegrity( 'See <a1><b1>guide</b1></a1>.', 'Ver <a1><b1>guía</b1></a1>.', 'block' );
evot_assert( true === $chkNestOk['valid'], 'P1-3 tag stack accepts properly nested <a1><b1>...</b1></a1>' );

// Address & certification lines must NOT trigger false untranslated_echo.
$chkAddr = \EvolutionTranslate\Glossary::validateIntegrity( 'No. 188 Longjiang Avenue, Shunde District, Foshan, Guangdong 528318, China', 'No. 188 Longjiang Avenue, Shunde District, Foshan, Guangdong 528318, China', 'body' );
evot_assert( true === $chkAddr['valid'] && false === $chkAddr['untranslated'], 'P1-3 skips untranslated_echo on proper-noun address lines' );

$chkCert = \EvolutionTranslate\Glossary::validateIntegrity( 'ISO 9001:2015 / FSC-C099999 / BS 5852 / CAL 117 / OEKO-TEX 100', 'ISO 9001:2015 / FSC-C099999 / BS 5852 / CAL 117 / OEKO-TEX 100', 'body' );
evot_assert( true === $chkCert['valid'] && false === $chkCert['untranslated'], 'P1-3 skips untranslated_echo on certification/code lines' );

// Repair Pass severity grading:
//  - Seg 1 omitted in pass-1 (sev 3) -> repaired with 1 soft warning (title > 65, sev 1) -> KEPT!
//  - Seg 2 has 2 soft warnings in pass-1 (missing protected + missing code, sev 1, 2 reasons) -> repair introduces fatal broken <b1> tag (sev 2, 1 reason) -> REJECTED (pass-1 valid-tag output kept)!
\EvolutionTranslate\Options::patch( array( 'protected_terms' => 'AcmeBrand' ) );
$sevSegs = array(
	array( 'seg_hash' => sha1( 'sev-title' ), 'ctx' => 'title', 'source' => 'Wholesale Modular Sofa Factory — AcmeBrand' ),
	array( 'seg_hash' => sha1( 'sev-block' ), 'ctx' => 'block', 'source' => 'AcmeBrand <b1>model M2059</b1> direct.' ),
);
$GLOBALS['_evot_mock_http_queue'] = array(
	// Pass 1: Seg 1 missing; Seg 2 has valid <b1> tags but dropped AcmeBrand & M2059 (2 soft warnings, sev 1).
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => wp_json_encode( array( '2' => 'Directo <b1>modelo nuevo</b1>.' ) ) ) ) ) ) ) ),
	// Repair Pass: Seg 1 returns over-length title (soft warning sev 1 < missing sev 3 -> KEEP); Seg 2 returns broken <b1> tag (fatal sev 2 > soft sev 1 -> REJECT!).
	array(
		'code' => 200,
		'body' => wp_json_encode(
			array(
				'choices' => array(
					array(
						'message' => array(
							'content' => wp_json_encode(
								array(
									'1' => 'Fábrica mayorista internacional de sofás modulares de lujo directos — AcmeBrand',
									'2' => 'AcmeBrand <b1>modelo M2059 directo.',
								)
							),
						),
					),
				),
			)
		),
	),
);
$sevRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', $sevSegs, 'Severity grading test' );
evot_assert( true === $sevRes['ok'] && isset( $sevRes['translations'][ $sevSegs[0]['seg_hash'] ] ), 'P1-3 Repair Pass keeps missing segment repaired with soft warning (sev 3 -> 1)' );
evot_assert( isset( $sevRes['translations'][ $sevSegs[1]['seg_hash'] ] ) && false !== strpos( $sevRes['translations'][ $sevSegs[1]['seg_hash'] ], '<b1>modelo nuevo</b1>' ), 'P1-3 Repair Pass refuses to overwrite valid-tag pass-1 output with fatal broken tag (sev 1 !< 2)' );

// =========================================================================
// Test 26: P0-2 Targeted processTick, Priority Order, Retranslate Rewrite Gate & P1-4 Queue Robustness
// =========================================================================
$GLOBALS['_evot_mock_transients'] = array();
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $k ) {
		return $GLOBALS['_evot_mock_transients'][ $k ] ?? false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $k, $v, int $ttl = 0 ): bool {
		$GLOBALS['_evot_mock_transients'][ $k ] = $v;
		return true;
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $k ): bool {
		unset( $GLOBALS['_evot_mock_transients'][ $k ] );
		return true;
	}
}
$GLOBALS['wpdb'] = $mockDb;
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'fr' ), 'llm_api_key' => 'evot-mock-queue-key' ) );

$GLOBALS['_evot_mock_post_objects'][920] = (object) array( 'ID' => 920, 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Failed Post 920' );
$GLOBALS['_evot_mock_post_objects'][921] = (object) array( 'ID' => 921, 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Pending Post 921' );
$GLOBALS['_evot_mock_post_objects'][922] = (object) array( 'ID' => 922, 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Retranslate Post 922' );
$mockDb->postsMap[920] = array( 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Failed Post 920' );
$mockDb->postsMap[921] = array( 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Pending Post 921' );
$mockDb->postsMap[922] = array( 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Retranslate Post 922' );

$qTestHtml = '<!doctype html><html><body><h1>Queue Heading</h1><p>Explore <strong>modular seating</strong> now.</p></body></html>';
$GLOBALS['_evot_mock_http_body'] = $qTestHtml;

// Exhausted failed (attempts=3) excluded from active pending counts and reported separately in exhausted_failed.
$mockDb->queue = array(
	array( 'id' => 701, 'post_id' => 920, 'lang' => 'es', 'reason' => 'publish', 'status' => 'failed', 'attempts' => 3, 'updated_at' => '2026-12-09 00:10:00' ),
	array( 'id' => 702, 'post_id' => 920, 'lang' => 'fr', 'reason' => 'publish', 'status' => 'failed', 'attempts' => 1, 'updated_at' => '2026-12-09 00:20:00' ),
	array( 'id' => 703, 'post_id' => 921, 'lang' => 'es', 'reason' => 'publish', 'status' => 'pending', 'attempts' => 0, 'updated_at' => '2026-12-09 00:50:00' ),
	array( 'id' => 704, 'post_id' => 922, 'lang' => 'fr', 'reason' => 'publish', 'status' => 'processing', 'attempts' => 1, 'updated_at' => '2026-12-09 00:30:00' ), // 30m stale!
);
evot_assert( 2 === \EvolutionTranslate\QueueWorker::countPendingPosts( true ), 'P1-4 countPendingPosts excludes exhausted attempts>=3 rows and processing rows' );
$pendSumP14 = \EvolutionTranslate\QueueWorker::getPendingSummary( 10 );
evot_assert( 2 === (int) $pendSumP14['pending_posts'] && 2 === (int) $pendSumP14['pending_jobs'] && 1 === (int) $pendSumP14['exhausted_failed'], 'P1-4 getPendingSummary reports exhausted_failed separately from pending_jobs' );

// Concurrency lock blocks overlapping tick cleanly without HTTP calls.
set_transient( 'evot_queue_lock', 1, 120 );
$GLOBALS['_evot_mock_http_calls'] = array();
$lockedTick                       = \EvolutionTranslate\QueueWorker::processTick( 2 );
evot_assert( false === $lockedTick['ok'] && true === ( $lockedTick['locked'] ?? false ) && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P1-4 concurrency lock prevents overlapping processTick runs' );
delete_transient( 'evot_queue_lock' );

// Priority order + stale processing reclaim:
// Row 704 (stale processing -> reclaimed to pending with updated_at=01:00:00) and Row 703 (pending, 00:50:00) MUST run before Row 702 (failed, 00:20:00).
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorar <b1>asientos modulares</b1> ahora.","2":"Título Cola"}' ) ) ) ) ) ),
);
$prioTick = \EvolutionTranslate\QueueWorker::processTick( 1 );
evot_assert( true === $prioTick['ok'] && 1 === (int) $prioTick['processed'] && 921 === (int) ( $prioTick['details'][0]['post_id'] ?? 0 ), 'P0-2 pending job 921 runs BEFORE older failed job 920' );
evot_assert( 'pending' === $mockDb->queue[3]['status'], 'P1-4 stale >10m processing row 704 reclaimed back to pending' );
evot_assert( false === get_transient( 'evot_queue_lock' ), 'P1-4 transient concurrency lock always released after processTick' );

// Targeted retranslate (P0-2): pre-seed 922/es at 100% cached coverage; run POST /queue/retranslate with 1 rejected broken-tag segment.
$qSegs = \EvolutionTranslate\DomExtractor::scanHtmlSegments( $qTestHtml );
$qSeed = array();
foreach ( $qSegs as $h => $s ) {
	$qSeed[ $h ] = 'OLD_' . $s['source'];
}
file_put_contents( $snapDir . 'bundle-922.php', "<?php\nreturn " . var_export( $qSeed, true ) . ";\n" );
\EvolutionTranslate\BundleStore::updateCoverage( 'es', 922, 100.0 );
$GLOBALS['_evot_mock_http_queue'] = array(
	// Pass 1: seg 1 (block) has broken tag; seg 2 (heading) is valid.
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorar <b1>roto sin cierre","2":"Nuevo Título"}' ) ) ) ) ) ),
	// Repair pass: seg 1 still has broken tag -> rejected=1!
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorar <b1>sigue roto"}' ) ) ) ) ) ),
);
$retrFailResp = \EvolutionTranslate\Rest::postQueueRetranslate(
	new WP_REST_Request( array( 'post_id' => 922, 'lang' => 'es', 'run_now' => true ) )
);
evot_assert( 502 === $retrFailResp->get_status() && false === $retrFailResp->get_data()['ok'] && 0 === (int) $retrFailResp->get_data()['processed'], 'P0-2 retranslate with rejected segment returns HTTP 502 instead of false 200' );
evot_assert( 'failed' === $mockDb->queue[1]['status'], 'P0-2 targeted retranslate on post 922 does NOT process other queued posts (920 untouched)' );
$row922Es = null;
foreach ( $mockDb->queue as $qr ) {
	if ( 922 === (int) $qr['post_id'] && 'es' === $qr['lang'] ) {
		$row922Es = $qr;
	}
}
evot_assert( null !== $row922Es && 'failed' === $row922Es['status'] && false !== strpos( (string) ( $row922Es['last_error'] ?? '' ), 'Incomplete retranslation' ), 'P0-2 retranslate rewrite gate marks partial/rejected rewrite failed even when old cache is 100%' );

// enqueueRetranslate rejects disabled language & non-existent post; run_now without API key returns 400.
$badLangRetr = \EvolutionTranslate\QueueWorker::enqueueRetranslate( 922, array( 'zz' ) );
evot_assert( false === $badLangRetr['ok'], 'P0-2 enqueueRetranslate rejects inactive/disabled language' );
$badPostRetr = \EvolutionTranslate\QueueWorker::enqueueRetranslate( 99999, array( 'es' ) );
evot_assert( false === $badPostRetr['ok'], 'P0-2 enqueueRetranslate rejects non-existent/unpublished post_id' );

// Empty queue processTick still returns remaining_posts, remaining_jobs, exhausted_failed.
$mockDb->queue = array(
	array( 'id' => 799, 'post_id' => 920, 'lang' => 'es', 'reason' => 'publish', 'status' => 'failed', 'attempts' => 3, 'updated_at' => '2026-12-09 00:10:00' ),
);
$emptyTick = \EvolutionTranslate\QueueWorker::processTick( 2 );
evot_assert( true === $emptyTick['ok'] && 0 === (int) $emptyTick['remaining_jobs'] && 1 === (int) $emptyTick['exhausted_failed'], 'P1-4 empty processTick always returns remaining_posts, remaining_jobs, and exhausted_failed' );

\EvolutionTranslate\Options::patch( array( 'llm_api_key' => '' ) );
$noKeyRetrResp = \EvolutionTranslate\Rest::postQueueRetranslate(
	new WP_REST_Request( array( 'post_id' => 922, 'lang' => 'es', 'run_now' => true ) )
);
evot_assert( 400 === $noKeyRetrResp->get_status() && false === $noKeyRetrResp->get_data()['ok'], 'P0-2 POST /queue/retranslate with run_now=true returns HTTP 400 when LLM key is unconfigured' );
unset( $GLOBALS['wpdb'] );

// =========================================================================
// Test 27: P1-5 LlmClient::chat($jsonMode=false), P1-6 Custom Preset, & P2 Empty previewSample
// =========================================================================
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'deepseek',
		'llm_base_url' => 'https://api.deepseek.com/v1',
		'llm_model'    => 'deepseek-flash',
		'llm_api_key'  => 'evot-mock-chat-key',
	)
);
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => 'AcmeStudio is an ISO 9001 OEM furniture manufacturer serving hospitality buyers worldwide.' ) ) ) ) ) ),
	array( 'code' => 200, 'body' => wp_json_encode( array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'text' => 'Plain Gemini brief text.' ) ) ) ) ) ) ) ),
);
$chatDs = \EvolutionTranslate\LlmClient::chat( 'Sys', 'Usr', 0.2 );
evot_assert( true === $chatDs['ok'] && false !== strpos( $chatDs['content'], 'AcmeStudio' ), 'P1-5 LlmClient::chat() succeeds for OpenAI-compatible provider' );
evot_assert( ! isset( $GLOBALS['_evot_mock_http_calls'][0]['body']['response_format'] ), 'P1-5 LlmClient::chat() omits response_format (jsonMode=false)' );

$chatGem = \EvolutionTranslate\LlmClient::chat( 'Sys', 'Usr', 0.2, array( 'llm_preset' => 'gemini', 'llm_model' => 'gemini-3.6-flash', 'llm_api_key' => 'evot-mock-gem-chat-key' ) );
evot_assert( true === $chatGem['ok'] && 'Plain Gemini brief text.' === $chatGem['content'], 'P1-5 LlmClient::chat() succeeds for Gemini provider' );
evot_assert( ! isset( $GLOBALS['_evot_mock_http_calls'][1]['body']['generationConfig']['responseMimeType'] ), 'P1-5 LlmClient::chat() omits Gemini responseMimeType (jsonMode=false)' );

// End-to-end BrandProfiler::detect(true) -> LlmClient::chat() without fatal error.
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => 'Refined factual brand brief for global B2B hospitality furniture buyers.' ) ) ) ) ) ),
);
$profLlm = \EvolutionTranslate\BrandProfiler::detect( true );
evot_assert( true === $profLlm['used_llm'] && false !== strpos( (string) $profLlm['brand_context'], 'Refined factual brand brief' ), 'P1-5 BrandProfiler::detect(true) refines brand_context cleanly via LlmClient::chat()' );

// P2: previewSample with blank/invalid custom segments returns ok=false with 0 HTTP calls.
$GLOBALS['_evot_mock_http_calls'] = array();
$emptyPrevDirect = \EvolutionTranslate\LlmClient::previewSample( 'es', array( array( 'ctx' => 'body', 'source' => '   ' ), 'not-an-array' ) );
evot_assert( false === $emptyPrevDirect['ok'] && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P2 previewSample returns ok=false with 0 HTTP calls when normalized segments are empty' );

$emptyPrevRest = \EvolutionTranslate\Rest::postLlmPreview( new WP_REST_Request( array( 'lang' => 'es', 'segments' => array() ) ) );
evot_assert( 400 === $emptyPrevRest->get_status() && false === $emptyPrevRest->get_data()['ok'] && 0 === count( $GLOBALS['_evot_mock_http_calls'] ), 'P2 POST /llm/preview with empty segments returns HTTP 400 with 0 HTTP calls' );

// P1-6 & P2 UI wiring checks.
$adminSrcV120 = (string) file_get_contents( EVOT_DIR . 'includes/Admin.php' );
$jsSrcV120    = (string) file_get_contents( EVOT_DIR . 'includes/Assets/admin.js' );
evot_assert( false !== strpos( $adminSrcV120, 'data-preset="custom"' ), 'P1-6 Admin Tab 5 includes custom OpenAI-compatible endpoint preset button' );
evot_assert( false !== strpos( $jsSrcV120, "{ limit: 1 }" ) && false !== strpos( $jsSrcV120, "pIn.value = 'custom'" ), 'P1-4 & P1-6 admin.js uses limit:1 loop and auto-switches preset to custom on non-official URL' );
evot_assert( 0 === strpos( $jsSrcV120, '/* EvolutionTranslate v' . EVOT_VERSION ), 'admin.js header matches EVOT_VERSION (' . EVOT_VERSION . ')' );

// =========================================================================
// Test 28: Adversarial Hardening Regressions (Octal/Hex SSRF, Array-of-Objects JSON,
//          Multi-Fence JSON, Gateway-Prefixed GPT-5, Zombie Processing Reclaim,
//          Unexpected Tag Stack Isolation, Stale URL Normalization, Partial Retranslate)
// =========================================================================
foreach ( array(
	'https://0177.0.0.1/v1',
	'https://127.1/v1',
	'https://0x7f.0.0.1/v1',
	'https://169.254.43518/v1',
	'https://foo..bar.com/v1',
) as $bypassUrl ) {
	evot_assert( false === \EvolutionTranslate\Options::isSafeHttpsUrl( $bypassUrl ), "Hardening: blocks non-canonical IPv4/malformed SSRF URL {$bypassUrl}" );
}
evot_assert( true === \EvolutionTranslate\Options::isSafeHttpsUrl( 'https://my-gateway.xn--p1ai/v1' ), 'Hardening: allows valid public punycode TLD HTTPS URL' );

// Switching preset without explicit llm_base_url normalizes persisted URL (no stale cross-provider URL in DB).
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'gemini',
		'llm_base_url' => 'https://generativelanguage.googleapis.com/v1beta',
		'llm_api_key'  => 'evot-mock-gem-switch',
	)
);
$normAfterSwitch = \EvolutionTranslate\Options::patch(
	array(
		'llm_preset'  => 'openai',
		'llm_api_key' => 'evot-mock-oai-switch',
	)
);
evot_assert( 'https://api.openai.com/v1' === $normAfterSwitch['llm_base_url'], 'Hardening: Options::sanitize normalizes stale googleapis.com URL when switching to openai' );

// Explicitly re-submitting a non-masked plaintext key when moving custom proxy -> official openai preserves the key.
\EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'custom',
		'llm_base_url' => 'https://proxy.example.com/v1',
		'llm_api_key'  => 'evot-mock-shared-key',
	)
);
$movedKeyOpts = \EvolutionTranslate\Options::patch(
	array(
		'llm_preset'   => 'openai',
		'llm_base_url' => 'https://api.openai.com/v1',
		'llm_api_key'  => 'evot-mock-shared-key',
	)
);
evot_assert( 'evot-mock-shared-key' === $movedKeyOpts['llm_api_key'], 'Hardening: explicit non-masked plaintext key is preserved when migrating host/preset' );

// JSON array of objects `[{"1":"Hola"}]` MUST be rejected (never carve `{...}` out of top-level array).
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '[{"1":"Hola"}]' ) ) ) ) ) ),
);
$arrObjRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', array( array( 'seg_hash' => sha1( 'Hello' ), 'ctx' => 'body', 'source' => 'Hello' ) ), 'ArrObj test' );
evot_assert( false === $arrObjRes['ok'] && empty( $arrObjRes['translations'] ), 'Hardening: parseJsonObject strictly rejects top-level JSON array of objects' );

// Multiple markdown code fences: ignores non-JSON first fence and extracts valid JSON object from second fence.
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => "Notes:\n```\nexample\n```\nFinal:\n```json\n{\"1\":\"Hola\"}\n```" ) ) ) ) ) ),
);
$multiFenceRes = \EvolutionTranslate\LlmClient::translateBundle( 'es', array( array( 'seg_hash' => sha1( 'Hello' ), 'ctx' => 'body', 'source' => 'Hello' ) ), 'MultiFence test' );
evot_assert( true === $multiFenceRes['ok'] && 'Hola' === ( $multiFenceRes['translations'][ sha1( 'Hello' ) ] ?? '' ), 'Hardening: parseJsonObject scans all markdown fences to find valid JSON object' );

// Gateway-prefixed OpenAI reasoning model (`openai/gpt-5-mini`) uses max_completion_tokens & omits temperature.
$GLOBALS['_evot_mock_http_calls'] = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Presupuesto"}' ) ) ) ) ) ),
);
$orGpt5 = \EvolutionTranslate\LlmClient::testConnection(
	array(
		'llm_preset'   => 'custom',
		'llm_base_url' => 'https://openrouter.ai/api/v1',
		'llm_model'    => 'openai/gpt-5-mini',
		'llm_api_key'  => 'evot-mock-or-key',
	)
);
evot_assert( true === $orGpt5['ok'] && 16384 === (int) ( $GLOBALS['_evot_mock_http_calls'][0]['body']['max_completion_tokens'] ?? 0 ) && ! isset( $GLOBALS['_evot_mock_http_calls'][0]['body']['temperature'] ), 'Hardening: gateway-prefixed openai/gpt-5-mini sends max_completion_tokens and omits temperature' );

// Unexpected inline tag `<b2>x</b2>` inside valid `<b1>...</b1>` must not pollute tag stack with false b1 errors.
$chkUnexpStack = \EvolutionTranslate\Glossary::validateIntegrity( 'Visit <b1>showroom</b1>.', 'Visite <b1>sala <b2>x</b2></b1>.', 'block' );
evot_assert( false === $chkUnexpStack['valid'] && ! in_array( 'mismatched_tag_order:b1', $chkUnexpStack['reasons'], true ) && ! in_array( 'unclosed_tag:b1', $chkUnexpStack['reasons'], true ), 'Hardening: unexpected tag does not corrupt enclosing valid tag stack' );

// Stale `processing` row with attempts>=3 transitions to `failed` (exhausted_failed), NEVER zombie `pending`!
$GLOBALS['wpdb'] = $mockDb;
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'fr' ), 'llm_preset' => 'deepseek', 'llm_base_url' => 'https://api.deepseek.com/v1', 'llm_api_key' => 'evot-mock-zombie-key' ) );
$mockDb->queue = array(
	array( 'id' => 801, 'post_id' => 920, 'lang' => 'es', 'reason' => 'publish', 'status' => 'processing', 'attempts' => 3, 'updated_at' => '2026-12-09 00:10:00' ),
);
$zombieTick = \EvolutionTranslate\QueueWorker::processTick( 2 );
evot_assert( 'failed' === $mockDb->queue[0]['status'] && 0 === (int) $zombieTick['remaining_jobs'] && 1 === (int) $zombieTick['exhausted_failed'], 'Hardening: stale processing row at attempts>=3 moves to exhausted failed instead of zombie pending' );
evot_assert( 0 === \EvolutionTranslate\QueueWorker::countPendingPosts( true ), 'Hardening: exhausted stale processing row is excluded from countPendingPosts' );

// Multi-lang retranslate partial failure reports partial=true and failed=1 instead of silent full success.
$mockDb->queue = array();
$GLOBALS['_evot_mock_http_queue'] = array(
	// es succeeds
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorar <b1>asientos modulares</b1> ahora.","2":"Título Cola"}' ) ) ) ) ) ),
	// fr fails (pass 1 + repair pass both broken tag)
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorer <b1>cassé","2":"Titre"}' ) ) ) ) ) ),
	array( 'code' => 200, 'body' => wp_json_encode( array( 'choices' => array( array( 'message' => array( 'content' => '{"1":"Explorer <b1>encore cassé"}' ) ) ) ) ) ),
);
$partRetrResp = \EvolutionTranslate\Rest::postQueueRetranslate(
	new WP_REST_Request( array( 'post_id' => 922, 'langs' => array( 'es', 'fr' ), 'run_now' => true ) )
);
$partRetrData = $partRetrResp->get_data();
evot_assert( 200 === $partRetrResp->get_status() && true === ( $partRetrData['partial'] ?? false ) && 1 === (int) ( $partRetrData['processed'] ?? 0 ) && 1 === (int) ( $partRetrData['failed'] ?? 0 ), 'Hardening: multi-lang retranslate surfaces partial failure counts clearly' );
unset( $GLOBALS['wpdb'] );

// Verify admin.js continuous loop tolerates single failed tick via zeroStreak and uses strict URL hostname check.
evot_assert( false !== strpos( $jsSrcV120, 'zeroStreak < 3' ) && false !== strpos( $jsSrcV120, 'officialHosts[host]' ), 'Hardening: admin.js loop tolerates single failed tick and uses strict hostname check for custom preset' );

// Test 29: v1.3.0 Open-Source Red-Team Security Hardening (DOM XSS, REST 429 rate-limit, IP/CIDR allowlist, remote kill-switch, same-origin SSRF, ABSPATH snapshots, media URL whitelist, CRLF mail guard).
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $msg;
		private $data;
		public function __construct( string $code = '', string $msg = '', $data = '' ) {
			$this->code = $code;
			$this->msg  = $msg;
			$this->data = $data;
		}
		public function get_error_code(): string {
			return $this->code;
		}
		public function get_error_message(): string {
			return $this->msg;
		}
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	$GLOBALS['_evot_mock_is_admin'] = false;
	function current_user_can( string $cap ): bool {
		return ! empty( $GLOBALS['_evot_mock_is_admin'] );
	}
}
$GLOBALS['_evot_mock_is_admin'] = false;

// 29a. FrontendSwitcher browser hint bar uses zero innerHTML and safe JSON_HEX_TAG encoding.
$fsSecSrc = (string) file_get_contents( EVOT_DIR . 'includes/FrontendSwitcher.php' );
evot_assert( false === strpos( $fsSecSrc, 'bar.innerHTML' ) && false !== strpos( $fsSecSrc, 'JSON_HEX_TAG' ) && false !== strpos( $fsSecSrc, 'sp.textContent' ), 'v1.3.0 FrontendSwitcher hint bar eliminates innerHTML DOM XSS and uses JSON_HEX_* encoding' );

// 29b. Options IP/CIDR allowlist sanitization & matching.
$cleanIps = \EvolutionTranslate\Options::sanitizeIpAllowlist( "203.0.113.5, bad-ip, 198.51.100.0/24\n2001:db8::/32" );
evot_assert( '203.0.113.5, 198.51.100.0/24, 2001:db8::/32' === $cleanIps, 'v1.3.0 sanitizeIpAllowlist retains valid IPv4/IPv6/CIDR and drops malformed tokens' );
evot_assert( true === \EvolutionTranslate\Options::ipMatchesAllowlist( '198.51.100.42', $cleanIps ), 'v1.3.0 ipMatchesAllowlist matches IPv4 CIDR' );
evot_assert( true === \EvolutionTranslate\Options::ipMatchesAllowlist( '2001:db8::1234', $cleanIps ), 'v1.3.0 ipMatchesAllowlist matches IPv6 CIDR' );
evot_assert( false === \EvolutionTranslate\Options::ipMatchesAllowlist( '192.0.2.99', $cleanIps ), 'v1.3.0 ipMatchesAllowlist rejects unlisted IP' );

// 29c. REST 5-layer auth: kill-switch, IP allowlist, 15-fail 429 lockout, and reset on success.
\EvolutionTranslate\Options::ensureDefaults();
$validApiKey = (string) \EvolutionTranslate\Options::get( 'api_key', '' );
\EvolutionTranslate\Options::patch( array( 'remote_api_enabled' => 0, 'remote_api_ip_allowlist' => '' ) );
$_SERVER['REMOTE_ADDR'] = '198.51.100.10';
unset( $_SERVER['HTTP_CF_RAY'], $_SERVER['HTTP_CF_CONNECTING_IP'] );
$reqValidKey = new WP_REST_Request( array(), array(), array(), array( 'X-EvolutionTranslate-Key' => $validApiKey ) );
$killRes     = \EvolutionTranslate\Rest::checkAuth( $reqValidKey );
evot_assert( $killRes instanceof WP_Error && 'evot_remote_disabled' === $killRes->get_error_code(), 'v1.3.0 remote_api_enabled=0 blocks remote key access even with valid key' );

\EvolutionTranslate\Options::patch( array( 'remote_api_enabled' => 1, 'remote_api_ip_allowlist' => '203.0.113.5' ) );
$ipDenyRes = \EvolutionTranslate\Rest::checkAuth( $reqValidKey );
evot_assert( $ipDenyRes instanceof WP_Error && 'evot_ip_forbidden' === $ipDenyRes->get_error_code(), 'v1.3.0 IP allowlist blocks non-matching client IP' );

$_SERVER['REMOTE_ADDR'] = '203.0.113.5';
evot_assert( true === \EvolutionTranslate\Rest::checkAuth( $reqValidKey ), 'v1.3.0 IP allowlist permits matching IP with valid key' );

// Trigger 15 consecutive failed attempts -> 16th attempt returns HTTP 429 even with valid key!
\EvolutionTranslate\Options::patch( array( 'remote_api_ip_allowlist' => '' ) );
$_SERVER['REMOTE_ADDR'] = '198.51.100.88';
$reqBadKey = new WP_REST_Request( array(), array(), array(), array( 'X-EvolutionTranslate-Key' => 'wrong-key' ) );
for ( $attempt = 0; $attempt < 15; $attempt++ ) {
	\EvolutionTranslate\Rest::checkAuth( $reqBadKey );
}
$rlBlocked = \EvolutionTranslate\Rest::checkAuth( $reqValidKey );
evot_assert( $rlBlocked instanceof WP_Error && 'evot_rate_limited' === $rlBlocked->get_error_code(), 'v1.3.0 REST checkAuth locks out brute-forcing IP with 429 after 15 failures' );

// 29d. Same-origin SSRF lock in DomExtractor::isSameOriginUrl() & fetchSourceHtml().
evot_assert( true === \EvolutionTranslate\DomExtractor::isSameOriginUrl( 'https://example.com/about/' ), 'v1.3.0 isSameOriginUrl allows own site host' );
evot_assert( true === \EvolutionTranslate\DomExtractor::isSameOriginUrl( 'https://www.example.com/about/' ), 'v1.3.0 isSameOriginUrl allows www alias of own host' );
evot_assert( false === \EvolutionTranslate\DomExtractor::isSameOriginUrl( 'https://evil.example.net/ssrf' ), 'v1.3.0 isSameOriginUrl blocks third-party host' );
evot_assert( false === \EvolutionTranslate\DomExtractor::isSameOriginUrl( 'http://169.254.169.254/latest/meta-data/' ), 'v1.3.0 isSameOriginUrl blocks cloud metadata IP' );
evot_assert( '' === \EvolutionTranslate\DomExtractor::fetchSourceHtml( 'http://169.254.169.254/latest/meta-data/' ), 'v1.3.0 fetchSourceHtml immediately rejects off-origin URL' );

// 29e. Snapshot directory .htaccess + web.config + ABSPATH guard in generated PHP files.
\EvolutionTranslate\BundleStore::ensureCacheDir( 'es' );
\EvolutionTranslate\BundleStore::updateCoverage( 'es', 991, 100.0 );
evot_assert( is_file( EVOT_CACHE_DIR . '.htaccess' ) && is_file( EVOT_CACHE_DIR . 'web.config' ), 'v1.3.0 ensureCacheDir writes .htaccess and web.config deny rules' );
$covSnapRaw = (string) file_get_contents( EVOT_CACHE_DIR . 'es/coverage.php' );
evot_assert( false !== strpos( $covSnapRaw, "defined( 'ABSPATH' ) || exit;" ), 'v1.3.0 compiled PHP snapshots embed ABSPATH direct-access guard' );

// 29f. Strict media override URL protocol whitelist & MigratorTrp table regex guard.
evot_assert( 'https://cdn.example.com/brochure-es.pdf' === \EvolutionTranslate\BundleStore::sanitizeMediaTargetUrl( 'https://cdn.example.com/brochure-es.pdf' ), 'v1.3.0 media override allows https URL' );
evot_assert( '/wp-content/uploads/es.pdf' === \EvolutionTranslate\BundleStore::sanitizeMediaTargetUrl( '/wp-content/uploads/es.pdf' ), 'v1.3.0 media override allows site-relative path' );
evot_assert( '' === \EvolutionTranslate\BundleStore::sanitizeMediaTargetUrl( 'javascript:alert(1)' ), 'v1.3.0 media override blocks javascript: URI' );
evot_assert( '' === \EvolutionTranslate\BundleStore::sanitizeMediaTargetUrl( 'data:text/html,<script>alert(1)</script>' ), 'v1.3.0 media override blocks data: URI' );
evot_assert( '' === \EvolutionTranslate\BundleStore::sanitizeMediaTargetUrl( '//evil.com/x.pdf' ), 'v1.3.0 media override blocks protocol-relative external URL' );
$migSrc = (string) file_get_contents( EVOT_DIR . 'includes/MigratorTrp.php' );
evot_assert( false !== strpos( $migSrc, '/^[A-Za-z0-9_]+$/' ), 'v1.3.0 MigratorTrp enforces strict SQL identifier regex on legacy table names' );

// 29g. Notifier strips CRLF from email subjects to prevent header injection.
$GLOBALS['_evot_mock_mails'] = array();
$GLOBALS['_evot_mock_options']['admin_email'] = 'owner@example.com';
$GLOBALS['_evot_mock_options']['blogname']    = "Evil\r\nBcc: attacker@evil.test";
\EvolutionTranslate\Notifier::sendTestEmail( 'owner@example.com' );
$lastSubj = (string) ( end( $GLOBALS['_evot_mock_mails'] )['subject'] ?? '' );
evot_assert( false === strpos( $lastSubj, "\r" ) && false === strpos( $lastSubj, "\n" ), 'v1.3.0 Notifier strips CR/LF from email subjects' );
unset( $GLOBALS['_evot_mock_options']['blogname'] );

// =========================================================================
// Test 30: v1.4.0 Module 1 — Safe `data-*` attribute whitelist, `data-evot-url` prefixing, and `<template data-evot-translate="1">`.
// =========================================================================
\EvolutionTranslate\Options::patch( array( 'extra_translatable_attrs' => array() ) );
$htmlV140 = '<!doctype html><html><body>'
	. '<div class="card" data-id="prod-99" data-slug="modular-sofa-m205" data-sku="M2059" data-json=\'{"key":"Direct factory value"}\' '
	. 'data-desc="Unopted generic description text" '
	. 'data-evot-title="Italian Modular Sofa" '
	. 'data-evot-desc="Crafted for luxury hospitality suites" '
	. 'data-evot-url="/products/sofa-m205/" '
	. 'data-evot-href="https://example.com/contact/">'
	. '<a href="/showroom/" data-evot-url="/about/" data-evot-no-rewrite="1">Raw Link</a>'
	. '</div>'
	. '<template id="tpl-raw"><p>Internal raw template string untouched</p></template>'
	. '<template id="tpl-drawer" data-evot-translate="1"><div class="drawer"><h3>Your Inquiry Bag</h3><p>Add <strong>custom models</strong> to request a quote.</p></div></template>'
	. '</body></html>';

$segsV140   = \EvolutionTranslate\DomExtractor::scanHtmlSegments( $htmlV140 );
$srcTexts14 = array_column( $segsV140, 'source' );
evot_assert( in_array( 'Italian Modular Sofa', $srcTexts14, true ), 'v1.4.0 extracts explicit data-evot-title by default' );
evot_assert( in_array( 'Crafted for luxury hospitality suites', $srcTexts14, true ), 'v1.4.0 extracts explicit data-evot-desc by default' );
evot_assert( ! in_array( 'Unopted generic description text', $srcTexts14, true ), 'v1.4.0 does NOT extract unopted generic data-desc by default' );
evot_assert( ! in_array( 'prod-99', $srcTexts14, true ) && ! in_array( 'modular-sofa-m205', $srcTexts14, true ) && ! in_array( '{"key":"Direct factory value"}', $srcTexts14, true ), 'v1.4.0 preserves business data-id/data-slug/data-sku/data-json 100% verbatim' );
evot_assert( ! in_array( 'Internal raw template string untouched', $srcTexts14, true ), 'v1.4.0 skips standard <template> without data-evot-translate' );
evot_assert( in_array( 'Your Inquiry Bag', $srcTexts14, true ), 'v1.4.0 extracts text inside <template data-evot-translate="1">' );
evot_assert( in_array( 'Add <b1>custom models</b1> to request a quote.', $srcTexts14, true ), 'v1.4.0 extracts compound <b1> block inside <template data-evot-translate="1">' );

$frSnapDir14 = EVOT_CACHE_DIR . 'fr/';
wp_mkdir_p( $frSnapDir14 );
$mapFr14 = array(
	sha1( 'Italian Modular Sofa' )                           => 'Canapé modulaire italien',
	sha1( 'Crafted for luxury hospitality suites' )          => 'Conçu pour les suites hôtelières de luxe',
	sha1( 'Your Inquiry Bag' )                               => 'Votre panier de demande',
	sha1( 'Add <b1>custom models</b1> to request a quote.' ) => 'Ajoutez des <b1>modèles sur mesure</b1> pour demander un devis.',
	sha1( 'Unopted generic description text' )               => 'Texte générique opt-in',
);
file_put_contents( $frSnapDir14 . 'global.php', "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( $mapFr14, true ) . ";\n" );
$outFr14 = \EvolutionTranslate\DomExtractor::renderTranslatedPage( $htmlV140, 'fr', 0 );
evot_assert( false !== strpos( $outFr14, 'data-evot-title="Canapé modulaire italien"' ), 'v1.4.0 translates data-evot-title in rendered HTML' );
evot_assert( false !== strpos( $outFr14, 'data-evot-desc="Conçu pour les suites hôtelières de luxe"' ), 'v1.4.0 translates data-evot-desc in rendered HTML' );
evot_assert( false !== strpos( $outFr14, 'data-id="prod-99"' ) && false !== strpos( $outFr14, 'data-slug="modular-sofa-m205"' ) && false !== strpos( $outFr14, 'data-sku="M2059"' ), 'v1.4.0 keeps technical data-id/data-slug/data-sku untouched' );
evot_assert( false !== strpos( $outFr14, 'data-desc="Unopted generic description text"' ), 'v1.4.0 leaves unopted data-desc untouched when opt-in is off' );
evot_assert( false !== strpos( $outFr14, 'data-evot-url="https://example.com/fr/products/sofa-m205/"' ) && false !== strpos( $outFr14, 'data-evot-href="https://example.com/fr/contact/"' ), 'v1.4.0 rewrites data-evot-url and data-evot-href with active /fr/ language prefix' );
evot_assert( false !== strpos( $outFr14, 'data-evot-url="/about/" data-evot-no-rewrite="1"' ), 'v1.4.0 honors data-evot-no-rewrite on URL attributes' );
evot_assert( false !== strpos( $outFr14, '<template id="tpl-raw"><p>Internal raw template string untouched</p></template>' ), 'v1.4.0 keeps plain <template> 100% untouched' );
evot_assert( false !== strpos( $outFr14, '<h3>Votre panier de demande</h3>' ) && false !== strpos( $outFr14, 'Ajoutez des <strong>modèles sur mesure</strong> pour demander un devis.' ), 'v1.4.0 translates <template data-evot-translate="1"> server-side including <b1> blocks' );

// Opt-in generic attribute (`data-desc`) works when explicitly enabled, while forbidden attrs (`data-id`, `data-json`) remain rejected.
$sanOptAttrs = \EvolutionTranslate\Options::sanitize( array( 'extra_translatable_attrs' => array( 'data-desc', 'data-id', 'data-json', 'data-tooltip' ) ) );
evot_assert( array( 'data-desc', 'data-tooltip' ) === $sanOptAttrs['extra_translatable_attrs'], 'v1.4.0 Options::sanitize allows only safe opt-in extra_translatable_attrs and blocks data-id/data-json' );
\EvolutionTranslate\Options::patch( array( 'extra_translatable_attrs' => array( 'data-desc' ) ) );
$outFrOptIn = \EvolutionTranslate\DomExtractor::renderTranslatedPage( $htmlV140, 'fr', 0 );
evot_assert( false !== strpos( $outFrOptIn, 'data-desc="Texte générique opt-in"' ), 'v1.4.0 translates opted-in data-desc when enabled by administrator' );
\EvolutionTranslate\Options::patch( array( 'extra_translatable_attrs' => array() ) );

// =========================================================================
// Test 31: v1.4.0 Module 2 — 0-SQL JS Dictionary Bridge (`window.EVOT_DICT` / `window.EVOT_T`) + XSS escape.
// =========================================================================
\EvolutionTranslate\FormBridge::clearJsStrings();
\EvolutionTranslate\FormBridge::registerJsStrings(
	'inquiry-drawer',
	array(
		'Selected {count} items',
		'Close </script><img src=x onerror=alert("xss")> \'quote\'',
		'Chinese/Arabic test 中文',
	)
);
$jsGroups = \EvolutionTranslate\FormBridge::registeredJsGroups();
evot_assert( isset( $jsGroups['inquiry-drawer'] ) && 3 === count( $jsGroups['inquiry-drawer'] ), 'v1.4.0 registerJsStrings stores deduplicated JS UI string groups' );

$arSnapDir = EVOT_CACHE_DIR . 'ar/';
wp_mkdir_p( $arSnapDir );
$arJsDict = array(
	sha1( 'Selected {count} items' )                                      => 'تم اختيار {count} منتجات',
	sha1( 'Close </script><img src=x onerror=alert("xss")> \'quote\'' )   => 'إغلاق </script><img src=x onerror=alert("xss")> \'اختبار\'',
	sha1( 'Chinese/Arabic test 中文' )                                      => 'اختبار عربي وصيني 中文',
);
file_put_contents( $arSnapDir . 'global.php', "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( $arJsDict, true ) . ";\n" );
evot_assert( 'تم اختيار {count} منتجات' === \EvolutionTranslate\FormBridge::translateText( 'Selected {count} items', 'ar' ), 'v1.4.0 FormBridge::translateText (evot_t) resolves O(1) snapshot translation' );

$headJsHtml = \EvolutionTranslate\FormBridge::renderFrontendLangContextHtml( 'ar' );
evot_assert( false !== strpos( $headJsHtml, 'window.EVOT_DICT=' ) && false !== strpos( $headJsHtml, 'window.EVOT_T=function' ), 'v1.4.0 emits window.EVOT_DICT and window.EVOT_T helper in <head>' );
evot_assert( false !== strpos( $headJsHtml, 'تم اختيار {count} منتجات' ) && false !== strpos( $headJsHtml, 'اختبار عربي وصيني 中文' ), 'v1.4.0 preserves Arabic and CJK Unicode cleanly in EVOT_DICT' );
// Strip outer `<script ...>` and final `</script>` wrapper to assert ZERO unescaped `</script>` or raw quotes can break out!
$innerJs = (string) preg_replace( '#^<script\b[^>]*>|</script>\s*$#i', '', trim( $headJsHtml ) );
evot_assert( false === stripos( $innerJs, '</script>' ) && false === strpos( $innerJs, '<img' ), 'v1.4.0 EVOT_DICT strictly escapes </script> and HTML tags (JSON_HEX_TAG/QUOT/APOS/AMP XSS protection)' );
evot_assert( false === strpos( $innerJs, '&&' ), 'v1.4.0 inline EVOT_T script contains zero bare && operators' );

// Verify `DomExtractor::extractBundle()` merges registered `js_ui` strings on homepage bundle (post_id=0).
$homeBundleJs = \EvolutionTranslate\DomExtractor::extractBundle( 0, 'https://example.com/', array( 'ar' ), '<html><body><h1>Welcome</h1></body></html>' );
$jsCtxFound   = false;
foreach ( (array) ( $homeBundleJs['segments'] ?? array() ) as $seg ) {
	if ( 'js_ui' === ( $seg['ctx'] ?? '' ) && 'Selected {count} items' === ( $seg['source'] ?? '' ) ) {
		$jsCtxFound = true;
		break;
	}
}
evot_assert( $jsCtxFound, 'v1.4.0 extractBundle merges registered JS UI strings as ctx=js_ui' );
\EvolutionTranslate\FormBridge::clearJsStrings();

// =========================================================================
// Test 32: v1.4.0 Module 3 — Theme template fingerprint change detection.
// =========================================================================
$tmpThemeDir = WP_CONTENT_DIR . '/mock-child-theme';
wp_mkdir_p( $tmpThemeDir . '/inc' );
file_put_contents( $tmpThemeDir . '/single-product.php', "<?php echo 'Initial CTA';\n" );
file_put_contents( $tmpThemeDir . '/inc/helpers.php', "<?php // helper\n" );

$mockDbV14 = new class {
	public $prefix   = 'wp_';
	public $posts    = 'wp_posts';
	public $queue    = array();
	private $nextId  = 1;
	public function prepare( string $q, ...$a ): array { return array( 'sql' => $q, 'args' => $a ); }
	public function get_results( $q, $output = ARRAY_A ): array { return array(); }
	public function get_var( $q ) {
		$sql  = is_array( $q ) ? $q['sql'] : (string) $q;
		$args = is_array( $q ) ? $q['args'] : array();
		if ( false !== strpos( $sql, 'SELECT id FROM' ) && count( $args ) >= 2 ) {
			foreach ( $this->queue as $r ) {
				if ( (int) $r['post_id'] === (int) $args[0] && (string) $r['lang'] === (string) $args[1] ) {
					return (int) $r['id'];
				}
			}
		}
		return null;
	}
	public function insert( string $t, array $d ): int {
		$d['id']       = $this->nextId++;
		$this->queue[] = $d;
		return 1;
	}
	public function update( string $t, array $d, array $w ): int {
		foreach ( $this->queue as &$r ) {
			if ( isset( $w['id'] ) && (int) $r['id'] === (int) $w['id'] ) {
				$r = array_merge( $r, $d );
				return 1;
			}
		}
		return 0;
	}
};
$GLOBALS['wpdb'] = $mockDbV14;
$GLOBALS['_evot_mock_options']['page_on_front'] = 10;
delete_transient( \EvolutionTranslate\QueueWorker::THEME_THROTTLE );
unset( $GLOBALS['_evot_mock_options'][ \EvolutionTranslate\QueueWorker::THEME_FP_OPT ] );
\EvolutionTranslate\Options::patch( array( 'auto_translate_posts' => 1, 'target_langs' => array( 'es', 'ar' ) ) );

$fp1 = \EvolutionTranslate\QueueWorker::checkThemeFingerprint( true, array( $tmpThemeDir ) );
evot_assert( true === ( $fp1['baseline'] ?? false ) && false === $fp1['changed'] && 0 === $fp1['enqueued'], 'v1.4.0 first theme fingerprint run records baseline without flooding queue' );

// Modify template size -> triggers `theme_changed` enqueue!
file_put_contents( $tmpThemeDir . '/single-product.php', "<?php echo 'Initial CTA'; echo '<button>Download 2026 CAD File</button>';\n" );
$fp2 = \EvolutionTranslate\QueueWorker::checkThemeFingerprint( true, array( $tmpThemeDir ) );
evot_assert( true === $fp2['changed'] && $fp2['enqueued'] >= 2, 'v1.4.0 modified theme PHP template triggers theme_changed enqueue' );
evot_assert( 'theme_changed' === ( $mockDbV14->queue[0]['reason'] ?? '' ), 'v1.4.0 theme change queue rows carry reason=theme_changed' );

// =========================================================================
// Test 33: v1.4.0 Module 4 & 5 — UpgradeAuditor async scheduling, chunking, lock, dedup email, Class A vs B, REST/CLI.
// =========================================================================
$GLOBALS['_evot_mock_cron'] = array();
if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( int $ts, string $hook ): bool {
		$GLOBALS['_evot_mock_cron'][] = array( 'ts' => $ts, 'hook' => $hook );
		return true;
	}
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( string $hook ) {
		foreach ( $GLOBALS['_evot_mock_cron'] as $ev ) {
			if ( $ev['hook'] === $hook ) {
				return $ev['ts'];
			}
		}
		return false;
	}
}
if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( string $hook ): int {
		$before = count( $GLOBALS['_evot_mock_cron'] );
		$GLOBALS['_evot_mock_cron'] = array_values(
			array_filter(
				$GLOBALS['_evot_mock_cron'],
				static function ( array $ev ) use ( $hook ): bool {
					return $ev['hook'] !== $hook;
				}
			)
		);
		return $before - count( $GLOBALS['_evot_mock_cron'] );
	}
}

require_once EVOT_DIR . 'includes/UpgradeAuditor.php';

// 33a. Fresh install (empty $fromVersion) MUST NOT trigger upgrade audit.
unset( $GLOBALS['_evot_mock_options'][ \EvolutionTranslate\UpgradeAuditor::STATE_OPT ] );
$freshTrig = \EvolutionTranslate\UpgradeAuditor::maybeScheduleOnUpgrade( '', '1.4.0' );
evot_assert( false === $freshTrig && empty( $GLOBALS['_evot_mock_cron'] ), 'v1.4.0 UpgradeAuditor does NOT trigger on fresh installs' );

// 33b. Real upgrade 1.3.0 -> 1.4.0 schedules async +10s tick without running scan in boot().
$upgTrig = \EvolutionTranslate\UpgradeAuditor::maybeScheduleOnUpgrade( '1.3.0', '1.4.0' );
$stInit  = \EvolutionTranslate\UpgradeAuditor::getState();
evot_assert( true === $upgTrig && 'running' === $stInit['status'] && 0 === (int) $stInit['scanned'], 'v1.4.0 upgrade schedules async audit state without blocking boot()' );
evot_assert( false !== wp_next_scheduled( \EvolutionTranslate\UpgradeAuditor::TICK_HOOK ), 'v1.4.0 upgrade registers evot_upgrade_audit_tick single cron event' );

// 33c. Chunked execution (10 targets -> tick 1 scans exactly 8, lock prevents re-entry, tick 2 finishes & sends 1 dedup email).
$stInit['queue_ids']     = array( 101, 102, 103, 104, 105, 106, 107, 108, 109, 110 );
$stInit['total_targets'] = 10;
update_option( \EvolutionTranslate\UpgradeAuditor::STATE_OPT, $stInit, false );
$mockDbV14->queue            = array();
$GLOBALS['_evot_mock_mails'] = array();
$GLOBALS['_evot_mock_options']['admin_email'] = 'owner@example.com';

// Concurrency lock test: active transient blocks re-entry cleanly.
set_transient( \EvolutionTranslate\UpgradeAuditor::LOCK_KEY, 1, 60 );
$lockedSt = \EvolutionTranslate\UpgradeAuditor::runTick(
	static function ( int $pid, string $url ): string {
		return '<html><body><h1>Should Not Scan While Locked</h1></body></html>';
	}
);
evot_assert( 0 === (int) $lockedSt['scanned'], 'v1.4.0 UpgradeAuditor 60s transient lock prevents overlapping ticks' );
delete_transient( \EvolutionTranslate\UpgradeAuditor::LOCK_KEY );

$mockFetcher = static function ( int $pid, string $url ): string {
	if ( 101 === $pid ) {
		return '<html><body><h1>Brand New Button Added</h1><div data-desc="Handcrafted Italian modular sofa for luxury hotel lobbies">Card</div></body></html>';
	}
	return '<html><body><h1>New Untranslated Page ' . $pid . '</h1></body></html>';
};

// Tick 1: scans strictly 8 pages (`BATCH_SIZE`), schedules next tick, does NOT send email yet.
wp_clear_scheduled_hook( \EvolutionTranslate\UpgradeAuditor::TICK_HOOK );
$stTick1 = \EvolutionTranslate\UpgradeAuditor::runTick( $mockFetcher );
evot_assert( 'running' === $stTick1['status'] && 8 === (int) $stTick1['scanned'] && 8 === (int) $stTick1['cursor'], 'v1.4.0 UpgradeAuditor tick 1 scans strictly BATCH_SIZE=8 pages' );
evot_assert( false !== wp_next_scheduled( \EvolutionTranslate\UpgradeAuditor::TICK_HOOK ) && 0 === count( $GLOBALS['_evot_mock_mails'] ), 'v1.4.0 tick 1 schedules next chunk and waits for completion before emailing' );

// Tick 2: finishes remaining 2 pages -> status=done, separates Class A (enqueued) & Class B (data-desc hint), sends 1 email!
wp_clear_scheduled_hook( \EvolutionTranslate\UpgradeAuditor::TICK_HOOK );
$stTick2 = \EvolutionTranslate\UpgradeAuditor::runTick( $mockFetcher );
evot_assert( 'done' === $stTick2['status'] && 10 === (int) $stTick2['scanned'], 'v1.4.0 UpgradeAuditor tick 2 finishes all 10 pages cleanly' );
evot_assert( 10 === (int) $stTick2['class_a_pages'] && (int) $stTick2['enqueued_jobs'] >= 20, 'v1.4.0 Class A missing pages are accurately counted and enqueued with upgrade_audit' );
evot_assert( 'upgrade_audit' === ( $mockDbV14->queue[0]['reason'] ?? '' ), 'v1.4.0 UpgradeAuditor enqueues Class A items with reason=upgrade_audit' );
evot_assert( 1 === (int) $stTick2['class_b_count'] && 'data-desc' === ( $stTick2['findings_b'][0]['attr'] ?? '' ), 'v1.4.0 Class B heuristic flags unwhitelisted English data-desc without modifying DOM' );
evot_assert( 1 === count( $GLOBALS['_evot_mock_mails'] ) && '1.4.0' === (string) $stTick2['email_sent_version'], 'v1.4.0 sends exactly 1 immediate upgrade audit email and records email_sent_version' );
$auditMailBody = (string) ( $GLOBALS['_evot_mock_mails'][0]['message'] ?? '' );
$curApiSecret  = (string) \EvolutionTranslate\Options::get( 'api_key', '' );
evot_assert( '' === $curApiSecret || false === strpos( $auditMailBody, $curApiSecret ), 'v1.4.0 upgrade audit email NEVER leaks plaintext X-EvolutionTranslate-Key' );

// Duplicate email suppression for same version `1.4.0`.
$stDup = \EvolutionTranslate\UpgradeAuditor::maybeScheduleOnUpgrade( '1.3.0', '1.4.0' );
evot_assert( false === $stDup && 1 === count( $GLOBALS['_evot_mock_mails'] ), 'v1.4.0 same version upgrade does NOT re-trigger or duplicate email' );

// Zero-missing silent pass: 0 Class A & 0 Class B -> sends 0 emails!
$cleanSnapDirEs = EVOT_CACHE_DIR . 'es/';
wp_mkdir_p( $cleanSnapDirEs );
file_put_contents( $cleanSnapDirEs . 'global.php', "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( array( sha1( 'All Clean Heading' ) => 'Encabezado Limpio' ), true ) . ";\n" );
file_put_contents( $arSnapDir . 'global.php', "<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export( array( sha1( 'All Clean Heading' ) => 'عنوان نظيف' ), true ) . ";\n" );
$GLOBALS['_evot_mock_mails'] = array();
update_option(
	\EvolutionTranslate\UpgradeAuditor::STATE_OPT,
	array(
		'status'             => 'running',
		'mode'               => 'upgrade',
		'from_version'       => '1.3.9',
		'to_version'         => '1.4.1',
		'cursor'             => 0,
		'total_targets'      => 1,
		'scanned'            => 0,
		'queue_ids'          => array( 201 ),
		'class_a_pages'      => 0,
		'class_a_dirty_segments' => 0,
		'class_b_count'      => 0,
		'enqueued_jobs'      => 0,
		'findings_a'         => array(),
		'findings_b'         => array(),
		'email_sent_version' => '1.4.0',
		'notify_on_complete' => true,
		'started_at'         => time(),
		'finished_at'        => 0,
		'resolved_at'        => 0,
	),
	false
);
$stZero = \EvolutionTranslate\UpgradeAuditor::runTick(
	static function ( int $pid, string $url ): string {
		return '<html><body><h1>All Clean Heading</h1></body></html>';
	}
);
evot_assert( 'done' === $stZero['status'] && 0 === (int) $stZero['class_a_pages'] && 0 === (int) $stZero['class_b_count'], 'v1.4.0 clean site completes with 0 Class A and 0 Class B findings' );
evot_assert( 0 === count( $GLOBALS['_evot_mock_mails'] ), 'v1.4.0 sends ZERO email when 0 missing translations are found' );
unset( $GLOBALS['wpdb'] );

// 33d. Verify Module 5 REST endpoints & WP-CLI commands wiring.
$restSrc14 = (string) file_get_contents( EVOT_DIR . 'includes/Rest.php' );
evot_assert( false !== strpos( $restSrc14, "'/snapshots/rebuild'" ) && false !== strpos( $restSrc14, "'/audit/run'" ) && false !== strpos( $restSrc14, "'/audit/status'" ), 'v1.4.0 Rest registers /snapshots/rebuild, /audit/run, and /audit/status behind $auth' );
$cliSrc14 = (string) file_get_contents( EVOT_DIR . 'includes/Cli.php' );
evot_assert( false !== strpos( $cliSrc14, 'function rebuild_snapshots' ) && false !== strpos( $cliSrc14, 'function audit' ) && false !== strpos( $cliSrc14, "add_command( 'evot'" ), 'v1.4.0 Cli registers wp evot audit and wp evot rebuild-snapshots' );

// 33e. Verify Class-B heuristic ignores responsive image sizes & hidden frontend search index attrs while keeping real prose.
$classBNoiseHtml = '<html><body>'
	. '<img data-ari-sizes="(max-width: 768px) 100vw, (max-width: 1200px) 50vw, 600px" '
	. 'data-sizes="(max-width: 640px) 100vw, 50vw" '
	. 'data-custom-sizes="(min-width: 1024px) 50vw, 100vw" '
	. 'data-search="modular velvet sofa sectional living room furniture" '
	. 'data-filter="hospitality contract hotel lobby seating" '
	. 'data-keywords="italian leather sofa factory direct wholesale" '
	. 'data-desc="Handcrafted modular sofa engineered for luxury hotels" />'
	. '</body></html>';
$classBFinds = \EvolutionTranslate\DomExtractor::detectSuspiciousDataAttrs( $classBNoiseHtml );
evot_assert( 1 === count( $classBFinds ) && 'data-desc' === ( $classBFinds[0]['attr'] ?? '' ), 'v1.4.0 Class-B heuristic ignores data-ari-sizes/data-sizes/media-query sizes and data-search/data-filter/data-keywords while still flagging real prose data-desc' );

// =========================================================================
// Test 34: v1.4.2 UX Polish — `lang=all` union, Class-B prefix & localized-page verification, 1-click ignore, non-red Class-B, `/audit/tick`.
// =========================================================================
// 34a. `dirty_hashes_union` & `missing_by_lang` across multiple target languages (never drops single-lang tail segments).
\EvolutionTranslate\Options::patch( array( 'target_langs' => array( 'es', 'ar' ), 'ignored_data_attrs' => array() ) );
$uHtml = '<html><body><h1>Modular Sofa Tail Check</h1><p>Spanish missing tail paragraph</p><p>Arabic missing tail paragraph</p></body></html>';
file_put_contents(
	EVOT_CACHE_DIR . 'es/global.php',
	"<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export(
		array(
			sha1( 'Modular Sofa Tail Check' )     => 'Comprobación modular',
			sha1( 'Arabic missing tail paragraph' ) => 'Párrafo ya traducido al español',
		),
		true
	) . ";\n"
);
file_put_contents(
	EVOT_CACHE_DIR . 'ar/global.php',
	"<?php\ndefined( 'ABSPATH' ) || exit;\nreturn " . var_export(
		array(
			sha1( 'Modular Sofa Tail Check' )      => 'فحص الأريكة',
			sha1( 'Spanish missing tail paragraph' ) => 'فقرة مترجمة للعربية',
		),
		true
	) . ";\n"
);
$uBundle = \EvolutionTranslate\DomExtractor::extractBundle( 0, 'https://example.com/', array( 'es', 'ar' ), $uHtml );
evot_assert( 2 === count( $uBundle['dirty_hashes_union'] ?? array() ), 'v1.4.2 extractBundle computes cross-language dirty_hashes_union covering all missing tails' );
evot_assert( 1 === count( $uBundle['missing_by_lang']['es'] ?? array() ) && 1 === count( $uBundle['missing_by_lang']['ar'] ?? array() ), 'v1.4.2 extractBundle returns accurate per-language missing_by_lang map' );

// 34b. Class-B built-in prefix ignores (`data-select-*`, `data-prefill-*`, `data-item-title`) + secondary target-language verification (`data-sw-name`).
$srcHtmlB2 = '<html><body>'
	. '<div data-select-material="Italian top grain leather choice" '
	. 'data-prefill-note="Request custom hotel quote today" '
	. 'data-item-title="Modular Corner Sofa M2059" '
	. 'data-sw-name="Full Grain Italian Leather" '
	. 'data-desc="Handcrafted luxury modular sofa for hotels">Card</div>'
	. '</body></html>';
$trHtmlB2 = '<html><body>'
	. '<div data-sw-name="Cuero italiano de plena flor" '
	. 'data-desc="Handcrafted luxury modular sofa for hotels">Tarjeta</div>'
	. '</body></html>';
$b2Finds = \EvolutionTranslate\DomExtractor::detectSuspiciousDataAttrs( $srcHtmlB2, 15, $trHtmlB2 );
evot_assert( 1 === count( $b2Finds ) && 'data-desc' === ( $b2Finds[0]['attr'] ?? '' ), 'v1.4.2 Class-B ignores data-select-*/data-prefill-*/data-item-title and suppresses already-localized data-sw-name via target-lang check' );

// 34c. Pure Class-B hints do NOT set red `has_issues=true` and 1-click `ignoreDataAttr()` persists + prunes live findings.
update_option(
	\EvolutionTranslate\UpgradeAuditor::STATE_OPT,
	array(
		'status'                 => 'done',
		'mode'                   => 'upgrade',
		'from_version'           => '1.4.1',
		'to_version'             => '1.4.2',
		'cursor'                 => 1,
		'total_targets'          => 1,
		'scanned'                => 1,
		'queue_ids'              => array(),
		'class_a_pages'          => 0,
		'class_a_dirty_segments' => 0,
		'class_b_count'          => 2,
		'enqueued_jobs'          => 0,
		'findings_a'             => array(),
		'findings_b'             => array(
			array( 'post_id' => 10, 'title' => 'Home', 'url' => 'https://example.com/', 'attr' => 'data-desc', 'sample' => 'Sample one two three' ),
			array( 'post_id' => 11, 'title' => 'About', 'url' => 'https://example.com/about/', 'attr' => 'data-desc', 'sample' => 'Another one two three' ),
		),
		'email_sent_version'     => '',
		'dismissed_version'      => '',
		'notify_on_complete'     => true,
		'started_at'             => time(),
		'finished_at'            => time(),
		'resolved_at'            => 0,
	),
	false
);
$sumOnlyB = \EvolutionTranslate\UpgradeAuditor::getSummary();
evot_assert( false === $sumOnlyB['has_issues'] && true === $sumOnlyB['has_class_b_hints'] && true === $sumOnlyB['has_b_hints'], 'v1.4.3 pure Class-B hints never flag red has_issues=true and expose has_b_hints=true' );

$ignRes = \EvolutionTranslate\UpgradeAuditor::ignoreDataAttr( 'data-desc' );
evot_assert( true === $ignRes['ok'] && 2 === (int) $ignRes['removed'] && 0 === (int) $ignRes['summary']['class_b_count'], 'v1.4.2 ignoreDataAttr persists ignored_data_attrs and removes matching Class-B rows immediately' );
$afterIgnFinds = \EvolutionTranslate\DomExtractor::detectSuspiciousDataAttrs( $srcHtmlB2, 15, $trHtmlB2 );
evot_assert( 0 === count( $afterIgnFinds ), 'v1.4.2 subsequent scans honor persisted ignored_data_attrs' );
\EvolutionTranslate\Options::patch( array( 'ignored_data_attrs' => array() ) );

// 34d. Verify new REST endpoints `/audit/tick`, `/audit/ignore-attr`, `lang=all` handling, Admin running lock & upgraded prompts.
$restSrc142  = (string) file_get_contents( EVOT_DIR . 'includes/Rest.php' );
$adminSrc142 = (string) file_get_contents( EVOT_DIR . 'includes/Admin.php' );
$jsSrc142    = (string) file_get_contents( EVOT_DIR . 'includes/Assets/admin.js' );
evot_assert( false !== strpos( $restSrc142, "'/audit/tick'" ) && false !== strpos( $restSrc142, "'/audit/ignore-attr'" ) && false !== strpos( $restSrc142, "'all' === \$langReq" ), 'v1.4.2 Rest registers /audit/tick, /audit/ignore-attr, and lang=all support' );
evot_assert( false !== strpos( $adminSrc142, 'evotBtnAuditTickLoop' ) && false !== strpos( $adminSrc142, 'data-ignore-attr' ) && false !== strpos( $adminSrc142, 'batches?lang=all&only_dirty=1' ) && false !== strpos( $adminSrc142, '/audit/tick' ), 'v1.4.2 Admin disables copy while running, adds browser tick button, ignore button, and upgraded 1-shot AI prompt' );
evot_assert( false !== strpos( $jsSrc142, '/audit/tick' ) && false !== strpos( $jsSrc142, '/audit/ignore-attr' ), 'v1.4.2 admin.js wires foreground audit tick poller and 1-click ignore-attr handler' );

// 34e. `UpgradeAuditor::markAutoRepairedIfClean()` clears `findings_a`, `class_a_pages`, `class_a_dirty_segments` & Admin never renders stale Class-A rows after resolution.
update_option(
	\EvolutionTranslate\UpgradeAuditor::STATE_OPT,
	array(
		'status'                 => 'done',
		'mode'                   => 'upgrade',
		'from_version'           => '1.4.1',
		'to_version'             => '1.4.2',
		'cursor'                 => 3,
		'total_targets'          => 3,
		'scanned'                => 3,
		'queue_ids'              => array(),
		'class_a_pages'          => 2,
		'class_a_dirty_segments' => 9,
		'class_b_count'          => 0,
		'enqueued_jobs'          => 4,
		'findings_a'             => array(
			array( 'post_id' => 10, 'title' => 'Home', 'url' => 'https://example.com/', 'langs' => array( 'es' ), 'dirty_count' => 5, 'min_coverage' => 88.0 ),
			array( 'post_id' => 11, 'title' => 'About', 'url' => 'https://example.com/about/', 'langs' => array( 'ar' ), 'dirty_count' => 4, 'min_coverage' => 90.0 ),
		),
		'findings_b'             => array(),
		'email_sent_version'     => '1.4.2',
		'dismissed_version'      => '',
		'notify_on_complete'     => true,
		'started_at'             => time() - 60,
		'finished_at'            => time() - 30,
		'resolved_at'            => 0,
	),
	false
);
\EvolutionTranslate\UpgradeAuditor::markAutoRepairedIfClean();
$stRepaired = \EvolutionTranslate\UpgradeAuditor::getState();
evot_assert( ! empty( $stRepaired['resolved_at'] ) && empty( $stRepaired['findings_a'] ) && 2 === count( (array) ( $stRepaired['resolved_history'] ?? array() ) ), 'v1.4.3 markAutoRepairedIfClean clears findings_a and archives summary into resolved_history' );
evot_assert( 0 === (int) $stRepaired['class_a_pages'] && 0 === (int) $stRepaired['class_a_dirty_segments'] && 2 === (int) $stRepaired['resolved_pages'], 'v1.4.2 markAutoRepairedIfClean zeroes class_a_pages/dirty_segments and preserves resolved_pages telemetry' );
evot_assert( false !== strpos( $adminSrc142, 'if ( $auResolved && ! $auIsRunning )' ) && false !== strpos( $adminSrc142, 'elseif ( ! empty( $auFindingsA ) && $auClassA > 0 )' ), 'v1.4.2 Admin never renders stale Class-A table once resolved_at is set' );
evot_assert( false !== strpos( $adminSrc142, '<details class="evos-mt-14" id="evotAuditClassBWrap"' ) && false !== strpos( $adminSrc142, '全站无未译内容' ), 'v1.4.3 Admin collapses Class-B hints inside <details> and shows clean green status when Class-A is 0' );
evot_assert( false !== strpos( $jsSrc142, "startAuditPoller(2000)" ) && false !== strpos( $jsSrc142, "setTimeout(tickStep, 2000)" ), 'v1.4.3 admin.js auto-polls /audit/tick every 2s whenever Dashboard opens in running state' );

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
