# ScholarAIMS Modernization Status

Updated: 2026-08-21

This file is now a current modernization status snapshot.

Active actionable backlog: `issue.md`

## Verdict

Keep `moderization.md` as the modernization history/status file.

Do not use the old phase roadmap as the active implementation queue. The older phase notes had stale counts and mixed completed work with remaining work. Current open items should be tracked in `issue.md`.

## Current Verified Baseline

- `tools/verify_modernization.php`: PASS
  - PHP syntax: 54 files, 0 errors
  - JavaScript syntax: 13 files, 0 errors
  - UI/CSS audit: 6 passed, 0 warnings, 0 failed
  - Backup archive/restore drill: skipped because no `.slbackup` archive exists yet
- `tools/production_readiness_audit.php`: PASS
  - 11 passed, 0 warnings, 0 failed
- `tools/security_route_check.php`: PASS
  - anonymous access and missing-CSRF protected-route checks passed

## Completed Or Mostly Completed

- App shell and module CSS loading were stabilized to reduce unstyled flashes during SPA navigation.
- Main student management headers and containers were normalized around shared UI tokens.
- Many fake action links were converted to real buttons.
- Inline script nonce hardening was applied across key module views.
- Inline event handlers were moved toward delegated JavaScript handlers.
- Login screen UI was compacted and cleaned up.
- Institution profile CAPTCHA settings were added with a built-in Math challenge and optional Cloudflare Turnstile.
- License status page was redesigned and now uses app-style toast feedback instead of browser alerts.
- Backup page UI was improved, including archive table fixes, button styling, copy helper, and Google Drive redirect guidance.
- Upload execution protection was added for public upload storage.
- Installer and license verification hardening work was applied.

## Still Active

These are not deleted from the roadmap. They are now tracked in detail in `issue.md`.

1. Remove remaining runtime CDN dependencies and then tighten CSP allowlists.
2. Replace remaining native `alert()` / `confirm()` usage with the existing toast and smart-confirm UI.
3. Remove remaining non-router `href="#"` action links.
4. Review SPA reload fallbacks so module actions do not blank or hard-reload pages unnecessarily.
5. Centralize upload validation/storage policy for registration uploads and other public upload flows.
6. Perform a real backup archive and restore drill after a `.slbackup` archive exists.
7. Modernize `license_server/` separately as its own controller website, not as part of the customer app package.
8. Review installer standalone assets so fresh installs work cleanly without external CDN dependency surprises.

## Superseded

- Old `issues.md` was stale and should not be used.
- Current issue tracking is in `issue.md`.
- Old modernization phase counts are no longer reliable after recent cleanup and verification changes.
- `license_server/` must be treated as a separate licensing controller website, not as disposable customer-app code.

## Recommended Next Batch

Start with `issue.md` P1 items:

1. CDN asset removal and CSP tightening.
2. Native dialog replacement across active app flows.

Those two give the biggest security and UI/UX gain without another broad redesign pass.
