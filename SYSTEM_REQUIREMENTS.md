# System requirements

What PlastiLink needs to run, on a developer PC (XAMPP) and on a production server. Everything here was taken from the code and checked with `php deploy/preflight.php`, not guessed.

## Server software

| Component | Minimum | Tested with | Notes |
|---|---|---|---|
| **PHP** | **8.2** | 8.2.12 | Developed and tested on 8.2; the pre-flight check enforces 8.2 or newer. PHP 8.3 and 8.4 are expected to work but have **not** been tested here. |
| **MariaDB / MySQL** | MariaDB **10.4** / MySQL **8.0** | MariaDB 10.4.32 | InnoDB, `utf8mb4`. Transactions, row locking (`SELECT … FOR UPDATE`) and foreign keys are required. |
| **Web server** | Apache 2.4 with `mod_rewrite` | Apache 2.4.58 | `mod_headers`, `mod_deflate` and `mod_expires` are optional but used by the production `.htaccess`. Nginx works if you reproduce the rewrite and block rules (see `DEPLOYMENT_GUIDE.md`). |
| **TLS / HTTPS** | Required in production | n/a | Needed for secure cookies, HSTS, the installable web app and any mobile-money integration. |
| **Cron** | Required in production | n/a | Five scheduled commands (see `DEPLOYMENT_GUIDE.md`). |

## PHP extensions

**Required** (the pre-flight check fails without them): `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zlib`, `json`.

**Used and enabled by default in standard PHP builds:** `session`, `hash`, `filter`, `ctype`, `pcre`, `date`.

**Not needed:** `gd`, `intl`, `zip` (spreadsheet and ZIP files are written by the app itself), `bcmath`, `sodium`, `fileinfo`, `Composer`.

| Extension | Why |
|---|---|
| `pdo_mysql` | All database access (prepared statements only). |
| `mbstring` | Names, search and text-length rules for non-ASCII names. |
| `openssl` | Backup encryption (AES-256-GCM) and the Airtel PIN encryption. |
| `curl` | SMS gateway and mobile-money providers; test clients. |
| `zlib` | Compressed database backups. |
| `json` | Callbacks, USSD, JSON endpoints. |

**Recommended `php.ini` (production):** `display_errors=Off`, `log_errors=On`, `expose_php=Off`, `session.cookie_httponly=1`, `date.timezone=Africa/Kampala`, `memory_limit=128M` (backups and exports are built in memory; very large databases need more), `opcache.enable=1`.

## Application

- **No Composer, no Node.js, no build step.** Front-end libraries are bundled in `public/assets/vendor/`: Bootstrap 5.3.3, Bootstrap Icons 1.11.3, Chart.js 4.4.3, Leaflet 1.9.4.
- **Time zone:** the application runs in `Africa/Kampala`; the database stores times in UTC and the app converts.
- **Currency and units:** Uganda shillings as whole numbers (no decimals); weights in kilograms with up to three decimals.
- **Disk:** about 15 MB for the application; `storage/` grows with logs, receipts and backups. Plan at least 1 GB.
- **Writable folders:** `storage/logs`, `storage/receipts`, `storage/backups` (mode 750 or 755, owned by the web user). Nothing else needs write access.

## Browsers

Targets: current Chrome, Edge, Firefox and Safari, and Chrome on Android 7 or newer (the Android test app uses the system WebView). **Actually tested here:** Chromium-based browsers (the built-in preview) on desktop and at phone width; Firefox, Safari and real devices have not been tested. Internet Explorer is not supported. The signed-in pages use a modern CSS feature (`:has()`) only for the phone Actions column; older browsers fall back to a normal scrolling table.

## Optional services (all off by default)

| Service | Needed for | Where it is configured |
|---|---|---|
| Africa's Talking account | SMS and USSD | `integrations.sms`, `integrations.ussd` |
| MTN MoMo Collections/Disbursements | Mobile-money payouts | `integrations.momo.mtn` |
| Airtel Money Open API | Mobile-money payouts | `integrations.momo.airtel` |
| OpenStreetMap tiles (or another tile server) | Map background | `integrations.maps.tile_url` |

Until each provider has been tested in its own sandbox, payouts are recorded manually and no SMS is delivered. Secrets go **only** in `.env`, the server's environment, or `config/*.local.php`, never in git.

## Android test app (optional)

JDK 17 and Android SDK build-tools 34 (see `docs/MOBILE.md`). Not needed to run the website.
