# Deployment guide

How to put PlastiLink on a production server. Written for Hostinger shared hosting (PHP + MariaDB + cron + free SSL) and adapted for any Linux host.

> **Status:** this guide has been followed in full only on a developer PC (XAMPP). It has **not yet been run on Hostinger or any live server.** Do a complete rehearsal on a staging address first (a free subdomain such as `staging.yourdomain`), run the acceptance scripts in `docs/UAT.md` there, and only then repeat the steps for the live domain. PlastiLink handles money and personal data.
>
> Nothing in this repository deploys by itself. Every step below is done by a person, with access to the hosting account that only you have.

Related: [`SYSTEM_REQUIREMENTS.md`](SYSTEM_REQUIREMENTS.md) · [`DATABASE_SETUP.md`](DATABASE_SETUP.md) · [`.env.example`](.env.example) · `docs/OPERATIONS.md` · `docs/SECURITY.md`

## 0. Before you start

You need: the domain pointing at the host; a password manager for secrets; the name, email and phone of the first Super Administrator; and the build package (step 1).

Decide the **layout**:

- **Layout A (simplest):** one zip unpacked into the domain's `public_html`. The root `.htaccess` sends requests to `public/` and blocks every internal folder.
- **Layout B (more private, preferred if the plan allows it):** the application sits in a folder **next to** `public_html` (for example `~/plastilink`), and only `public/` content is inside `public_html`. Internals, config, logs and backups are then not reachable from the web at all.

## 1. Build the package (on your own computer)

```bash
php deploy/build.php            # Layout A: deploy/dist/plastilink.zip
php deploy/build.php --split    # Layout B: plastilink-private.zip + plastilink-public.zip
```

It also writes `deploy/dist/SHA256SUMS.txt`. The package contains no tests, docs, `.git`, `.env`, local config, logs, backups, session files, Android sources or demo seeder, and the build **refuses** to run if a secret file would be included.

## 2. Create the database

See [`DATABASE_SETUP.md`](DATABASE_SETUP.md) §1. In hPanel → Databases → MySQL Databases create a database and a user with a long random password, give the user **all privileges on that database only**, and note the three values.

## 3. PHP version and extensions (hPanel → Advanced → PHP Configuration)

PHP **8.2 or newer**; extensions `pdo_mysql`, `mbstring`, `openssl`, `curl`, `zlib`, `json`; `display_errors` **Off**. Everything else is listed in `SYSTEM_REQUIREMENTS.md`.

## 4. Upload and unpack

1. File Manager (or SFTP): Layout A: upload `plastilink.zip` into `public_html` and extract. Layout B: upload `plastilink-private.zip` next to `public_html` (extract into a folder named `plastilink`) and `plastilink-public.zip` into `public_html`.
2. Compare `sha256sum <zip>` (hPanel terminal) with `SHA256SUMS.txt`, then delete the zips.

## 5. Configure (secrets stay on the server)

Copy `.env.example` to **`.env`** in the application folder (the folder that contains `migrate.php`) and fill it in:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.example
DB_HOST=localhost
DB_DATABASE=u123456789_plastilink
DB_USERNAME=u123456789_plastilink
DB_PASSWORD=<the long random password>
BACKUP_KEY=<32+ random characters; keep a copy somewhere safe, away from the server>
```

- Priority is: defaults < `config/*.local.php` < `.env` < real environment variables. If your host lets you set environment variables, you can use those instead of a `.env` file. `config/app.production.php.example` still works as an alternative.
- Permissions: `.env` **640**, folders **755**, `storage/` and its sub-folders writable by your account (**750** or **755**). The application creates `storage/sessions` on first use.
- Never put these values in code, git, a ticket or an email. The package does not contain them.
- Layout A: `.env` sits inside `public_html`. The shipped `.htaccess` refuses every dotfile, but confirm it yourself (step 10). Layout B keeps it outside the web root.

## 6. HTTPS

hPanel → Security → SSL: install the free certificate and turn on **Force HTTPS**. The shipped `.htaccess` also redirects to https and sends HSTS (only over https in production).

## 7. Create the tables and the first administrator

Run over SSH (hPanel → Advanced → SSH), or as one-off cron jobs if your plan has no SSH:

```bash
cd path/to/app
php migrate.php migrate
php create-admin.php --email=you@yourdomain.org --name="Your Name" --phone=07XXXXXXXX
```

The second command prints a one-time password. Sign in and change it immediately. **Never run `seed.php` on a server** (it creates demo accounts and refuses to run when `APP_ENV=production`). Then enter the real data in the web app: neighbourhoods and coordinates, hubs and their staff, plastic prices at `/prices`, recyclers. Do not leave demo prices.

## 8. Pre-flight check

```bash
php deploy/preflight.php
```

Fix every `[FAIL]`. Treat a `[WARN]` as a decision you can explain (for example "no SMS gateway yet"). It checks PHP version and extensions, production settings, HTTPS URL, writable folders, file permissions, the database and migrations, an active administrator, absence of demo data, and that the stock and money ledgers verify.

## 9. Scheduled jobs (hPanel → Advanced → Cron Jobs)

Use the PHP path hPanel shows (for example `/usr/bin/php`) and your application path:

| When | Command | What it does |
|---|---|---|
| every minute (or every 2) | `/usr/bin/php /home/USER/…/jobs.php send-sms` | sends queued text messages |
| every 5 minutes | `… jobs.php poll-payments` | settles mobile-money payouts that are still "processing" |
| every 15 minutes | `… jobs.php expire-orders` | expires unanswered marketplace negotiations |
| every hour | `… jobs.php generate-invoices` | safety net for invoices |
| nightly at 02:00 | `… backup.php run` | encrypted, verified database and file backup |

In crontab syntax, for example: `*/5 * * * * /usr/bin/php /home/USER/domains/example.org/plastilink/jobs.php poll-payments`.

## 10. Post-deploy checklist

- [ ] `https://yourdomain/health` shows `{"status":"ok", …}`; `http://` redirects to `https://`.
- [ ] These all answer 403 or 404: `/.env`, `/.git/config`, `/config/app.php`, `/storage/`, `/storage/sessions/`, `/migrate.php`, `/backup.php`, `/tests/`, `/docs/`, `/README.md`, `/composer.json`.
- [ ] Sign in as the Super Administrator, change the password, create a Hub Manager and a Hub Operator, sign in as each.
- [ ] Record one real test collection with a real scale reading, approve it as a second person, check receipt, earnings and stock.
- [ ] `php backup.php run` works; `php backup.php list` shows it; **copy the file off the server** (`docs/OPERATIONS.md`).
- [ ] The five cron jobs are listed in hPanel.
- [ ] You can say where the backup key copy is kept and who has it.
- [ ] `php tests/audit_database.php` ends with `DATABASE OK`.

## 11. Running on other hosting (outside XAMPP and Hostinger)

- **Apache:** the shipped `.htaccess` files do the work. Needs `mod_rewrite` and `AllowOverride All` for the folder. If you can set the document root to `public/`, do that (Layout B) and keep the application folder outside it.
- **Nginx (not tested here; adapt and test on staging):**

  ```nginx
  server {
      listen 443 ssl http2;
      server_name your-domain.example;
      root /var/www/plastilink/public;          # the public/ folder only
      index index.php;

      location ~ /\.(?!well-known/) { deny all; }                  # .env, .git, .htaccess
      location ~* \.(sql|gz|enc|zip|bak|log|env|ini|example)$ { deny all; }
      location / { try_files $uri /index.php?$query_string; }
      location = /index.php {
          include fastcgi_params;
          fastcgi_param SCRIPT_FILENAME $document_root/index.php;
          fastcgi_pass unix:/run/php/php8.2-fpm.sock;
      }
      location ~ \.php$ { return 404; }                            # no other PHP file is ever executed
      add_header Strict-Transport-Security "max-age=31536000; includeSubDomains" always;
  }
  ```

  The application sends its own Content-Security-Policy and other security headers.
- **Windows/IIS or a Windows vhost at the web root:** supported (a Windows-specific base-path bug was found and fixed in this audit), but not a tested production path.
- **Any host:** the same `.env`, `php migrate.php migrate`, `php deploy/preflight.php` and cron steps apply. Use HTTPS.

## 12. Logs and monitoring

- Application errors go to `storage/logs/app-YYYY-MM-DD.log` (details never shown to visitors in production). Check it after each deployment and weekly; delete or archive old files.
- `GET /health` returns only status and database up/down. Point a free uptime monitor at it.
- Sensitive actions, access denials and exports are in the audit trail (`/admin/audit`, Super Administrator).

## 13. Updating later

1. Build a new package. **Take a fresh backup first** (`php backup.php run`) and copy it off the server.
2. Upload and extract over the old files. The package does not contain `.env`, `config/*.local.php`, `storage/` or `public/uploads/`, so extracting over them is safe.
3. `php migrate.php migrate`, then `php deploy/preflight.php`, then the smoke checks in step 10.

## 14. Rolling back

Re-extract the previous package over the files. If a **migration** was applied and must be undone, restore the pre-update backup (`DATABASE_SETUP.md` §7). `php migrate.php rollback` is for development and must not be used on live data.

## 15. Going live with real providers

SMS (Africa's Talking), MTN MoMo and Airtel Money are **off by default and have only been tested against local simulators.** Switch each on separately, in its own sandbox first, with small real amounts, after the provider has confirmed your account (set the values in `.env`). Until then payouts are recorded manually and no SMS is delivered. See the "External integrations" section of the README.

## 16. Final checks before announcing

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` is the real https address.
- [ ] Demo accounts and demo data do not exist (`preflight` checks).
- [ ] Real prices, hubs, neighbourhood coordinates and staff are entered.
- [ ] UAT (`docs/UAT.md`) signed off on staging with real users.
- [ ] A restore from the newest off-server backup was tested at least once.
- [ ] Someone other than the developer knows where the credentials and the backup key are kept.
