# System audit report

**System:** PlastiLink (custom PHP 8.2 MVC, MariaDB, Bootstrap 5)  ·  **Audit date:** 18 November 2026  ·  **Baseline commit:** `76585f2` (git tag `pre-audit-2026-11-18`)  ·  **Environment:** Windows 11, XAMPP, Apache 2.4.58, PHP 8.2.12, MariaDB 10.4.32

This report says what was checked, what was found, what was changed, and what is still open. Every figure comes from a command that was actually run on 18 November 2026; nothing is estimated. Where something could **not** be tested it says so. The objective was a deployment-ready system; the honest result is **ready for a staging deployment and user testing, not yet ready to go live** (section 9).

## 1. Protection taken before any change

- Full database backup (`php backup.php run`): 34 tables, 692 rows, **verified by a real restore into a scratch database**. It is unencrypted because no backup key is set locally (see section 8).
- Git tag `pre-audit-2026-11-18` on the committed code, so every change in this audit can be reverted.
- **Records were not touched.** Row counts before and after the audit are identical (14 users, 7 pickers, 8 collections, 8 ledger rows, 23 migrations). The test suites create their own temporary data and remove it.

## 2. What was audited and how

| Area | Method | Result |
|---|---|---|
| PHP syntax | `php -l` on all 286 PHP files | **0 errors** |
| Dangerous code | Scan for `eval`, `exec`-family, `unserialize`, `$_REQUEST`, `md5`/`sha1` use, debug leftovers, TODOs | None dangerous. `md5`/`sha1` only derive idempotency tokens (not passwords); `extract()` is the deliberate view loader (`EXTR_SKIP`) |
| File uploads | Search for `$_FILES`, `type="file"`, `move_uploaded_file` | **The application has no upload feature**, so there is no upload attack surface |
| Automated tests | `tests/run_all.php`: 11 phase suites + 4 audits | **1,433 checks, 0 failed** |
| Links, buttons, forms, assets | New `tests/audit_links.php`: signs in as each of the 6 roles and follows every link (breadth-first), posts every form without a token, loads every stylesheet/script/image | 428 pages followed: every link works, every form targets an existing protected route, every asset loads. 1 real bug found and fixed (section 3) |
| Database integrity | New read-only `tests/audit_database.php` | **DATABASE OK**, no advisories |
| Configuration | New `tests/audit_env.php`, `deploy/preflight.php` | 13/13; local pre-flight READY (1 warning) |
| Security | Existing route-by-role matrix (384 requests), CSRF on every POST, headers/CSP, sessions, lockout, SQL-injection and XSS probes, IDOR, file exposure, open redirect, mass assignment; plus manual review of hashing and sessions; Apache spot check of 25 sensitive URLs; history scan | See section 5 |
| Git hygiene | `git ls-files` and a scan of the **entire history** for keys, tokens and credential patterns | Clean: no secrets, no `.env`, local config, SQL, backups or key files ever committed |
| Browser | Console check of 9 interactive pages (chart, map, forms, dashboard) with chart and map toggles clicked; sideways-overflow check at 375 px (27 pages on 11 Nov; the pages changed in this audit, namely the dashboard, home page, collections, pickers and payouts, re-measured on 18 Nov) | No JavaScript errors on those pages; no horizontal overflow |
| Deployment package | `php deploy/build.php`, then listed the zip | 317 files, 2.9 MB; contains no tests, docs, Android sources, `.env`, local config, logs, sessions, root `.md` files or demo seeder |

## 3. Errors found and corrected

| # | Finding | Severity | Fix |
|---|---|---|---|
| 1 | A **Hub Operator** was shown a link to a hub page (`/hubs/{id}`) they are not permitted to open; it led to a 403 page. Found by the new link audit. | Medium (broken link) | The dashboard now shows the hub name as plain text unless the person may view hubs. |
| 2 | The base-URL logic returned `\` when the app was served from a **Windows web root** (`dirname('/index.php')` returns a backslash on Windows), producing redirects like `\/login`. Linux hosting was unaffected. | Medium (portability) | `Request::basePath()` now normalises it. Found by running the suite against PHP's built-in server. |
| 3 | **Session files were stored in PHP's shared system temp folder**, which on shared hosting is readable by other accounts and cleaned up by other sites' settings. | Medium (hardening) | Sessions now live in a private `storage/sessions` folder (mode 0700, blocked from the web, excluded from git and the package) with the application's own garbage collection. |
| 4 | The idle-session-timeout test **silently passed ("SKIPPED") if it could not find the session file**, which would have hidden a regression. | Low (test quality) | The test now follows the new location and asserts the file exists. |
| 5 | `deploy/preflight.php` did not recognise `.env` configuration and did not check the new sessions folder. | Low | Updated; it also checks `.env` file permissions and that the database user and name are set. |
| 6 | `README.md` was out of date: it said "Phases 1 to 7 complete" and claimed `gd`/`zip`/`intl` would be needed (they are not). | Low (docs) | Rewritten; see section 7. |
| 7 | The root `.htaccess` blocked only two named Markdown files; new root documents and the `android/` folder were not explicitly blocked (they would have been routed to a 404, but defence in depth was missing). | Low | Both `.htaccess` files now block every root `*.md`, `android/` and every `.env*`; the package builder excludes them. |
| 8 | The tests could only target `http://localhost/PlastiLink`. | Low (tooling) | `PLASTILINK_TEST_URL` and `tests/router.php` let any server be tested. |

No incorrect calculation was found. The audit checks recomputed net weight (gross minus tare) and value (net × price) for every collection and verified both ledgers; all agreed.

## 4. Improvements implemented

**Dashboard (internal).** A live 30-day "plastic collected" chart and a top-hubs chart (Chart.js is downloaded only when a chart scrolls into view); a recent-activity feed taken from the audit trail in plain words with no personal details and links only where the viewer may follow them (shown to people with audit access); a notification bell in the top bar whose count comes from the same `NotificationService` as the dashboard's "needs your attention" cards, filtered by permission and hub scope. Every figure is queried from the database when the page opens; a scan of all views found **no hard-coded statistics** (the public home page's "12-month goal" is read from the programme settings and labelled as a target, never as a result).

**Public landing page.** Scroll-reveal and hero entrance motion (disabled for visitors who prefer reduced motion, with a failsafe so content can never stay hidden, and always visible in print), a sticky header that gains a shadow on scroll, link-preview tags, `robots.txt` keeping signed-in pages out of search results. (The responsive layout, hero, step cards, about section, feature band, FAQ, call-to-action, footer, photos with licence credits and the supplied logo were built earlier.)

**Configuration and security.** Settings can come from a `.env` file or real environment variables (priority: defaults < `config/*.local.php` < `.env` < environment); only 41 named variables are read; `.env.example` documents all of them and a test checks the two stay in step; private session storage (finding 3).

**Documentation.** `SYSTEM_REQUIREMENTS.md`, `DATABASE_SETUP.md`, `DEPLOYMENT_GUIDE.md`, this report, `.env.example`, updated `README.md` and `CHANGELOG.md`.

## 5. Security review (OWASP-oriented)

| Risk | Status and evidence |
|---|---|
| Injection (SQL) | PDO prepared statements with emulation off; a test fails if request data is placed in SQL text; probes in every query-string field of every page and in sign-in/reset forms changed nothing. |
| Cross-site scripting | All output escaped with `e()`; strict CSP (`script-src 'self'`, no inline scripts or handlers); hostile payloads stored in 7 record types and reflected in query strings were escaped on every page. |
| CSRF | Token on every state-changing request; 400 for missing, wrong or another session's token on every POST route. |
| Broken access control | Backend-enforced roles and permissions on every route; hub scoping in queries; 384 role-by-route requests (allowed roles never 403, all others always 403); IDOR probes on pickers, hubs and recyclers; the link audit found and fixed one UI link that exposed a forbidden page. |
| Authentication | bcrypt cost 12 with rehash-on-login; identical messages for unknown user/wrong password/reset; lockout per account (5) and per IP (20); temporary passwords shown once and force a change. |
| Session management | `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS, strict mode, new id at sign-in, server-side idle timeout (2 h, tested), private session folder. |
| Sensitive data exposure | No secrets in git history; `.env`, config, storage, backups, tests, docs, `android/`, migrations and dotfiles all answer 403 on Apache (25 URLs checked); no IDs or phone numbers in reports; backups encrypted when a key is set. |
| Unsafe uploads | Not applicable: no upload feature exists. |
| Security misconfiguration | Production defaults ship safe (`env=production`, `debug=false`); the pre-flight fails loudly otherwise; CSP, HSTS, `nosniff`, framing, referrer and permissions headers. |
| Money integrity | Append-only ledgers, two-person approvals, idempotency keys, row locking; provider callbacks never move money. |

**Accepted risks (unchanged, documented in `docs/SECURITY.md`):** registration reveals when a phone/email is already used; USSD has no PIN (read-only plus a capped, approved payout to the registered phone); `style-src 'unsafe-inline'` (inline `style=` attributes only); OpenStreetMap tiles expose the viewer's IP to the tile server when a map is opened; the app trusts the host's PHP and file isolation.

**Limits of this review.** It is an automated and manual code review, not an independent penetration test.

## 6. Modules tested

Authentication and sessions · roles, permissions and hub scoping · users, pickers, recyclers, hubs, neighbourhoods and approvals · prices · collections (record, weigh, approve, reject, reverse, receipts) · inventory (ledger, transfers, dispatches, adjustments) · recycler marketplace (offers, negotiation, reservation, delivery) · finance (earnings, payouts, payments, invoices, reconciliation) · reports and exports (CSV, Excel, PDF) · integrations (SMS, USSD, MTN MoMo, Airtel Money, against local simulators) · maps and programme monitoring · backups and restore · picker editing and row actions · dashboards and notifications · public site. Results by suite (all run on 18 Nov 2026):

| Suite | Checks | Result |
|---|---|---|
| audit_database | 1 (27 individual database checks inside) | pass |
| audit_env | 13 | pass |
| audit_links | 33 | pass |
| phase1_smoke | 31 | pass |
| phase2_auth | 104 | pass |
| phase3_admin | 209 | pass |
| phase4_collections | 144 | pass |
| phase5_inventory | 147 | pass |
| phase6_marketplace | 151 | pass |
| phase7_finance | 229 | pass |
| phase8_reports | 77 | pass |
| phase9_integrations | 102 | pass |
| phase10_monitoring | 83 | pass |
| phase11_journey | 47 | pass |
| phase11_security | 62 | pass |
| **Total** | **1,433** | **0 failed** |

CRUD, search, filtering and pagination are exercised inside the module suites. The lists have a fixed order; there is no user-selectable column sorting feature, and none was added.

## 7. Database changes and performance

- **No schema change and no data change in this audit.** (Migration `0023`, which added two optional picker fields, predates it.) No existing record was altered or deleted.
- Integrity result: 34 InnoDB tables, all `utf8mb4`, all with primary keys; 84 foreign keys, every foreign-key column indexed; no floating-point columns; every `*_ugx` column an integer type; stock balances equal the movement ledger; the money ledger verifies; every approved collection has a receipt and a ledger entry; nobody approved their own collection; no duplicate phones or emails; passwords only as bcrypt/argon hashes.
- Query plans for the three new dashboard queries use the existing indexes (checked with `EXPLAIN`; the 30-day trend query shows a full scan only because the table has 8 rows today).
- **Performance:** the link audit asserts no page takes over 1.5 s (428 pages, all passed). The Phase 11 load test (20,000 collections, 20 concurrent sessions, every page's 95th percentile under 0.4 s) was **not re-run** in this pass (see section 8). The dashboard now runs four additional indexed queries.
- Assets are served with compression and long cache headers by the production `.htaccess`; the two chart/map libraries load only on demand.

## 8. Outstanding issues and things not done

| Item | Why it is open |
|---|---|
| **Long-running HTTP test clients are killed on this PC when they talk to Apache.** Any PHP process making HTTP requests to the local Apache was terminated after about 35 to 50 seconds (a process not making requests survived; the same client against PHP's built-in server ran for 100 s and 296 requests). The root cause is unconfirmed; SmadAV is running on this machine and is a suspect, but I did not verify that and did not touch any antivirus setting. | The full suite was therefore run against PHP's built-in server (`tests/router.php`), which runs the same application code. Apache-specific behaviour (`.htaccess` rules) was checked separately with 25 short requests. **Please re-run `php tests/run_all.php` from your own terminal against Apache** and tell me if it passes. If an antivirus is stopping it, add an exclusion for `C:\xampp\php` and the project folder yourself. |
| **JavaScript is not linted or unit-tested.** No Node.js or linter is installed. | JS was checked by loading nine interactive pages in a browser (no errors) and by the HTTP suites; scroll animations could not be seen working in the preview pane (it paints no frames), only their failsafe was verified. |
| **No dependency vulnerability scan.** No Composer or npm; libraries are bundled (Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Chart.js 4.4.3, Leaflet 1.9.4). | I confirmed the versions but did not check them against a vulnerability database. Check them at osv.dev or against the vendors' release notes before go-live. |
| **Load test not re-run.** | It needs concurrent clients against Apache (see the first row). Re-run `php tests/perf_load.php` on staging. |
| **MTN MoMo, Airtel Money and Africa's Talking are tested only against simulators.** SMS is not delivered; payouts are recorded manually. | Needs each provider's sandbox credentials, then small real amounts. |
| **Not tested on a live server, over HTTPS, on Hostinger or on nginx.** | Needs your hosting account and your approval. The guide and the nginx example are untested there. |
| **PHP 8.3/8.4, Firefox, Safari, tablet width and real phones are untested.** The Android test app and the installable web app were never run on a device (the preview pane cannot run service workers). | Only Chromium at desktop and 375 px widths was used. |
| **Accessibility** got a basic pass only (labels, headings, focus styles, contrast by design), not an automated audit. | Run an accessibility checker on staging. |
| **No backup key set locally**; off-server backup copies are an operator task. | Set `BACKUP_KEY`, schedule `backup.php run`, copy sets off the server, and test a restore (`DATABASE_SETUP.md` §7). |
| **Real data** (prices, hubs, coordinates, staff) is not entered; demo accounts and demo hubs exist locally. | The strict pre-flight fails on them on purpose; use a clean database on the server. |
| **No field user-acceptance testing** with pickers or hub staff. | `docs/UAT.md` has the scripts. |

## 9. Status by area and deployment-readiness assessment

| Area | Status | Basis |
|---|---|---|
| PHP code health (syntax, risky functions) | **READY** | 286 files lint clean; scans clean |
| Authentication, sessions, passwords | **READY** | Tested; section 5 |
| Access control and hub scoping | **READY** | 384-request matrix; link audit |
| Injection, XSS, CSRF defences | **READY** | Automated probes (not an independent pen test) |
| File uploads | **READY** (n/a) | No upload feature |
| Database structure and integrity | **READY** | `audit_database` OK; data unchanged |
| Money and stock ledgers | **READY** | Ledger verification passes; tested in 7 suites |
| Core workflows (register to collect to pay to report) | **READY** | `phase11_journey`, module suites |
| Dashboard (live data, charts, feed, notifications) | **READY** | Verified in browser at desktop width |
| Public landing page | **READY** | Layout and content verified; scroll motion verified only by its failsafe |
| Responsiveness | **NEEDS ATTENTION** | Desktop and 375 px only; tablet and real devices untested |
| Browser and PHP-version compatibility | **NEEDS ATTENTION** | Chromium and PHP 8.2 only |
| JavaScript quality | **NEEDS ATTENTION** | No linter or unit tests available |
| Dependency security | **NEEDS ATTENTION** | Versions known; no vulnerability database check |
| Performance at scale | **NEEDS ATTENTION** | Earlier load test passed; not re-run after this pass |
| Configuration and secrets handling | **READY** | `.env` support, tests, clean history |
| Deployment package and pre-flight | **READY** | Package verified; local pre-flight READY; strict mode correctly NOT READY on a dev PC |
| Backups and recovery | **NEEDS ATTENTION** | Backup and restore proven; key not set, off-server copy and schedule are yours |
| Test infrastructure on this PC (Apache) | **NEEDS ATTENTION** | Section 8, first row |
| SMS and mobile-money providers | **BLOCKED** | Need provider credentials and sandbox runs |
| Live hosting, HTTPS, cron, real data | **BLOCKED** | Need your hosting access and approval; nothing was deployed |
| Android test app / installable web app | **NEEDS ATTENTION** | Built, never run on a device |
| Documentation | **READY** | Section 4 |

**Overall assessment.** The application code, database and security controls are in good condition and consistently verified: 1,433 automated checks pass, the database is internally consistent, the deployment package is clean, and the one real defect the new audit found has been fixed. It is **ready for a staging deployment and user acceptance testing** following `DEPLOYMENT_GUIDE.md`. It is **not yet ready to go live with real money**: that needs the BLOCKED items above (hosting and HTTPS rehearsal, provider sandbox tests with small real amounts, real data) and the NEEDS ATTENTION items closed, in particular re-running the suites against Apache on your machine, a load test on staging, a dependency check, and an off-server backup with a restore test.

## 10. Addendum (18 November 2026, after the audit commit)

- **Report PDF redesigned** (branded header with logo, report-details box, summary and data tables, totals that are no longer cut off, footer naming who generated the report with their role and the time). See `CHANGELOG.md`. The PDF was rendered to images and checked by eye for three reports (collections, financial, picker performance), including a second page; new automated checks cover the footer, header, tables and absence of truncated cells.
- **A test failure existed in the commit already pushed (`2946f51`).** The security suite's "no secret files tracked in git" check was too strict and flagged the secret-free `.env.example` template once it was committed (the suite had passed only before the template was committed). The check is corrected; it was a test defect, not a leak: the history scan and `tests/audit_env.php` confirm `.env.example` contains no secret values.
- **Current total: 1,438 checks, 0 failed** (82 in the reports suite, up from 77).