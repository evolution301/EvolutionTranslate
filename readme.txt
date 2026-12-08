=== EvolutionTranslate ===
Contributors: evolution301
Tags: translation, multilingual, seo, hreflang, ai-localization
Requires at least: 5.8
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.0.10
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI-native whole-page semantic localization engine with O(1) compiled PHP snapshots, <b1>/<a1> tag reordering, 95% Google indexation gate, and open AI Agent REST API.

== Description ==

EvolutionTranslate replaces bloated legacy translation plugins with an O(1) zero-SQL compiled snapshot architecture, whole-sentence inline-tag reordering, a 95% Readiness Indexation Gate, Contact Form 7 inquiry language attribution, and native EvolutionCache synergy.

== Changelog ==

= 1.0.10 =
* Fixed mobile header switcher auto-mount on non-English languages (Arabic/Russian/etc.) by adding language-independent burger selectors and `data-ec-live="1"`.

= 1.0.9 =
* Fixed stray closing `</div>` in `Admin::renderPage()` Tab 5 that prematurely closed WordPress `#wpbody-content` and caused `#wpfooter` (`Thank you for creating with WordPress.` / WP version) to float behind the console.
* Added `?evot_v=EVOT_VERSION` cache-busting query arg on `admin.css` and `admin.js` so themes or security plugins stripping WordPress `?ver=` can never serve stale cached admin stylesheets after upgrades.
* Added automated HTML tag-balance regression assertions (`<div>`, `<section>`, `<form>`, `<aside>`) for `Admin.php` in `tests/run-tests.php`.

= 1.0.8 =
* Added Mode B post-type checkboxes (posts, pages & custom product CPTs) and 1-click backfill enqueue for untranslated (<95%) content, plus sanitized Glossary prompt examples.

= 1.0.7 =
* Updated LLM provider presets and README documentation to remove outdated hardcoded model versions (now clean provider buttons for DeepSeek / Google Gemini / OpenAI / Anthropic Claude with open editable Model ID field supporting `deepseek-flash` and any latest model).

= 1.0.6 =
* Made WP Admin UI and plugin copy completely tool-agnostic ("AI 接管 & 自动队列", supporting Cursor / Claude Code / Codex / Antigravity and any AI coding agent) and raised global compiled snapshot cap from 25,000 to 100,000 segments/lang for large multi-hundred-product sites.

= 1.0.5 =
* Added automatic + manual-compatible `BrandProfiler` (`includes/BrandProfiler.php`): automatically scans Homepage, About / About Us, and Contact / Contact Us (including Organization JSON-LD, H1/lead prose, certifications, trade acronyms, SKU codes, and contact emails) with zero external API cost to pre-populate `brand_context` and merge `protected_terms` non-destructively. Adds 1-click "Auto-Detect from Home / About / Contact" (and optional LLM polish) in Admin Tab 4, `POST /wp-json/evolutiontranslate/v1/profile/detect`, and `wp evolutiontranslate detect_profile` (154 regression assertions).

= 1.0.4 =
* Deepened EvolutionCache (`v2.3+`) sibling synergy: added `data-ec-keep="1"` to inline `#evot-switcher-css` (preventing Critical CSS clipping of mobile header/dock switchers), hooked `update_option_evolution_translate_settings` so WP Admin language changes instantly sync into EvolutionCache `config.json`, and stopped creating orphan `trp_settings` on fresh installs (138 regression assertions).

= 1.0.3 =
* Added dedicated mobile language switcher placement decoupled from desktop (`header` auto-mounted left of burger with graceful fallback, `bottom-left` & `bottom-right` mobile-only floating dock with upward dropdown and safe-area support, configurable breakpoint & bottom offset, plus live 390px phone preview in Tab 3; 135 regression assertions).

= 1.0.2 =
* Fixed raw-text `<script>`/`<style>` and HTML comment tokenization lockups in `DomExtractor`, enabled `<textarea>` `placeholder`/`aria-label` localization, enforced strict 95% gate on untranslated archives while preserving Rank Math robots keys in `SeoHead`, and expanded full CF7 validation localization in `FormBridge` (118 regression assertions).

= 1.0.1 =
* Scoped `REQUEST_URI` prefix stripping to `parse_request` for EvolutionCache isolation, added 15ms loopback extractor, and synced language prefixes to EvolutionCache config.

= 1.0.0 =
* Initial public release with Evolution Suite VI 2.0 Leica Silver UI, 15 REST takeover endpoints, 95% Indexation Gate, and native GitHub Releases updater.
