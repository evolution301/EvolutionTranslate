# EvolutionTranslate（中文说明）

**专为品牌独立站与 Google 多语高收录打造的 AI 原生整页语义多语言插件** —— 与同门插件 **`EvolutionCache`** 共享 `Evolution Suite VI 2.0`（徕卡银盐 × 纯曜石无色系）设计标准。

---

## 核心解决的三大痛点

1. **终结「碎词机翻垃圾 → Google 抓了不收录」**：
   - **块级 `<b1>` / `<a1>` 语序重排协议**：整句提取含加粗与内链的复合长句，允许俄语、阿语、西语按母语自然语序自由调换短语顺序，安全白名单零 XSS 还原；
   - **Track A 母语买手搜索词重构（Transcreation）**：独立重写外语 `Title`（`<=65` 字符）、`Meta Description`（`<=158` 字符）与 `FAQPage` JSON-LD；
   - **95% 完稿收录门禁**：某语种翻译覆盖率未满 `95%` 前自动输出 `noindex, follow` 并从 `hreflang` 与 Sitemap 中隐藏，达标瞬间自动放行收录。
2. **终结「700MB 字典大表慢查询拖垮服务器」**：
   - 摒弃全文索引大表，采用编译态 `O(1)` PHP 数组快照直读，**前台请求 `0` 次 SQL 查询**，并与 `EvolutionCache` 自动握手刷新缓存。
3. **兼顾「静态页一劳永逸 + 每日新文章全自动」**：
   - **静态页 SHA-1 永久锁定**：首页、产品页、工厂页由反重力 AI 一次性翻透锁死，原文不改永不重翻；
   - **日更博客异步队列**：新文章点击发布自动入队，支持 DeepSeek V3 / Gemini 2.5 Flash / OpenAI / Claude 自动语义翻译，或随时复制后台指令由反重力 AI 零 API 费接管；
   - **全链路询盘语种打标**：前端自带 5 套高定切换器（默认 `0px` 白底矢量国旗+大写简称下拉，原生兼容 `[language-switcher]` 零代码平替 TRP），并在 CF7 销售询盘邮件末尾自动追加访客语种与来源外语 URL。

## 安装与自动升级

1. 在 GitHub Releases 下载最新 `evolution-translate.zip`；
2. WordPress 后台 → **插件 → 安装插件 → 上传插件** 并启用；
3. 后续发布新版本时，WordPress 后台将自动收到 GitHub 官方 Release 升级推送，无需任何授权激活码。
