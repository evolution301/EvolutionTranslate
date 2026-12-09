# Security Policy

## Supported Versions

| Version | Supported |
|---|---|
| `1.2.x` | Yes |
| `1.1.x` | Yes |
| `1.0.x` | Yes |

## Security Architecture

- **Constant-Time API Key Verification**: Remote AI agent endpoints (`/wp-json/evolutiontranslate/v1/*`) require either WordPress `manage_options` capability + REST nonce OR a 48-character high-entropy `X-EvolutionTranslate-Key` verified with `hash_equals()`.
- **Zero-XSS `<b1>` / `<a1>` Reconstruction**: Inline HTML tag reordering never evaluates raw HTML from LLM outputs; plain text slices are escaped via `esc_html()`, and only numbered tag tokens matching the original block's tag dictionary are restored.
- **Zero `eval()` & Strict GitHub Allowlist**: Compiled `O(1)` PHP array snapshots use `var_export()` atomic renames; the native GitHub updater enforces strict `https://` + official GitHub host/repository prefix checks.

## Reporting a Vulnerability

Please report security issues privately via GitHub Security Advisories on `https://github.com/evolution301/EvolutionTranslate/security/advisories`.
