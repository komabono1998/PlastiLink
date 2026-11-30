# PlastiLink

*Turning Plastic Waste into Income.* A marketplace connecting waste pickers, collection hubs and recycling companies in Gulu City, Uganda.

**Stack:** PHP 8.2+ (custom MVC, no framework) · PDO · MySQL/MariaDB · Bootstrap 5 · Bootstrap Icons · Chart.js · Leaflet. No Composer or Node needed (front-end libraries are bundled in `public/assets/vendor/`).

**Status:** all 11 planned phases are built and tested, followed by a full audit and production-readiness pass (see [`SYSTEM_AUDIT_REPORT.md`](SYSTEM_AUDIT_REPORT.md) for what was checked, fixed and what is still outstanding). It has **not** been deployed to a live server and has not yet run with real users.

## Documentation

| Document | What it is for |
|---|---|
| [`SYSTEM_REQUIREMENTS.md`](SYSTEM_REQUIREMENTS.md) | PHP version and extensions, database, web server, browsers |
| [`DEPLOYMENT_GUIDE.md`](DEPLOYMENT_GUIDE.md) | Step-by-step deployment to a production server (Hostinger and others) |
| [`DATABASE_SETUP.md`](DATABASE_SETUP.md) | Creating the database, migrations, integrity checks, backups and restore |
| [`SYSTEM_AUDIT_REPORT.md`](SYSTEM_AUDIT_REPORT.md) | The audit: findings, fixes, test results, status of each area, outstanding work |
| [`.env.example`](.env.example) | Every setting that can be supplied through `.env` or server environment variables |
| [`CHANGELOG.md`](CHANGELOG.md) | What changed, newest first |
| [`docs/`](docs/) | Operations, security, architecture, data protection, user guides, UAT scripts, mobile and Android notes |

## Local setup (Windows + XAMPP)

1. Start **Apache** and **MySQL** in the XAMPP control panel. Enable `mod_rewrite` (on by default).
2. Place the project in `C:\xampp\htdocs\PlastiLink`.
3. Configure the application with **one** of these (all real files are git-ignored; priority: defaults < `config/*.local.php` < `.env` < real environment variables):
   ```
   copy .env.example .env                                           (recommended: every setting is explained in the file)
   -- or --
   copy config\app.local.php.example config\app.local.php
   copy config\database.local.php.example config\database.local.php
   ```
4. Create the database and a dedicated user (replace the password, and use the same one in `database.local.php`):
   ```sql
   CREATE DATABASE plastilink_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'plastilink'@'localhost' IDENTIFIED BY 'your-password';
   CREATE USER 'plastilink'@'127.0.0.1' IDENTIFIED BY 'your-password';
   GRANT ALL PRIVILEGES ON plastilink_db.* TO 'plastilink'@'localhost';
   GRANT ALL PRIVILEGES ON plastilink_db.* TO 'plastilink'@'127.0.0.1';
   ```
5. Run migrations:
   ```
   C:\xampp\php\php.exe migrate.php migrate
   ```
6. Open <http://localhost/PlastiLink/>. Health check: <http://localhost/PlastiLink/health>.

### Demo accounts (local/staging only)

```
C:\xampp\php\php.exe seed.php demo-users           # create one DEMO account per role
C:\xampp\php\php.exe seed.php demo-users --reset   # new random passwords
```

Passwords are random and printed once in your terminal; they are never stored in the repo. The command refuses to run when `app.env` is `production`. Sign in at `/login` with the email (or phone number, for the picker) it prints. Delete demo accounts before real use.

### Authentication and access control

- Sign in with a **phone number or email** (`0771234567`, `+256771234567` and email all work) plus password. Passwords use bcrypt (`password_hash`). Minimum length is 8 (6 for waste pickers) plus a common-password blocklist.
- 5 failed sign-ins for one account, or 20 from one IP, within 15 minutes lock sign-in until the window passes. Every attempt is stored in `login_attempts`; sign-ins, failures, lockouts, resets and denied access go to `audit_logs`.
- Account states: `pending`, `active`, `suspended`. Suspension takes effect on the user's next request. Sessions end after 2 hours of inactivity.
- Roles: `super_admin`, `project_manager`, `hub_manager`, `hub_operator`, `waste_picker`, `recycler`. Permissions live in the `permissions` and `role_permissions` tables.
- Routes are protected in `routes/web.php` with `AuthMiddleware`, `RoleMiddleware` and `PermissionMiddleware`. The server decides; hidden menu links are cosmetic only.
- Password reset: `/forgot-password` issues a single-use, 60-minute token (only its SHA-256 hash is stored). Until a real email/SMS provider exists, the message is written to `storage/logs/outbox.log` (the log driver refuses to run in production). Set `app.url` in production so emailed links use your real domain.

### Administration, registration and approvals (Phase 3)

- **Screens** (shown in the sidebar only if your role may open them): `/users`, `/pickers`, `/hubs`, `/recyclers`, `/neighbourhoods`, `/approvals`, `/account/password`.
- **Who can do what:** Super Administrators manage everything. Project Managers view users, pickers and hubs and register/approve recyclers. Hub Managers approve pickers at their hubs. Hub Managers and Operators register pickers in person, for their own hubs only.
- **Hub scoping:** hub staff see only pickers whose preferred hub is one of their assigned hubs (`App\Services\HubScope`). Anything outside it returns 404. National ID is visible only to Super Administrators and Hub Managers, and never in lists. Phone numbers are masked for everyone except Super Administrators.
- **Registration:** staff-registered pickers and recyclers are approved immediately and get a random one-time temporary password (shown once; the person must change it at first sign-in). Self-registration (`/register`, `/register/recycler`) always starts as *pending* and is limited to 5 per hour per IP. Picker consent text and version are stored with the record.
- **Picker IDs** look like `PLP-000123`; hub codes like `HUB-001`.
- **Demo hubs, pickers and recyclers** (labelled DEMO, local/staging only): `C:\xampp\php\php.exe seed.php demo-data` (run `demo-users` first). Safe to re-run.

### Collections, prices and receipts (Phase 4)

- **Screens:** `/collections` (list; pickers see only their own as "My collections"), `/collections/new` (record and weigh), `/collections/{id}`, `/receipts/{id}` (printable), `/prices`.
- **Prices:** one national price per material with an optional per-hub override, set by Super Administrators and Project Managers. Prices are append-only history: a change adds a row and never edits or deletes one. **No real prices are seeded**; set them on `/prices` before recording collections. (The local `demo-data` seeder adds one clearly labelled DEMO price.)
- **Arithmetic:** weights are held as hundredths of a kg and money as whole UGX, using integer maths only (`App\Helpers\Weight`). Net = gross − tare; value = net × price per kg, rounded half-up. The price is copied onto the collection when it is weighed, so later price changes never alter it.
- **Workflow:** `pending` → `approved` | `rejected`, and `approved` → `reversed`. The person who recorded a collection can never approve it (this includes Super Administrators). Approved records are locked; reversal needs `collections.reverse` (Super Administrator, Project Manager) and a reason, and voids the receipt. Nothing is deleted. Re-weighing a pending collection keeps every earlier weighing.
- **Duplicate protection:** each form carries a one-time token with a unique database constraint, so a double click or refresh cannot record a delivery twice.
- **References:** `COL-YYYYMMDD-######` for collections, `RCT-YYYYMMDD-######` for receipts. A receipt keeps its own snapshot (no phone number or national ID) so later edits never change it.
- **Stock and payments:** approving a collection does not yet change stock (Phase 5 builds the stock ledger and back-fills it from approved collections) or pay anyone (Phase 7). Picker pages label the value "not yet paid".
- `php seed.php demo-data` now also adds a DEMO price and 8 DEMO collections (6 approved, 2 pending).

### Inventory (Phase 5)

- **Screens** (`/inventory` and its tabs): stock balances, the movement ledger, transfers, dispatches and adjustments. Hub staff only ever see their own hubs.
- **Ledger, not editable balances:** every change is an append-only row in `stock_movements` (signed quantity, balance after, source, reference, who). The `inventory` balance row is updated in the same transaction under a row lock, and `/inventory` shows a "stock check" that compares every balance with the sum of its movements. `App\Services\StockService` is the only code that writes the ledger.
- **Rules enforced in code and by database CHECKs:** stock never goes below zero; reserved stock never exceeds stock on hand; the same event can never be posted twice (unique source key).
- **Incoming stock:** approving a collection adds its net weight; reversing a collection removes it, and the reversal is **refused** (and fully rolled back) if that plastic has already left the hub or is reserved. Migration `0013` back-fills stock from collections approved before Phase 5 and is safe to re-run.
- **Transfers (two steps):** the sender's stock leaves at once ("in transit"); the receiving hub confirms the weight that arrived (never more than was sent; a shortfall needs a note and is recorded as a transit loss). A transfer can be cancelled while in transit.
- **Dispatch:** stock leaving for an *approved* recycler, with a printable delivery note. Cancel is possible until it is marked delivered. Purchase orders and pricing link in during Phase 6.
- **Adjustments:** manual stock entry, write-offs and physical counts are requests that change nothing until a *different* person (Project Manager, Super Administrator, or another Hub Manager at that hub) approves. A count is applied as the difference between counted and system stock at the time of the count.
- **Reservations:** `StockService::reserve()` / `release()` exist and are tested; screens that use them arrive with purchase orders (Phase 6).
- `php seed.php demo-data` also adds a DEMO dispatch, a DEMO transfer waiting to be received and a DEMO count waiting for approval.
- Asset URLs now carry a version stamp (`?v=`), so browsers pick up CSS/JS changes after a deploy.

### Recycler marketplace (Phase 6)

- **Screens:** `/marketplace` (recyclers: plastic available now = on hand minus reserved), `/orders` (list; recyclers see their own, hub staff their hubs, administrators all), `/orders/new`, `/orders/{id}`.
- **Flow:** the recycler makes an offer (hub, material, kg, price per kg, optional date) → the hub **accepts, counters or rejects**; each side can counter the other's latest offer (max **6 rounds**, each offer valid **72 hours**, then it expires) → **accepting locks the terms and reserves the agreed kg** in the hub's stock (using the Phase 5 reservation logic) → the hub schedules a delivery date and **dispatches** (part or all) against the order → the recycler **confirms the weight received** for each load → the order completes when everything agreed is dispatched and confirmed. If the rest will not be delivered, the hub **closes the order short** (releasing the remaining reservation). A confirmed order with nothing dispatched can be cancelled by either side.
- **No overselling:** the reservation happens inside the accept transaction under a row lock, so two recyclers cannot be promised the same plastic (tested with two simultaneous requests). Requests above the currently available quantity are refused.
- **Money:** totals are whole UGX with integer arithmetic. The agreed price and the recycler's *confirmed received* kg are stored on the order item; Phase 7 will invoice from them. No payment happens in this phase.
- **Who may do what:** `orders.manage` (recyclers, own orders) and `orders.review` (Super Administrator, Project Manager, Hub Manager at that hub). `OrderService::sideOf()` decides which side a user is on, so an administrator can never act as the recycler. A Hub Operator has no access to orders. Dispatching also needs `inventory.manage`.
- **Order dispatches** are confirmed by the recycler (the hub cannot mark them delivered). Cancelling a load from the inventory screen returns the stock *and* the reservation and rolls the order back.
- **Expiry:** applied whenever an order is opened, and by `php jobs.php expire-orders` (schedule it with cron or Windows Task Scheduler; on Hostinger use a cron job).
- Not in this phase: editing a recycler's company profile and material requirements, and notifications (SMS/email arrive in Phase 9; for now dashboards show what is waiting).
- `php seed.php demo-data` also adds a DEMO order being delivered (one load waiting for the recycler to confirm) and a DEMO request waiting for the hub.

### Financial management (Phase 7)

- **Money ledger, not stored balances:** every movement of money is an append-only row in `financial_ledger` (whole UGX, signed from the account's point of view). Balances are always the sum of entries. `App\Services\LedgerService` is the only writer; wrong signs, wrong account types and double posting of the same source event are refused. `/finance` shows a **ledger check** that compares the ledger with the records it is built from (approved collections, payments, invoices).
- **Picker earnings:** approving a collection credits the picker; reversing it takes the credit back. Screens: `/earnings` (picker), `/earnings/{pickerId}` (staff for their hubs), printable income statement at `/earnings/statement`. **If a collection is reversed after the picker was already paid, the balance goes negative** (with a warning) and is recovered from future earnings; no cash is clawed back.
- **Payouts:** request (the picker, or a Hub Manager/Super Administrator for them; at most the *available* amount = balance minus money already in requests; min UGX 1,000, max UGX 5,000,000, set in `config/app.php` under `finance`) → **approval by a different person** (Project Manager or Super Administrator; never the requester) → payment. Mobile money goes only to the picker's registered phone; cash is paid at the hub.
- **Payments:** statuses **pending, processing, successful, failed, reversed** (`PaymentService::TRANSITIONS`). Executing a payment goes through a `PaymentProvider` (`app/Services/Payments`): `ManualProvider` (staff record the real mobile-money transaction ID or a cash receipt note; **default**) and `MockProvider` (development simulator; refuses to run in production). Set `finance.provider` in `config/app.php`. MTN MoMo and Airtel Money providers plug into the same interface in Phase 9. Every attempt is kept in `payment_attempts`; a failed payment can be retried; a provider reference can only back one payment; each payout has an idempotency key; processing re-checks the balance under a row lock. A reversal needs `payments.reverse` and a reason and posts an opposite ledger entry.
- **Recycler invoices:** issued **automatically** when an order completes: *confirmed received kg × agreed price*, whole UGX (orders closed short are billed only for what arrived; if a load is still unconfirmed, the invoice waits for the confirmation). One invoice per order (unique key), 14-day payment terms (`finance.invoice_terms_days`). Screens: `/invoices`, `/statement` (recycler account statement). A Project Manager or Super Administrator can void an *unpaid* invoice with a reason.
- **Recycler payments:** recorded against an invoice by one person (`invoices.manage`) and **confirmed by a different person** (`payments.approve`) before they count. Partial payments are allowed; recording is capped at what is still open (pending receipts included). Reversible with a reason.
- **Reconciliation** (`/finance/reconciliation`): tick successful payments off against the mobile-money or bank statement with a statement reference. Unreconciled items stay visible, with reconciled/unreconciled totals.
- **Who sees what:** pickers their own money; recyclers their own invoices and payments; hub staff the pickers and invoices of their hubs; Project Managers and Super Administrators everything. Phone numbers are masked except for Super Administrators; statements and receipts never include phone numbers or national IDs.
- **Jobs:** `php jobs.php poll-payments` (settles payments left "processing" by a provider) and `php jobs.php generate-invoices` (safety net). Schedule them with cron / Task Scheduler.
- **Back-fill:** migration `0019` credits pickers for collections approved before Phase 7 (safe to re-run).
- `php seed.php demo-data` now also leaves: a DEMO order that was delivered, closed short and invoiced (UGX 5,200); a DEMO cash payout taken through request, approval and payment; a DEMO mobile-money payout waiting for approval; and a DEMO recycler payment waiting for a second person to confirm.

### Reports and analytics (Phase 8)

- **Eight reports at `/reports`:** collections (by day/week/month, hub, neighbourhood), picker performance (with a "quiet pickers" list), hub performance (approval time, rejection rate, stock, dispatches, losses), inventory (balances plus opening + movements = closing reconciliation), recycler purchasing, financial, payments, and environmental/programme impact. Every number is calculated from the recorded data at the moment you open the report; nothing is hard-coded.
- **Exports:** CSV, Excel (.xlsx) and PDF, written by the app itself (`app/Services/Exports`, no libraries). CSV has a UTF-8 BOM and neutralises cells that start with `= + - @`. Exports are capped at 50,000 rows per table; screens show the first 500. Every export is recorded in the audit trail (`report.exported`: who, which report, format, filters, row count).
- **Who sees what:** Super Administrators and Project Managers open and export all reports. Hub Managers get collections, picker performance, hub performance and inventory, always limited to their own hubs (a different `hub_id` in the URL is ignored). Hub Operators, pickers and recyclers have no access (HTTP 403). Reports and exports never contain national IDs or phone numbers.
- **Dates** are East Africa Time days (UTC+3) over UTC-stored timestamps. Ranges are validated (reversed ranges are swapped, ranges over 5 years are trimmed).
- **Impact figures** are measured only (kg, people, UGX). Bottle counts and CO2e savings stay **off** unless you set `impact.bottles_per_kg`, `impact.co2e_kg_per_kg` and a `impact.source` in `config/app.php`; no invented conversion factors ship with the app.
- **Charts** load Chart.js only when someone clicks "Show chart".
- Migration `0020` adds the `reports.export` permission and report indexes.

### External integrations: SMS, USSD, MTN MoMo, Airtel Money (Phase 9)

Everything is **off by default** and falls back to the safe local behaviour. Keys go ONLY in `config/app.local.php` (git-ignored); see `integrations` in `config/app.php` for every setting. **Nothing here has been run against the real providers yet**: it was built from their public documentation and tested against a local fake server, so test each one in its own sandbox before switching it on.

- **SMS** (`app/Services/Sms`, `SmsService`): events (collection approved, payout paid, registration approved/rejected) write to an `sms_outbox` queue inside their own transaction; `php jobs.php send-sms` (schedule it every 1–2 minutes) sends them. Retries with back-off (2, 4, 8, 16 min, max 5 attempts), `sms_opt_out` per user, duplicate protection, delivery reports. Drivers: `log` (default; refuses in production), `mock` (tests), `africastalking`. Messages carry no national IDs.
- **MTN MoMo and Airtel Money payouts** (`app/Services/Payments`): set `finance.provider` to `momo` (routes by number prefix: 77/78/76/39 = MTN, 70/75/74/20 = Airtel) and enable each provider's block. Each attempt has its own reference, so a retry can never be mistaken for a duplicate and a repeated send can never pay twice. **A timeout or 5xx after sending leaves the payment "processing", never "failed"**, because the money may have moved; `php jobs.php poll-payments` (schedule it every few minutes) asks the provider and settles it. Cash payouts stay manual. The Airtel disbursement PIN is encrypted with Airtel's public key before sending.
- **Callbacks** (`/webhooks/mtn/<token>`, `/webhooks/airtel/<token>`, `/webhooks/sms/<token>`): a callback is only a nudge. It never moves money; the app asks the provider and acts on that answer, so forged or replayed callbacks change nothing. Set `integrations.webhook_token` (24+ random characters) in `app.local.php`; without it all callback URLs answer 404. Rate-limited per IP; requests are logged without payloads.
- **USSD** (`/ussd/<token>`, Africa's Talking format; set `integrations.ussd.enabled`): the picker is identified by the phone number the network reports. Menu: balance, last 3 collections, prices, request a payout. **There is no PIN**, so a payout request is capped (`payout_max_ugx`, default UGX 100,000), limited per day (3), made once per session, goes only to the registered phone, is audited, and still needs the normal approval by someone else.
- **Not done in this phase:** collecting recycler invoice payments by prompting the recycler's phone (recycler payments are still recorded by staff and confirmed by a second person), and SMS for new marketplace offers. Migration `0021` adds `sms_outbox`, `webhook_log` and `users.sms_opt_out`.

### Geographic and programme monitoring (Phase 10)

- **Map and hotspots** (`/monitoring/map`, Super Administrator, Project Manager, Hub Manager for their own hubs): hubs, recycling companies and plastic recovery per neighbourhood (circle size = kg), with date and hub filters. The same figures are always in tables beside the map, which also list every place whose **location is not set**. **Individual pickers and individual collections are never placed on a map**: recovery is counted per neighbourhood (the picker's home neighbourhood) and exports contain no picker names, national IDs or phone numbers.
- **Coordinates are entered by people, never guessed:** latitude/longitude fields (validated to lie inside Uganda; swapped values are caught) with a "Pick on map" click on the hub form, the neighbourhoods page and the recycler page. No coordinates are shipped for Walbiongo, Olailong or Kabedo Opong: enter real ones at `/neighbourhoods`. Changes to neighbourhood and recycler locations are audited.
- **Maps** use Leaflet 1.9.4 bundled in `public/assets/vendor/leaflet` (BSD-2 licence). It, and the street background, are fetched **only after someone clicks "Show map"**. The background is OpenStreetMap's public tile server (`integrations.maps.tile_url` and `attribution` in `config/app.php`): the viewer's browser contacts it, it suits light use, and for heavy use you should switch to a tile provider you have an account with (put any key in `config/app.local.php` only).
- **Programme progress** (`/monitoring/programme`, Super Administrator and Project Manager): live progress against the five targets and a month-by-month table (kg collected and sold, pickers earning, new pickers, hubs collecting, income earned and paid) over 6, 12 or 24 months. Only the Super Administrator can change targets (`targets.manage`); each change is audited with the old and new value. Months are East Africa Time. Bottle and CO2 estimates remain off unless conversion factors and a source are configured (Phase 8).
- **Reports:** two new reports, *Geographic* (Hub Managers: own hubs only) and *Programme progress and monthly impact* (Super Administrator, Project Manager), with CSV, Excel and PDF downloads and the usual audit.
- Migration `0022` adds the `monitoring.view` and `targets.manage` permissions and an index for the hotspot queries.

### Testing, security and deployment (Phase 11)

- **Security:** a strict Content-Security-Policy (no inline scripts or event handlers; confirmations and printing use `data-confirm` / `data-print`), HSTS, Permissions-Policy and friends (`app/Core/SecurityHeaders.php`). Details, controls and accepted risks: [`docs/SECURITY.md`](docs/SECURITY.md).
- **Tests:** `php tests/run_all.php` runs every suite (all phases plus the audits below); `tests/phase11_security.php` walks every route as every role and probes CSRF, injection, XSS, IDOR, file exposure and sessions; `tests/phase11_journey.php` is an end-to-end story (register → collect → earn → payout → recycler order → invoice → payment → reports → backup and restore proof); `tests/perf_load.php` loads the app with thousands of rows and concurrent users.
- **Audits (added in the production-readiness pass):** `tests/audit_links.php` signs in as each of the six roles and follows every link, form and asset it finds; `tests/audit_database.php` is a read-only integrity check of structure, keys, indexes and the money and stock ledgers; `tests/audit_env.php` checks `.env` handling and priority. They never change real data (the link audit creates and removes its own `phase11test.*` users).
- **Testing against another server:** set `PLASTILINK_TEST_URL` (for example `http://localhost:8100`) to run the suites against PHP's built-in web server instead of Apache: `php -S localhost:8100 -t public tests/router.php`. `tests/router.php` serves real files, refuses dotfiles like Apache and sends everything else to `public/index.php`. (On the machine used for this audit, long-running HTTP clients were being terminated when talking to the local Apache, so the full suite was run this way.)
- **Production configuration:** copy `config/app.production.php.example` to `config/app.local.php`; run `php deploy/preflight.php` (fails loudly on unsafe settings, demo data, missing admin, pending migrations, failing ledger checks).
- **First administrator on a server:** `php create-admin.php --email=… --name="…"` (prints a one-time password). Never run `seed.php` in production.
- **Package:** `php deploy/build.php` (Layout A: one zip for `public_html`) or `php deploy/build.php --split` (Layout B: private folder + public stub). The package contains no secrets, tests, docs or demo seeder. Production `.htaccess` adds HTTPS redirect, HSTS, compression and caching.
- **Backups:** `php backup.php run | list | verify | prune | restore` (pure PHP, encrypted with `backup.key`, verified by a real restore into a scratch database when the database user may create one).
- **Landing-page hub map:** the home page has a "Find a hub" map (Leaflet + OpenStreetMap, loaded only on a click) showing active hubs that have coordinates, with an optional live location tracker, nearest hub and straight-line route. Set a hub's coordinates on its edit form to make it appear. Privacy details: `docs/DATA_PROTECTION.md`.`n- **Docs:** [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) (Hostinger runbook), [`docs/OPERATIONS.md`](docs/OPERATIONS.md) (daily/weekly tasks, backups, restore, incidents), [`docs/UAT.md`](docs/UAT.md) (acceptance scripts), [`docs/USER_GUIDES.md`](docs/USER_GUIDES.md), [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md), [`docs/DATA_PROTECTION.md`](docs/DATA_PROTECTION.md), [`CHANGELOG.md`](CHANGELOG.md).

### Useful commands

| Command | Purpose |
|---|---|
| `php migrate.php migrate` | Run pending migrations |
| `php migrate.php status` | Show applied / pending |
| `php migrate.php rollback [n]` | Roll back the last n batches |
| `php tests/phase1_smoke.php` | Run Phase 1 tests (needs Apache running) |
| `php tests/phase2_auth.php` | Run Phase 2 auth/RBAC tests (creates and removes temporary test users) |
| `php tests/phase3_admin.php` | Run Phase 3 administration, registration, approval and hub-scoping tests |
| `php tests/phase4_collections.php` | Run Phase 4 price, collection, approval, receipt and scoping tests |
| `php tests/phase5_inventory.php` | Run Phase 5 ledger, transfer, dispatch, adjustment, reservation and race tests |
| `php tests/phase6_marketplace.php` | Run Phase 6 offer, negotiation, reservation, fulfilment, scoping and race tests |
| `php tests/phase7_finance.php` | Run Phase 7 ledger, payout, payment, invoice, reconciliation and race tests |
| `php tests/phase8_reports.php` | Run Phase 8 report-number, export-format, scoping, privacy, audit and performance tests |
| `php tests/phase9_integrations.php` | Run Phase 9 SMS, MTN/Airtel, callback and USSD tests (starts a local fake provider server) |
| `php tests/phase10_monitoring.php` | Run Phase 10 coordinate, map data, hotspot, programme target, scoping, privacy and export tests |
| `php jobs.php send-sms` | Send queued text messages |
| `php jobs.php expire-orders` | Expire purchase-order negotiations that were not answered in time |
| `php jobs.php poll-payments` / `generate-invoices` | Settle "processing" payments / invoice completed orders that have none |
| `php seed.php demo-data` | Create labelled demo hubs, pickers, recyclers, a price, collections, stock movements and orders |

`/styleguide` shows the shared design system. It is only registered when `app.env` is not `production`.

## Structure

```
app/          Core (router, DB, view, errors), Controllers, Models, Services, Middleware, Helpers
config/       app.php, database.php (+ git-ignored *.local.php overrides)
database/     migrations/, seeds/
public/       index.php (front controller), assets/, uploads/
resources/    views/ (layouts, components, errors, home, ...)
routes/       web.php
storage/      logs/, receipts/, backups/, sessions/ (not web-accessible)
tests/        phase suites, audits, helpers
deploy/       build.php (website package), preflight.php (server check), htaccess.production
android/      Android test app (WebView shell) and build script
docs/         operations, security, architecture, mobile and user documentation
```

Request flow: `public/index.php` → bootstrap → CSRF check → `routes/web.php` → Controller → View.

## Conventions

- Escape all dynamic output with `e()`. Use `url()` and `asset()` for links so the XAMPP sub-folder works.
- Database access: PDO prepared statements only (`App\Core\Database`). Multi-record writes use `Database::transaction()`.
- Timestamps are stored in UTC and displayed in `Africa/Kampala` (`format_datetime()`). Money is UGX (`format_ugx()`).
- Errors are logged to `storage/logs/`. Details are shown only when `app.debug` is true.
- CSRF is enforced for every POST/PUT/PATCH/DELETE (`csrf_field()` in forms). Failure returns HTTP 400.

## Security notes

- Never commit `.env` or `config/*.local.php`. They hold real credentials and are in `.gitignore`; the package builder refuses to include them.
- `app/`, `config/`, `database/`, `resources/`, `routes/`, `storage/`, `tests/`, `deploy/`, `docs/`, `android/`, root `*.md` files and every dotfile (including `.env`) are blocked from the web by `.htaccess`.
- Session files live in `storage/sessions/` (private), not the shared system temp folder.
- `public/uploads/` blocks script execution. The application has no file-upload feature.

## Deploying (summary)

Full steps: [`DEPLOYMENT_GUIDE.md`](DEPLOYMENT_GUIDE.md). In short: build the package with `php deploy/build.php`, create the database and user (see [`DATABASE_SETUP.md`](DATABASE_SETUP.md)), upload and extract, copy `.env.example` to `.env` and fill it in (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, database and `BACKUP_KEY`), enable SSL, run `php migrate.php migrate`, `php create-admin.php`, `php deploy/preflight.php`, then add the cron jobs. Do a rehearsal on a staging address first.

## Roadmap

1. **Foundation** ✅
2. **Authentication and RBAC** ✅
3. **Administration and user management** ✅
4. **Collection hub operations** ✅
5. **Inventory** ✅
6. **Recycler marketplace** ✅
7. **Financial management** ✅
8. **Reports and analytics** ✅
9. **External integrations** (SMS, USSD, MTN MoMo, Airtel Money) ✅ built and tested against fakes; live credentials and sandbox runs still needed
10. **Geographic and programme monitoring** ✅
11. **Testing and deployment** ✅ (built and tested locally; the Hostinger deployment itself and UAT are for you to carry out with docs/DEPLOYMENT.md and docs/UAT.md)

12. **Audit and production readiness** ✅ (see [`SYSTEM_AUDIT_REPORT.md`](SYSTEM_AUDIT_REPORT.md)): link and database audits, environment configuration, private session storage, notification bell and dashboard charts, public-site polish.

PHP extensions `gd`, `zip` and `intl` are **not** needed: spreadsheet, PDF and ZIP files are written by the application itself. See [`SYSTEM_REQUIREMENTS.md`](SYSTEM_REQUIREMENTS.md) for the exact list.
