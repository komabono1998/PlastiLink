# Database setup

PlastiLink uses one MariaDB/MySQL database (default name `plastilink_db`). The schema is created and changed **only through migrations**, so a new server and an upgraded server end up identical.

## 1. Create the database and a dedicated user

Use a user that can reach **only** this database. Never use `root` for the application.

```sql
CREATE DATABASE plastilink_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'plastilink'@'localhost' IDENTIFIED BY 'a-long-random-password';
GRANT ALL PRIVILEGES ON plastilink_db.* TO 'plastilink'@'localhost';
FLUSH PRIVILEGES;
```

- **XAMPP (development):** run this in phpMyAdmin → SQL, and use host `127.0.0.1`.
- **Hostinger / shared hosting:** create the database and user in hPanel → Databases → MySQL Databases. Names get a prefix (for example `u123456789_plastilink`). Give the user all privileges on that database only, and use host `localhost` unless the panel says otherwise.
- If a connection fails with *Access denied … 1044* the user exists but has no privileges on the database: repeat the `GRANT`.

## 2. Tell the application where it is

Put the values in **one** of these (highest priority last; none is committed to git):

1. `config/database.local.php` (copy `config/database.local.php.example`), or
2. `.env` in the project root (copy `.env.example`), or
3. real environment variables on the server (`DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).

Environment values override `config/*.local.php`, which overrides `config/database.php`.

## 3. Create the tables

```bash
php migrate.php status      # what is applied / pending
php migrate.php migrate     # apply everything pending, in order, in batches
```

The 23 migrations create 34 tables and load only **system data**: roles and permissions, the programme target settings, the PET plastic category, and the three starting neighbourhoods (Walbiongo, Olailong, Kabedo Opong). No prices, hubs, users or demo records are created.

`php migrate.php rollback [n]` undoes batches. **It is for development only**: on live data restore a backup instead (see below).

## 4. First administrator

```bash
php create-admin.php --email=you@example.org --name="Your Name" --phone=07XXXXXXXX
```

It prints a one-time temporary password; the person must change it at first sign-in. **Never run `seed.php` on a server**: it creates demo accounts and demo data, and refuses to run when the environment is `production`.

## 5. What the database contains (34 tables)

| Area | Tables |
|---|---|
| Access | `users`, `roles`, `permissions`, `role_permissions`, `login_attempts`, `password_resets` |
| People and places | `pickers`, `recyclers`, `neighbourhoods`, `collection_hubs`, `hub_staff` |
| Collections | `plastic_categories`, `price_lists`, `collection_transactions`, `weighing_records`, `receipts` |
| Stock | `inventory`, `stock_movements`, `stock_transfers`, `stock_dispatches`, `stock_adjustments` |
| Marketplace | `purchase_orders`, order items and negotiation tables, `invoices` |
| Money | `financial_ledger`, `payment_requests`, `payments`, reconciliation tables |
| Integrations | `sms_outbox`, `webhook_log` |
| System | `system_settings`, `audit_logs`, `migrations` |

(Run `SHOW TABLES;` for the exact list.)

### Design rules the database enforces

- **InnoDB and `utf8mb4` everywhere**; 84 foreign keys, each indexed; every table has a primary key.
- **Money is whole UGX** (`BIGINT`/`INT` columns named `*_ugx`), weights are fixed-point decimals. No floating point.
- **Ledgers are append-only:** `stock_movements` and `financial_ledger` are only ever inserted into; corrections are new opposite entries. Balances (`inventory`, account balances) are checked against the ledgers by the audit.
- **Idempotency:** unique tokens (`submission_token`, `idempotency_key`, `dedupe_key`) make a repeated submit harmless.
- **Row locking** (`SELECT … FOR UPDATE`) protects stock and payments from double use.

## 6. Check integrity

```bash
php tests/audit_database.php     # read-only: structure, keys, indexes, ledgers vs balances, orphans, duplicates
php deploy/preflight.php         # server readiness, including "ledger checks pass"
```

Both only read. Run them after every deployment or restore.

## 7. Backups and recovery

```bash
php backup.php run                                   # dump + verify (restore into a scratch database) + prune old sets
php backup.php list
php backup.php verify [set]                          # prove a backup restores
php backup.php restore <set> --yes-overwrite=<db>    # replaces the live database; asks for the database name as confirmation
```

- Set `BACKUP_KEY` (32+ random characters) so backups are **encrypted** (AES-256-GCM). Without the key an encrypted backup **cannot** be restored: keep a copy somewhere safe, away from the server.
- Schedule `php backup.php run` nightly. Keeps 14 daily and 8 weekly sets by default (`backup.keep_daily`, `backup.keep_weekly`).
- Copy backups **off the server** regularly. A backup on the same disk does not survive losing the server.
- Before any upgrade: run a backup first, then `php migrate.php migrate`. To roll back an upgrade that changed the schema, restore the pre-upgrade backup.

## 8. Moving the database to another server

1. `php backup.php run` on the old server; copy the newest set and the backup key to the new one.
2. Create the empty database and user on the new server (section 1), configure credentials (section 2).
3. `php backup.php restore <set> --yes-overwrite=<database name>`, then `php tests/audit_database.php`.
4. Do **not** run `migrate.php` first on an empty database and then restore on top without checking `migrate.php status`: a restore brings its own `migrations` table.

## 9. Troubleshooting

| Symptom | Likely cause |
|---|---|
| `SQLSTATE[HY000] [2002]` connection refused | MySQL/MariaDB is not running, or wrong host/port. |
| `1044 Access denied for user … to database` | The user has no privileges on the database: run the `GRANT`. |
| `1045 Access denied (using password)` | Wrong password in `.env` / `config/database.local.php`. |
| `/health` shows `"database":"down"` | Same as above; check `storage/logs`. |
| MariaDB will not start after a power cut (XAMPP) | An Aria system-table log is damaged. Back up `mysql\data`, run `aria_chk -r` on `mysql\*.MAI`, delete `aria_log.*` and `aria_log_control`, then start again. Your application tables (InnoDB) are not affected. |
