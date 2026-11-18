# Changelog

Phases follow the project plan. Every phase was tested before it was committed.

- **Audit and production-readiness pass (2026-11-18):** full audit with a database backup and git tag (`pre-audit-2026-11-18`) taken first; details in [`SYSTEM_AUDIT_REPORT.md`](SYSTEM_AUDIT_REPORT.md).
  - *Fixed:* a Hub Operator was shown a link to a hub page they may not open (found by the new link audit); the base-URL logic returned a backslash when the app was served from a Windows web root (`\/login`).
  - *Security and configuration:* session files now live in a private `storage/sessions` folder with the application's own clean-up; settings can come from a `.env` file or real environment variables (priority: defaults < `config/*.local.php` < `.env` < environment); `.env.example` documents every setting; root-level Markdown, `android/` and all dotfiles are blocked by `.htaccess` and left out of the package; `robots.txt` keeps signed-in pages out of search engines.
  - *Dashboard:* 30-day collections chart and top-hubs chart (Chart.js loads only when scrolled into view), recent-activity feed from the audit trail (plain words, no personal details), and a notification bell fed by the same live "needs your attention" service as the dashboard cards.
  - *Public site:* scroll-reveal and hero entrance motion (off for reduced-motion users, with a failsafe), sticky header, link-preview tags.
  - *Tests:* new `tests/audit_links.php` (every link, form and asset as each of the six roles), `tests/audit_database.php` (read-only integrity audit) and `tests/audit_env.php`; `tests/run_all.php` runs them and can target any server through `PLASTILINK_TEST_URL`; `tests/router.php` for PHP's built-in server.
  - *Documentation:* `SYSTEM_REQUIREMENTS.md`, `DATABASE_SETUP.md`, `DEPLOYMENT_GUIDE.md`, `SYSTEM_AUDIT_REPORT.md`, `.env.example`; README brought up to date.
- **Row actions:** list pages (users, collections, purchase orders, payout requests, payments, invoices) have an Actions column: one-click Approve/Confirm/Suspend/Reactivate where no reason is needed and the four-eyes rule allows it, and Review/Pay/Reverse/Void links to the detail page where a reason or amount is needed.
- **Waste picker editing:** managers (Super Administrator, Hub Manager) can edit a picker's name, phone, neighbourhood, hub, address details, national ID and notes (`/pickers/{id}/edit`, migration 0023, audited with field names only, hub-scoped), and approve, suspend or reactivate from the picker list as well as the picker page.
- **Phase 11, testing and deployment:** enforced Content-Security-Policy (no inline scripts; confirmations and printing now use data attributes), HSTS and more headers; route-by-role security suite; end-to-end journey test; load test; `create-admin`, pre-flight check, deployment package builder (single or split layout), production `.htaccess`; encrypted, verified, pruned backups with restore; runbooks, UAT scripts, user guides, data-protection notes.
- **Phase 10, geographic and programme monitoring:** map and hotspots (Leaflet, bundled), validated coordinates, programme progress and audited target editing, Geographic and Programme reports; front-end libraries are now tracked by git.
- **Phase 9, integrations:** SMS queue with Africa's Talking gateway, MTN MoMo and Airtel Money payout providers, token-protected callbacks, USSD for pickers.
- **Phase 8, reports and analytics:** eight reports with CSV, Excel and PDF exports, audited and role-scoped.
- **Phase 7, financial management:** money ledger, earnings, payouts, payments, invoices, recycler payments, reconciliation.
- **Phase 6, recycler marketplace:** orders, negotiation, reservation, dispatch and delivery.
- **Phase 5, inventory:** stock ledger, transfers, dispatches, adjustments.
- **Phase 4, collection hub operations:** prices, collections, weighing, approval, receipts.
- **Phase 3, administration:** users, hubs, neighbourhoods, registrations and approvals.
- **Phase 2, authentication and RBAC.**
- **Phase 1, foundation.**
