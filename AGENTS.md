# EvolutionTranslate — AI Agent Takeover & Engineering Guide (`AGENTS.md`)

`EvolutionTranslate` is an AI-native, zero-SQL-hot-path WordPress semantic localization engine built as the sister plugin to `EvolutionCache` (`Evolution Suite` VI 2.0: Leica Silver & Pure Monochrome `V5`).

---

## 1. Visual Identity & UI Rules (Mandatory)

Whenever modifying `includes/Admin.php`, `includes/Assets/admin.{css,js}`, or `includes/FrontendSwitcher.php`, strictly follow **`vi-system/EVOLUTION_SUITE_VI_SYSTEM.md`** and **`vi-system/tokens.css`**:
- **Palette (`V5` Leica Silver & Pure Monochrome)**: `#F4F4F5` outer silver canvas, `#FFFFFF` cards, `#09090B` / `#18181B` obsidian ink & primary buttons (`17.1:1 AAA`), `6px` micro-signal dots (`#0284C7` ok / `#D97706` guarded / `#E11D48` error). Never flood buttons, KPI numbers, or table cells with saturated green or purple gradients.
- **Navigation & Studio**: `V2` Apple Segmented Pill Track (`focusgroup="tablist nomemory"`, `hidden="until-found"` panels) + `V3` Three-Column Bilingual & Media/PDF Override Studio (zero frontend iframes).
- **Frontend Switcher**: `V1` (`0px` sharp border, inline vector `24×16` SVG flags, uppercase `EN / FR / ES` code dropdown) by default; compatible with `[evolution_lang_switcher]` and `[language-switcher]`.

---

## 2. Remote AI Agent Full-Site Takeover Workflow (`/wp-json/evolutiontranslate/v1`)

Authenticate every request with header `X-EvolutionTranslate-Key: <48-char key from WP Admin -> EvoTranslate -> Tab 5>`.

1. **Inspect Site Status & Languages**:
   `GET /wp-json/evolutiontranslate/v1/status`
2. **Configure Brand Context & Protected Terms (Once per Site)**:
   `POST /wp-json/evolutiontranslate/v1/settings` with `{"brand_context": "...", "protected_terms": "BrandName\nModelPrefix"}`
3. **Optional Clean Import from Legacy TranslatePress**:
   `POST /wp-json/evolutiontranslate/v1/import-trp` with `{"mode": "human_only"}` (imports `status=2` human strings only; rejects `status=1` machine slop).
4. **Pull Whole-Page Semantic Bundles**:
   `GET /wp-json/evolutiontranslate/v1/batches?lang=es&limit=5&only_dirty=1`
5. **Translate via Dual-Track Rules**:
   - **Track A (`ctx` = `title` | `meta_desc` | `jsonld`)**: Perform native buyer keyword **Transcreation** (`title <= 65` chars, `meta_desc <= 158` chars).
   - **Track B (`ctx` = `block` | `body` | `alt` | `attr`)**: Translate with full page awareness. Preserve `<b1>...</b1>`, `<a1>...</a1>`, `<em1>...</em1>`, `<span1>...</span1>` pairs intact while reordering phrases naturally for target grammar. Keep all SKUs, certifications, and phone numbers verbatim.
6. **Push & Lock (`status = 2`)**:
   `POST /wp-json/evolutiontranslate/v1/push`
   `{"lang": "es", "post_id": 12, "status": 2, "segments": [{"seg_hash": "...", "ctx": "...", "source": "...", "translated": "..."}]}`
   - Automatically recalculates page coverage (`>= 95%` unlocks `index, follow`, `hreflang`, and XML Sitemap!), compiles `O(1)` OPcache PHP snapshots, purges `EvolutionCache`, and returns exact `purged_urls` for optional edge/Cloudflare invalidation.
7. **Zero-API-Key Incremental Auto-Check (Recurring Scheduled Task)**:
   `GET /wp-json/evolutiontranslate/v1/queue/pending`
   - Millisecond-fast queue heartbeat (zero DOM scan). If `pending_posts === 0`, exit silently with zero wasted LLM work; otherwise pull only those changed `post_id` bundles, push `status=2`, and drain the queue (which also silences the fallback email digest automatically).
