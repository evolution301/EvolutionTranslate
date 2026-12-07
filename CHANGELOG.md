# Changelog

All notable changes to **EvolutionTranslate** are documented in this file.

## [1.0.1] - 2026-12-07

### Fixed & Improved
- **EvolutionCache (`FeatherCache`) Full-Page Cache Key Isolation (`Router`)**: Scoped `$_SERVER['REQUEST_URI']` prefix stripping strictly inside `do_parse_request` / `parse_request` and immediately restored the localized `/<lang>/...` URI afterward so outer page caches and redirect MU-plugins always observe the true language path.
- **15ms Local Container Loopback Extractor (`DomExtractor`)**: Prioritized direct `127.0.0.1` loopback with `Host` + `X-Forwarded-Proto` headers to bypass Cloudflare round-trip latency and WAF during bulk page bundle extraction.
- **Directory Prefix Sync (`CacheBridge`)**: Automatically syncs active `EvolutionTranslate` target language slugs into `EvolutionCache` `config.json` when TranslatePress is deactivated.

## [1.0.0] - 2026-12-07

### Added
- **O(1) Compiled Snapshot Engine (`BundleStore`)**: Lightweight indexed `wp_evot_segments`, `wp_evot_queue`, and `wp_evot_media_map` tables paired with OPcache-resident PHP array snapshots (`0` SQL queries on frontend requests, `-95%+` DB footprint vs legacy translation plugins).
- **Whole-Sentence `<b1>` / `<a1>` Tag Reordering Protocol (`DomExtractor`)**: Non-destructive HTML5 lexical extractor that preserves modern attributes (`popover`, `focusgroup`, `hidden="until-found"`) while allowing inline bold/link phrases to reorder naturally in target languages, with zero-XSS whitelist reconstruction and legacy leaf-node fallback.
- **95% Readiness Indexation Gate (`SeoHead`)**: Automatically emits `noindex, follow` and excludes incomplete (`< 95%`) translations from `hreflang` clusters and XML Sitemaps until ready; auto-unlocks `index, follow` + `hreflang` + Rank Math / standalone Sitemap once `>= 95%`.
- **Dual-Track Transcreation & Daily Article Queue (`LlmClient`, `QueueWorker`)**: SHA-1 permanent lock for static pages + automatic background semantic translation for newly published posts (DeepSeek V3, Gemini 2.5 Flash, OpenAI GPT-4o, Claude Sonnet).
- **Antigravity AI Full-Takeover REST API (`Rest`, `Cli`)**: 15 REST endpoints (`/wp-json/evolutiontranslate/v1/*`) and `wp evolutiontranslate` CLI commands.
- **Full-Funnel Form & Lead Attribution (`FormBridge`)**: Injects `window.EVOT_LANG`, localizes Contact Form 7 AJAX feedback messages, and tags inquiries/emails with `Visitor Language`.
- **Clean Selective TranslatePress Importer (`MigratorTrp`)**: Imports `status=2` human-verified translations by default while discarding `status=1` machine-translated garbage.
- **Evolution Suite VI 2.0 UI (`Admin`, `FrontendSwitcher`)**: Leica Silver & Pure Monochrome (`V5`) WP Admin console with Apple Segmented Pill navigation (`V2`), Asymmetric Bento cockpit (`V1`), Three-Column Bilingual & Media/PDF Override Studio (`V3`), and 5 frontend language switchers (`V1` `0px` vector SVG flag + uppercase code dropdown default, compatible with `[language-switcher]`).
- **Native GitHub Releases Auto-Updater (`Updater`)**: License-free member distribution with 1-click WordPress native updates from `evolution301/EvolutionTranslate`.
