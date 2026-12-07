# EvolutionTranslate

**AI-Native Whole-Page Semantic Localization Engine for WordPress** — zero frontend SQL queries (`O(1)` compiled PHP snapshots), `<b1>/<a1>` compound sentence tag reordering, **95% Readiness Indexation Gate**, SHA-1 permanent locks for static pages, unattended async translation queue for new posts, and full remote takeover via Antigravity / Claude Code REST API.

[中文文档 (README.zh-CN.md)](./README.zh-CN.md) · [Brand VI 2.0 Specification](./vi-system/EVOLUTION_SUITE_VI_SYSTEM.md)

---

## Why EvolutionTranslate?

Legacy WordPress translation plugins split HTML into isolated word fragments, bloat MySQL with `500MB–1GB` `FULLTEXT` tables, and expose raw machine-translated pages that Google flags as **"Crawled - currently not indexed"**.

`EvolutionTranslate` replaces them cleanly:
1. **`O(1)` Compiled Snapshot Storage**: Stores translations in compact indexed tables and compiles per-page PHP array snapshots (`wp-content/cache/evolution-translate/{lang}/bundle-{id}.php`) — **`0` SQL queries on visitor requests**.
2. **Block-Level `<b1>` / `<a1>` Tag Reordering**: Extracts complete sentences with numbered inline placeholders so AI freely reorders phrases into natural Spanish, Russian, Arabic, French, or Portuguese syntax, reconstructed via a zero-XSS whitelist.
3. **95% Readiness Indexation Gate**: Pages below `95%` translation coverage automatically emit `noindex, follow` and stay excluded from `hreflang` and XML Sitemaps until ready.
4. **Static Pages Locked Forever + Daily Posts Automated**: Static pages lock via SHA-1 hashes (zero wasted re-translation); newly published posts automatically enter the async queue (via DeepSeek V3 / Gemini / OpenAI / Claude OR zero-API-cost Antigravity takeover).
5. **Drop-In TranslatePress Replacement**: Keeps clean English URL slugs (`/es/about/`, `/ar/about/`), registers `[language-switcher]` compatibility alias, and selectively imports only `status=2` human-reviewed strings.

## Quick Verification

```bash
php -l evolution-translate.php
node --check includes/Assets/admin.js
php tests/run-tests.php
```

## License

GPL-2.0-or-later
