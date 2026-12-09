# Security

## Reporting

Report vulnerabilities privately to the repository owner via GitHub Security Advisories. Don't report them in public issues.

## Measures in place

- **Capabilities.** Every admin page, form handler and REST route checks a plugin capability on the server. Post-level actions also require `edit_post`. Hiding UI is never the only protection.
- **Nonces.** All `admin-post` handlers call `check_admin_referer()`. REST uses cookie authentication with `X-WP-Nonce`.
- **Sanitisation and escaping.** Settings are sanitised against a typed schema. Meta is sanitised per field. All output is escaped with `esc_*`. JSON-LD uses `JSON_HEX_TAG`, so it can't break out of the `<script>` element.
- **SQL.** Every query with variables uses `$wpdb->prepare()`.
- **Redirects.** Targets must be site paths or `http(s)` URLs. Protocol-relative and `javascript:` targets are rejected. Regex captures can't change the target host (blocks open redirects). A `/` prefix rule (which would redirect the whole site) is refused. Exact loops are rejected, and chains and loops are reported.
- **CSV.** Exports neutralise spreadsheet formula injection. Imports are capped at 2 MB and 5,000 rows, and every row is validated.
- **SSRF.** The URL inspector only fetches URLs on the site's own host and doesn't follow redirects.
- **Abuse limits.** 404 logging has a global write budget of 120 per minute and a URL length cap.
- **Logging.** Context keys that look like credentials (`token`, `secret`, `password`, `api_key`, …) are redacted before storage.
- **Uninstall.** Data is kept unless the administrator opts in.

## Future integrations (Phase 5–6)

OAuth tokens and API keys will be stored server-side only, never sent to the browser or written to logs. Content is sent to AI providers only after explicit opt-in.
