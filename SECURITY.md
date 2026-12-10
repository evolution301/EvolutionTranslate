# Security Policy

## Supported Versions

| Version | Supported |
|---|---|
| `1.4.x` | Yes |
| `1.3.x` | Yes |
| `1.2.x` | Yes |
| `1.1.x` | Yes |
| `1.0.x` | Security fixes via upgrade to `1.3.x` |

## Security Architecture

- **5-Layer REST Auth & Brute-Force Defense (`Rest`)**: Remote AI agent endpoints (`/wp-json/evolutiontranslate/v1/*`) require WordPress `manage_options` capability OR a 48-character `X-EvolutionTranslate-Key` verified with `hash_equals()`, protected by an explicit Remote Takeover kill-switch (`remote_api_enabled`), optional IPv4/IPv6/CIDR allowlist (`remote_api_ip_allowlist`), sliding-window IP brute-force rate limiting (15 failures / 10 min → `HTTP 429` 15-min lockout), and `Cache-Control: no-store` / `X-Content-Type-Options: nosniff` headers.
- **Zero-XSS Frontend & `<b1>` / `<a1>` Reconstruction (`DomExtractor`, `FrontendSwitcher`, `FormBridge`, `BundleStore`)**: Inline HTML tag reordering never evaluates raw HTML from LLM outputs (`esc_html()` + stack-verified tag pairs); the optional browser language hint bar constructs nodes purely via `document.createElement` + `textContent` with `JSON_HEX_*` encoding (zero `innerHTML`); the 0-SQL `window.EVOT_DICT` / `window.EVOT_T()` JS dictionary bridge strictly encodes JSON with `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` (preventing `</script>` breakout); media overrides allow strictly `http(s)://` or relative `/path` URLs.
- **SSRF & Secret Exfiltration Isolation (`Options`, `LlmClient`, `DomExtractor`)**: Outbound LLM requests use `wp_safe_remote_post()` + strict RFC 3696 host validation (blocking private/loopback/octal/short IPv4), automatically refuse reusing saved `llm_api_key` across changed hosts/providers, send Gemini keys via `x-goog-api-key` header (never URL query), and restrict HTML extraction strictly to same-origin site URLs.
- **Filesystem & Snapshot Hardening (`BundleStore`, `MigratorTrp`, `Notifier`)**: Compiled `O(1)` PHP snapshots embed `defined( 'ABSPATH' ) || exit;` and deploy `.htaccess` + `web.config` direct-access denies; legacy TRP table discovery enforces `/^[A-Za-z0-9_]+$/` identifier validation; email subjects strip CRLF control bytes.

## Reporting a Vulnerability

Please report security issues privately via GitHub Security Advisories on `https://github.com/evolution301/EvolutionTranslate/security/advisories`.
