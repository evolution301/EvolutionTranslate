# EvolutionTranslate

> **专为外贸独立站、品牌出海与 Google 多语高收录打造的 WordPress AI 原生整页语义多语言插件**

[![Release](https://img.shields.io/github/v/release/evolution301/EvolutionTranslate?color=09090b)](https://github.com/evolution301/EvolutionTranslate/releases)
[![WordPress](https://img.shields.io/badge/WordPress-5.8%2B-09090b)](https://wordpress.org/)
[![PHP](https://img.shields.io/badge/PHP-7.4%2B-09090b)](https://www.php.net/)
[![Tests](https://img.shields.io/badge/Assertions-337%20Passed-09090b)](#验证与开发)
[![License](https://img.shields.io/badge/License-GPL--2.0--or--later-09090b)](./LICENSE)

**核心一句话**：把传统多语言插件的“碎词机翻 + 大表慢查询 + 拖垮 Google 收录”彻底重写——**前台 `0` 次 SQL 查询、整句级母语语序重排、未满 `95%` 自动防收录保护、静态页一次精翻永久锁死、日更博客全自动翻译，并通过开放 REST API 原生支持任意 AI 编程工具（Cursor / Claude Code / Codex / Windsurf / ZCode / Antigravity 等）一键零 API 费远程接管与每日定时增量巡检。**

---

## v1.3.0 更新说明（开源红队安全加固版）

1. **5 层 REST API 鉴权与防爆破体系（`Rest` + `Options` + `Admin`）**：
   - 新增 **IP 级滑动窗口防爆破限流**（10 分钟内同一 IP 鉴权连续失败 15 次 → 自动返回 `HTTP 429` 锁定 15 分钟，合法密钥通过后自动清零）；
   - Tab 5 新增 **「允许外部密钥远程接管」总开关（`remote_api_enabled`）**（纯用 Mode B 时可彻底关闭外部密钥入口）与 **可选 IPv4/IPv6/CIDR 白名单（`remote_api_ip_allowlist`）**；
   - 所有 `/wp-json/evolutiontranslate/v1/*` 响应强加 `Cache-Control: no-store`、`X-Content-Type-Options: nosniff`、`X-Robots-Tag: noindex, nofollow`，防止 CDN/代理误缓存敏感接口。
2. **彻底根治反射型 DOM XSS 与同源 SSRF 封堵（`FrontendSwitcher` + `DomExtractor`）**：
   - 浏览器语言推荐条彻底移除 `innerHTML` 拼接，改用纯 DOM API（`createElement` + `textContent` + 协议校验 `href`）与 `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` 安全编码；
   - `DomExtractor::fetchSourceHtml()` 强制同源主机校验（`isSameOriginUrl()`），非本站域名一律拦截拒发。
3. **快照目录锁死与纵深防御（`BundleStore` + `MigratorTrp` + `Notifier`）**：
   - 所有编译态 PHP 快照头部自动注入 `defined('ABSPATH') || exit;`，缓存目录自动生成 `.htaccess` 与 `web.config` 禁止直访；
   - 媒体/PDF 覆盖 URL 严格白名单 `http(s)://` 与站内相对路径 `/...`（拦截 `javascript:`/`data:`/`//`）；`MigratorTrp` 动态表名强校验 `/^[A-Za-z0-9_]+$/`；邮件标题剔除 CRLF 控制字符防邮件头注入。

---

## v1.2.0 更新说明（历史核心里程碑）

1. **解决“不想用外部 AI 工具，希望从头到尾全靠 API 高质语义翻译全站”的痛点**：
   - **底层语义引擎 2.0（`LlmClient` + `Glossary`）**：用短数字索引（`"1".."25"`）替代 40 位 SHA-1 哈希，消除抄错漏译并立省 ~30% Token；输出上限提至 `16384`（修复推理模型思考链占满导致空响应的隐患）；
   - **5 维硬核质检 + 自动局部修复回路**：自动校验 `<b1>/<a1>` 标签配对、SKU/集装箱/国际认证号（`ISO 9001:2015`、`FSC-C...`、`BS 5852`、`CAL 117`、`40HQ`）、受保护品牌名、SEO 字符上限（`Title ≤ 65`、`Meta ≤ 158`）与“疑似照抄未翻”；发现违例自动发起 1 次定向修复，**坏 `<b1>/<a1>` 标签坚决拒写绝不污染前台 DOM**；
   - **推理速度与成本可控（`llm_effort`）**：`low`（极速省钱 · 默认）自动在 DeepSeek/OpenAI 传 `reasoning_effort: low`、在 Gemini Flash 传 `thinkingBudget: 0`（实测速度提升 3–10 倍、省 70%+ 思考 Token，遇到旧网关 400 自动优雅降级重试）；`high` 适合核心落地页深度润色；
   - **从头到尾全站一键托管进度条**：Tab 5 模式 B 新增 **「① 一键存量未满 95% 入队」→「② 连续推进直到翻完（实时进度条 + 随时暂停）」**，无需干等 WP-Cron 慢慢跑，几分钟直推完稿。
2. **解决“API 译文效果不满意怎么快速调校与重翻”的痛点**：
   - 新增 **4 档翻译风格语气**（高定品牌克制风 / B2B 工程贸易风 / B2C 种草转化风 / 严谨直译风）、**9 大外贸语种反翻译腔商贸指南**（如西语正式 `usted`、俄语地道行业词防英文直译腔）及 **自定义翻译纠偏备注（`llm_custom_prompt`）**；
   - 新增 **实时语义质量试翻沙箱（`POST /llm/preview`）**：边改模型/风格/纠偏备注边点击「按当前规则试翻 4 段」，秒看译文与 5 维质检绿标，满意再全站开跑；
   - Tab 2 校对台新增 **「AI 按当前规则重翻本页」（`POST /queue/retranslate`）**：不满意的单页一键按新风格重翻，自动保护 `status=2` 人工锁定译文。
3. **阿拉伯语 RTL 字距高优先级加固（`SeoHead`）**：将 `letter-spacing: 0 !important` 显式锁定至 `html[dir="rtl"] body`，彻底覆盖高优先级子主题 `body` 字距规则。

---

## v1.1.0 更新说明（历史核心里程碑）

1. **解决“老页面改稿后覆盖率失真、半成品误暴露给 Google”的隐患**：
   - 编辑并保存已发布文章/页面时，`QueueWorker::onSavePost()` 现自动调用 `<5ms` 无回环本机覆盖率重算（`DomExtractor::recalcPostCoverageLocal()`）——**大改跌破 `95%` 立即重挂 `noindex, follow` 门禁**，小改仍 `≥95%` 保持收录不误伤，且只将真正变脏的语种送入待补翻队列；
   - 专门兼容真实生产站点边界：自定义 PHP 模板空正文页不被误覆写为 `0%`、SKU-only 标题页不被误标 `100%`、GeneratePress 隐藏标题页/自带 `<h1>` 页与 Rank Math `%title%` 模板变量不再造成误降分，且渲染全程 `ob_start()` 隔离绝不污染 Gutenberg REST JSON。
2. **解决“模式 A 零 API 费接管后发新文容易忘补翻”的痛点（定时巡检 + 自愈邮件兜底）**：
   - 新增毫秒级增量心跳接口 **`GET /wp-json/evolutiontranslate/v1/queue/pending`**（零 DOM 扫描，按 `post_id` 聚合输出真实待翻总数与脏语种），并在后台 Tab 5 接管指令中原生引导 AI 顺手挂好每日增量定时巡检任务（`pending_posts = 0` 直接静默退出）；
   - 新增 **未翻译变更邮件兜底提醒（`Notifier`）**：支持 **每日定时汇总（`daily`，默认） / 变更后 30 分钟合并聚合（`debounce_30m`） / 关闭（`off`）** 三档节奏，收件箱留空自动读取 WP 管理员邮箱（支持逗号多收件人），提供后台一键 **「发送测试邮件」**（`POST /notify/test`）实测 SMTP；**具备自愈静默机制**——发信前实时复查队列，若本机 AI 已提前翻完则自动不发邮件，且邮件正文永不包含明文密钥；
   - 同步拦截幽灵告警：文章转草稿、进回收站或删除时自动清除 `wp_evot_queue` 待办行，并支持插件静默升级自动补齐定时任务。
3. **补齐后台多语种状态全局可见性与精准 CDN 缓存联动**：
   - 在 WordPress **文章 / 页面 / 自定义产品 CPT 列表页**新增 `O(1)` 内存直读的 **「多语言状态」** 徽章列（`完稿 / 待补翻 / 未翻译`），并在顶部 Admin Bar 显示实时待补翻篇数角标；
   - `POST /push` 升级为**分段推送安全清队**（仅当页面达标或 `dirty_count === 0` 才标 `done`，避免分批推送中途丢队列）并返回精确 **`purged_urls`** 列表，同时触发 `evot_after_purge_urls` 与可选 Cloudflare 精准清缓存；`GET /batches` 发现已 100% 完稿页面时也会自动自愈清理残留队列。

---

## 为什么我们比市面上的多语言插件更好？

市面上常见的 WordPress 多语言方案（TranslatePress、WPML、Polylang、Weglot、GTranslate）几乎都诞生于“前 AI 时代”，在外贸独立站与 Google SEO 实战中普遍存在 **5 个致命硬伤**。`EvolutionTranslate` 是从底层架构直接针对这些痛点重写的：

| 对比维度 | **EvolutionTranslate（本插件）** | TranslatePress | WPML | Weglot / GTranslate |
|---|---|---|---|---|
| **前台数据库开销** | **`0` 次 SQL 查询**（`O(1)` 编译态 PHP 快照直驻 OPcache） | 动辄 `500MB–1GB` `FULLTEXT` 字典大表，高并发慢查询拖垮服务器 | 多表复杂 JOIN + 拷贝整站多份文章记录，后台与前端均变慢 | 依赖外部代理/CDN 转发，存在延迟与第三方单点风险 |
| **翻译质量与语序** | **整句 `<b1>`/`<a1>` 块级重排**，带加粗/内链长句可按母语自然倒装，零 XSS 白名单还原 | 按 DOM 碎节点切词，加粗/链接前后割裂，阿语/俄语/西语语序生硬 | 靠人工逐页建副本或普通机翻接口，维护成本极高 | 普通机翻为主，难以做行业人设与买手词本地化 |
| **Google 多语收录保护** | **独创 `95%` 完稿收录门禁**：未达标页面与未译归档页自动 `noindex` 且移出 `hreflang`/Sitemap，达标自动放行 | 无完稿门禁，半成品机翻页直接喂给 Google，极易触发 **「已抓取-当前未编入索引」** | 需人工逐页管控索引状态，极易漏配 | 开通即全站暴露机翻页，易稀释全站抓取配额 |
| **多语 SEO（Title/Meta/FAQ）** | **Track A 母语买手词重写**（严格控字 `Title ≤ 65` / `Meta ≤ 158` + JSON-LD + 原生联动 Rank Math Sitemap） | 仅字面直译标题，且机翻 URL Slug 极易引发大面积 404/重定向 | 配置项极度繁琐，学习成本高 | 很难深度定制本地采购商搜索词 |
| **长期费用与扩展性** | **开源免费（GPL-2.0）**；静态页 SHA-1 永久锁零重翻费；支持**任意 AI 编程助手零 API 费接管**或直连 DeepSeek / Gemini / OpenAI / Claude 等最新模型 | Pro 年费 + 昂贵翻译额度 | 每年续费，多站点授权贵 | 按字数与月访问量阶梯收年费，流量一大账单飙升 |
| **外贸询盘转化闭环** | **原生内置 CF7 7 国校验本地化 + 自动在询盘邮件附带访客语种与来源外语 URL + 按页媒体/PDF 替换** | 需额外插件或手写代码折腾 | 表单联动配置复杂 | 难以无缝打通本地 CF7 与 CRM 归因 |
| **整页缓存兼容性** | 与 **`EvolutionCache`** 原生握手：精准隔离 `/es/`、`/ar/` 缓存 Key + 15ms 本机回环抽取 | 经常与整页缓存串语种或预热卡死 | 缓存预热体积翻倍，配置复杂 | 不适用本地页缓存体系 |

---

## 核心技术亮点（全部来自真实源码）

1. **`O(1)` 编译态快照引擎，前台零 SQL 查询**
   - 译文存放在轻量索引表（`wp_evot_segments`、`wp_evot_queue`、`wp_evot_media_map`），并按页编译为原生 PHP 数组快照（`wp-content/cache/evolution-translate/{lang}/bundle-{id}.php`），直接由 PHP OPcache 内存读取——**访客打开外语页时 `0` 次数据库查询**，数据库体积相比传统字典表缩小 `95%+`。
2. **块级 `<b1>` / `<a1>` 整句语序重排 + 现代 HTML5 安全隔离**
   - 传统插件遇到 `We ship <strong>30–45 days</strong> from <a href="/factory/">Foshan</a>.` 会切成 3 段孤立词组导致语法崩坏；本插件用编号占位符整句送给 AI（`We ship <b1>30–45 days</b1> from <a1>Foshan</a1>.`），让阿语、俄语、西语、法语按母语语序自然重排，再经严格白名单零 XSS 还原。
   - 单遍词法扫描严格隔离 `<script>`、`<style>` 与 `<!-- HTML 注释 -->`，原生保留 `popover`、`focusgroup`、`hidden="until-found"` 等现代属性，同时自动本地化 `<textarea>` 的 `placeholder` 与 `aria-label`。
3. **独创「95% 完稿收录门禁」保护 Google 权重**
   - 任何单页某语种覆盖率未满 **`95%`**（阈值可调）时，自动输出 `noindex, follow`，并将其从 `hreflang` 集群与 XML Sitemap 中隐藏；翻译达标瞬间自动解锁 `index, follow` 并写入 `hreflang` 与 Rank Math 多语 Sitemap。
   - 未翻译的归档页（分类、标签、作者、日期、搜索、404）严格兜底 `noindex, follow`，杜绝空壳页拖垮全站质量分。
4. **静态页永久锁死 + 日更文章全自动**
   - **静态页 SHA-1 永久锁定**：首页、产品页、工厂页精翻锁死（`status=2`），原文不变永远不重复花钱重翻；
   - **日更文章异步队列**：发布新博客自动入队，后台静默按设定好的品牌人设与术语锁完成语义翻译，支持 **DeepSeek / Google Gemini / OpenAI / Anthropic Claude** 全系最新模型或任意 OpenAI 兼容接口（Qwen / Moonshot / OpenRouter / 硅基流动 / vLLM），**模型 ID 完全开放手填、永不锁死旧版本**。
5. **开放 REST API，原生支持全系 AI Agent 一键接管与定时增量巡检（不绑死单一工具）**
   - 内置 `19` 个受高熵密钥（`X-EvolutionTranslate-Key`）保护的标准 REST 接口（`/wp-json/evolutiontranslate/v1/*`），涵盖毫秒级增量心跳 **`GET /queue/pending`**、单页精校 **`GET /inspector`** 与发信实测 **`POST /notify/test`**。
   - **不限定任何单一客户端**：无论你用的是 **Cursor、Claude Code（CC）、OpenAI Codex、Windsurf、ZCode、DSH、Antigravity**，还是任何能发 HTTP 请求的 AI Agent / 自动化脚本，在后台直接复制一条接管指令发给它，即可全自动完成「整站体检 → 设定人设 → 分批整页语义精翻 → 锁死 `status=2` → 放行 `95%` 收录门禁 → 刷新缓存 → 挂好每日增量巡检」全流程，**完全免额外翻译 API 费用**；并内置自愈邮件兜底提醒防漏翻。
6. **外贸独立站全链路转化细节拉满**
   - **20 种内置语种**（含 `ar / he / fa` 阿拉伯语、希伯来语、波斯语 RTL 从右到左自动切换 `<html lang dir="rtl">`）；
   - **5 套高定前端语言切换器 + 移动端独立展示位**：默认 `V1` `0px` 尖锐直角矢量国旗 + 大写语种码下拉；**桌面端与移动端解耦配置**，手机端可一键选择「① 顶部 Header 汉堡左侧自动挂载」或「② 左下角 / ③ 右下角仅移动端悬浮」（向上展开、适配 iPhone 安全区、避开右下角客服/返回顶部、桌面端零重复）；
   - **CF7 表单全链路本地化与归因**：内置法/西/俄/阿/葡/德/意 7 国表单校验提示词库，自动注入 `window.EVOT_LANG`，并在发往业务员的询盘邮件末尾自动标注 `Visitor Language` 与来源外语页面 URL；
   - **干净英文 URL + TranslatePress 无痛平替**：保持 `/es/about/`、`/ar/about/` 干净目录路径（不把 URL 机翻成乱码引发 404），支持一键仅回收旧 TranslatePress 里 `status=2` 的人工精品译文（自动丢弃 `status=1` 机翻垃圾），并原生兼容 `[language-switcher]` 短代码。

---

## 一、如何安装（30 秒上线）

### 方式 A：推荐直接上传 Release 安装包（支持后续后台一键自动更新）
1. 前往本仓库 [Releases 页面](https://github.com/evolution301/EvolutionTranslate/releases/latest) 下载最新版 **`evolution-translate.zip`**；
2. 登录 WordPress 后台 → **插件 → 安装插件 → 上传插件**，选择 ZIP 上传并点击**启用**；
3. 启用后插件会自动：
   - 创建轻量级索引表与 `wp-content/cache/evolution-translate/` 快照目录；
   - 生成专属高熵接口密钥（`X-EvolutionTranslate-Key`）；
   - 刷新伪静态规则并自动同步语种前缀给 `EvolutionCache`（如已安装）。
4. 后续发布新版本时，WordPress 后台「插件」页会自动收到 GitHub 官方 Release 更新提示，**一键升级、零授权码限制**。

> **环境要求**：WordPress `5.8+`、PHP `7.4+`（推荐 PHP `8.2+` 并开启 OPcache）、MySQL `5.7+` / MariaDB `10.3+`。

---

## 二、如何设置（5 分钟完成全站配置）

启用后，在 WordPress 左侧菜单点击 **EvolutionTranslate**，按后台顶部的 **5 个核心面板**依次配置即可：

### 第 1 步：语种与前端切换器（Tab 3：`语种与前端切换器`）
1. **选择源语言**（默认 `en` 英语）与**勾选目标语种**（支持 20 种主流外贸语种：`en, fr, es, ru, ar, pt, de, it, nl, pl, tr, ja, ko, zh, vi, th, id, he, fa, sv`）；
2. **挑选前端切换器样式**：内置 `v1`–`v5` 共 5 套样式（推荐默认 `v1`：`0px` 矢量国旗 + 大写语种码下拉，适配高端独立站审美）；
3. **配置移动端独立展示位（不藏进汉堡菜单）**：
   - 在 Tab 3 下方 **「移动端独立展示位」** 直接 4 选 1，右侧手机框实时预览：
     - **① 顶部 Header 栏（汉堡左侧）**：手机端自动插在主题汉堡按钮左侧，与 Logo 同排对齐（找不到汉堡时自动降级为左下角悬浮）；
     - **② 左下角悬浮（仅移动端）**：仅手机端生效、桌面端自动隐藏不重复，完美错开右下角 WhatsApp/客服与返回顶部，下拉向上展开；
     - **③ 右下角悬浮（仅移动端）** / **④ 仅随菜单折叠**；
   - 可按主题微调触发断点（默认 `1024px`）、底角安全边距（默认 `18px`）及可选 Header 汉堡 CSS 选择器。
4. **桌面端挂载到导航栏或任意位置**（三选一）：
   - 开启后台「自动追加到主导航菜单」开关；
   - 在主题模板 / 页眉插入短代码：
     ```text
     [evolution_lang_switcher preset="v1" radius="0" flags="1" label="code"]
     ```
     *(若从 TranslatePress 迁移过来，原有 `[language-switcher]` 短代码自动生效，无需逐页修改！)*
   - 或在主题 PHP 中直接调用模板标签：
     ```php
     <?php if ( function_exists( 'evolution_translate_switcher' ) ) { evolution_translate_switcher(); } ?>
     ```

### 第 2 步：设定品牌人设、术语锁与 SEO（Tab 4：`品牌语义、术语锁与 SEO` · **自动 + 手动双兼容**）
这是拉开“母语买手质感”和“廉价机翻”差距的最关键一步——**无需从零手写，插件已支持全自动识别 + 随时手动微调**：
1. **一键自动提取（零 API 费，自动扫描 首页 / About / Contact Us）**：
   - 首次启用时，插件会自动从站点标题、**首页**、**About / About Us**、**Contact / Contact Us**（含 `Organization` JSON-LD、主标题、首段摘要、认证编号、贸易术语、SKU 型号及联系邮箱）预填真实品牌背景；
   - 网站改版后，随时在 Tab 4 点击 **「从首页 / About / Contact 自动提取」** 即可秒级重新抓取并**合并保留**你之前手工写好的词条（绝不粗暴覆盖）；若已在 Tab 5 配置大模型 Key，还可点 **「AI 深度润色」** 进一步精炼人设。
2. **随时手动微调 `品牌行业人设 (Brand Context)` 与 `术语锁 (Protected Terms)`**：
   - 自动填入输入框后，你可以直接增删改调性说明或补充专属品牌词/型号（如 `NV-550`、`ISO 9001:2015`、`BS 5852`、`40HQ`、`MOQ`），确认满意后点击保存。
3. **确认 `95% 完稿收录门禁`**：建议保持默认 **`95%`**（全站翻译就绪前自动保护 Google 收录不被半成品污染）。

### 第 3 步：选择翻译引擎 / 迁移旧站（Tab 5：`AI 接管 & 自动队列`）
你可以按团队习惯自由选择以下 **两种模式（可同时配合使用）**：

- **模式 1：AI Agent 一键远程接管 + 每日增量巡检 & 邮件兜底（强烈推荐，零额外 API 费、不限工具）**
  - 在 Tab 5 页面直接点击 **「一键复制 AI 接管与定时巡检指令」**（内含站点地址与 `X-EvolutionTranslate-Key`），粘贴发给你顺手的任意 AI 编程工具——**Cursor、Claude Code（CC）、Codex、Windsurf、ZCode、DSH、Antigravity** 等全系通用，即可全自动完成整站语义精翻、双轨 SEO 重写与 `95%` 门禁解锁，并建立每日调用 `GET /queue/pending` 的轻量增量巡检任务；
  - 同卡片下方可按需调整 **「未翻译变更邮件兜底提醒」**（默认 **每日定时汇总**，可选 **变更后 30 分钟聚合** 或 **关闭**），点击 **「发送测试邮件」** 即可验证站点 SMTP；若 AI 定时任务已提前翻完，则自动静默不打扰。
- **模式 2：纯 API 全站托管 & 语义自动引擎（不想折腾外部 AI 工具时的主力全自动模式）**
  - 选择主流服务商预设（**DeepSeek `deepseek-flash`** / **Gemini Flash `gemini-3.6-flash`** / **Gemini Lite `gemini-3.5-flash-lite`（超省钱）** / **OpenAI** / **Anthropic Claude**）或接入任意 **OpenAI 兼容接口**；**模型名称（Model ID）完全开放手填**；
  - 填入 API Key 后可自由选择 **语义风格语气（4 档）**、**推理速度与成本档位（极速省钱 / 深度精翻）** 与 **自定义翻译纠偏备注**，并点 **「按当前规则试翻 4 段」** 当场验质检；满意后保存并点 **「① 一键存量未满 95% 入队」→「② 连续推进直到翻完」** 即可全站一键翻完，后续每发新文章/改老页面全自动静默补翻并刷缓存；单页不满意可在 Tab 2 校对台点 **「AI 按当前规则重翻本页」**。
- **（可选）从 TranslatePress 老站迁移**：
  - 在 Tab 5 迁移区先扫描旧表，默认选择 **`仅导入人工已审词条（status=2）`**，一键回收历史人工精华、彻底抛弃旧机翻垃圾，然后停用 TranslatePress 即可无缝切流。

---

## 三、日常如何使用？

### 1. 看懂「概览与 95% 收录大盘」（Tab 1）
- 顶部 Bento 仪表盘实时展示：**各语种已锁词条数、平均覆盖率、已放行 Google 收录页数（`index`）、受门禁保护页数（`noindex`）、编译态快照数与异步队列进度**；
- 任何页面一旦绿灯过 `95%`，即可在浏览器打开 `/es/页面/`、`/ar/页面/` 查验 `<html lang dir>`、`hreflang` 与渲染效果。

### 2. 用「按页三栏双语校对台」精修重点页面与图片（Tab 2）
- 左侧选页面与语种，中间看英文原文，右侧直接改译文并自动升为 **`status=2` 永久锁死**（后续自动队列绝不覆盖人工定稿）；
- **按页媒体/PDF 覆盖**：如果俄语站或阿语站需要换不同语言的规格书 PDF、带文字 Banner 图，可直接在校对台为该语种单独指定替换媒体 URL。

### 3. 配合全系 AI Agent 远程接管（开放 19 个 REST API 全景）
所有接口统一挂在 `/wp-json/evolutiontranslate/v1/`，通过请求头 `X-EvolutionTranslate-Key: <你的密钥>` 鉴权，**Cursor、Claude Code（CC）、Codex、Windsurf、ZCode、DSH、Antigravity** 及任意自定义脚本均可直接调用：

| # | 接口 | 方法 | 作用 |
|---|---|---|---|
| 1 | `/status` | `GET` | 读取全站语种、95% 门禁覆盖率、快照数、提醒模式与待翻篇数 |
| 2 | `/settings` | `GET` / `POST` | 读写品牌行业人设、禁译词锁、门禁阈值、风格语气、提醒节奏或轮换密钥 |
| 3 | `/rollback` | `POST` | 一键回滚上一次设置快照 |
| 4 | `/pages` | `GET` | 列出已发布页面/文章在各语种下的覆盖率与索引放行状态 |
| 5 | `/batches` | `GET` | 按页拉取整页语义包（含 Track A SEO + Track B `<b1>/<a1>` 块级正文，已完稿页自动清理残留队列） |
| 6 | `/inspector` | `GET` | 拉取单页三栏校对台详情（逐段状态、型号锁命中与媒体/PDF 清单） |
| 7 | `/push` | `POST` | 批量推回译文（传 `status: 2` 永久锁死），自动重算覆盖率、达标才清队、重编快照并返回 `purged_urls` |
| 8 | `/media` | `POST` | 保存或清空某语种的独立图片/PDF 替换映射并刷新该页缓存 |
| 9 | `/queue` | `GET` | 查看最近异步翻译队列记录与状态 |
| 10 | `/queue/pending` | `GET` | 毫秒级增量心跳接口（零 DOM 扫描，按 `post_id` 返回真实待翻篇数、语种与 `digest_hash`） |
| 11 | `/notify/test` | `POST` | 立即发送测试邮件验证站点 SMTP / `wp_mail()` 通道（无效邮箱返回 `400`） |
| 12 | `/queue/enqueue` | `POST` | 将单篇或全站未满 `95%` 存量内容送入异步待译队列 |
| 13 | `/queue/run` | `POST` | 立即推进若干条后台大模型翻译队列任务（返回剩余篇数与任务数供前台进度条续跑） |
| 14 | `/queue/retranslate` | `POST` | 按新风格/术语表重翻指定页面或全站 `status < 2` 译文（默认保护人工锁，可选 `run_now: true`） |
| 15 | `/llm/preview` | `POST` | 实时语义质量试翻沙箱（支持传入未保存的模型/语气/纠偏备注，立即返回 4 段译文与 5 维质检结果） |
| 16 | `/snapshots/compile` | `POST` | 手动全量重编 `O(1)` PHP 快照并可选重扫覆盖率 |
| 17 | `/import-trp` | `GET` / `POST` | 预览并按 `human_only` 模式纯净回收 TranslatePress `status=2` 人工译文 |
| 18 | `/test-llm` | `POST` | 实测大模型 API 连通性（支持界面未保存参数的即时测试） |
| 19 | `/profile/detect` | `POST` | 自动扫描首页 / About / Contact 生成品牌人设与合并术语锁（零 API 费，可选 `use_llm` 与 `apply`） |

### 4. 运维自动化（WP-CLI 命令）
适合服务器脚本与 CI 巡检：

```bash
wp evolutiontranslate status       # 查看各语种覆盖率、95% 门禁与队列状态
wp evolutiontranslate scan         # 扫描已发布页面/文章并更新覆盖率基线
wp evolutiontranslate compile      # 重编全部 O(1) PHP 静态快照并清缓存
wp evolutiontranslate queue        # 推进/检查后台异步翻译队列
wp evolutiontranslate import_trp   # CLI 模式导入 TranslatePress status=2 译文
wp evolutiontranslate detect_profile --apply  # 自动从首页/About/Contact 提取并合并品牌人设与术语锁
wp evolutiontranslate rotate_key   # 一键轮换 REST API 接管密钥
```

---

## 四、常见问题（FAQ）

1. **为什么刚装完打开 `/es/` 页面源码看到 `noindex, follow`？**
   这是 `95% 完稿收录门禁` 正在保护你的网站，防止半成品英文混排页面被 Google 抓走拉低整站评分。当该页翻译覆盖率达到 `95%` 后会自动变为 `index, follow` 并进入 `hreflang` 与 Sitemap。
2. **我已经装了 TranslatePress，切过来会丢 URL 权重或 404 吗？**
   不会。本插件保持干净的目录式结构（`/es/original-slug/`、`/ar/original-slug/`），不篡改英文 slug，且默认兼容 `[language-switcher]` 短代码。建议先导入 `status=2` 人工译文 → 跑完核心页语义精翻 → 停用 TranslatePress → 刷新全站缓存。
3. **会和 `EvolutionCache` 或 Cloudflare 冲突、导致中英文串页吗？**
   不会。`v1.0.1+` 已实现路由前缀精确作用域隔离，并与 `EvolutionCache` 自动同步语种前缀配置，各语种整页缓存 Key 100% 独立，推回新译文时自动触发精准刷新。
4. **卸载插件会删掉我的翻译数据吗？**
   停用插件仅清理定时任务，**完整保留所有翻译表与配置**，方便升级与切换排查。

---

## 五、Evolution Suite 官方黄金搭档（双 100 加速 + 一键建站）

`EvolutionTranslate` 属于 **Evolution Suite（Evolution301）** 独立站基础设施套件，与同门兄弟插件在代码内核层原生打通，**推荐三件套组合使用，开箱即满血**：

### 1. 同门缓存兄弟：👉 **[evolution301/EvolutionCache（点击前往）](https://github.com/evolution301/EvolutionCache)**
**专为现代 AI 建站 WordPress 打造的轻量级整页缓存与 PageSpeed 双 100 加速引擎** —— 与 `EvolutionTranslate` 共享同一套 `Evolution Suite VI 2.0` 后台视觉，并在底层做了 **5 项原生内核级协同**：
- **语种目录零配置原生共享**：`EvolutionCache` `Dropin` 原生优先读取 `evolution_translate_settings`，在后台增删语种保存瞬间自动刷新 `config.json`（零 TranslatePress 依赖）；
- **零 SQL 精准按页刷新**：翻译定稿或改完译文时，`CacheBridge` 直调 `EvolutionCache` 的 `PurgeIndex::purgeUrls()`（SHA-256 反向索引），只精准清该页的桌面+手机+对应语种缓存，绝不误伤整站；
- **多语种全自动断点预热**：`EvolutionCache` 预热器自动发现并预热全部外语目录页（`/es/`、`/ar/`、`/ru/` 等），配合 Brotli L9 / Gzip L9 零拷贝直出，外语页同样稳定双 98–100 分；
- **首屏切换器零误伤保护**：前后台切换器的内联 JS 与 CSS 均原生挂载 `data-ec-keep="1"` 与 `.evot-switcher` 豁免白名单，JS 延迟与 Critical CSS 绝不打断手机端 Header 挂载与下拉交互；
- **全系 AI Agent 联合运维**：两兄弟均内置受独立密钥保护的 REST 接口，任意顺手的 AI 编程助手（Cursor / CC / Codex / Windsurf / ZCode / Antigravity）即可同时接管全站「语义精翻 + 缓存调优」。

### 2. 一键 VPS 建站与迁站搭档：👉 **[evolution301/wp-vps-migration-kit（点击前往）](https://github.com/evolution301/wp-vps-migration-kit)**
- 一句指令自动编排 **VPS + 1Panel + Docker（WordPress + MariaDB + Redis + PHP OPcache/JIT）+ Cloudflare**，内置容器端口直连 WP-Cron 与 S2S 无损迁站，为 `EvolutionCache + EvolutionTranslate` 提供 24 小时稳跑底层环境。

---

## 验证与开发

本插件自带零外部依赖的回归测试套件（`v1.3.0` 共 **337 项断言**）：

```bash
php -l evolution-translate.php
node --check includes/Assets/admin.js
php tests/run-tests.php
```

## 开源协议

本项目基于 [GPL-2.0-or-later](./LICENSE) 开源，属于 **Evolution Suite（Evolution301）** 独立站基础设施套件，与 `EvolutionCache` 共享统一的 `Evolution Suite VI 2.0` 设计规范。
