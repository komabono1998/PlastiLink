<?php
declare(strict_types=1);

/**
 * Database integrity audit (read-only: it never changes or deletes data).
 *   php tests/audit_database.php
 * Checks structure (engines, character sets, keys, indexes, data types) and the consistency of the records themselves
 * (ledgers vs balances, approved collections vs receipts, orphans, duplicates). Exit code 1 if a hard check fails; warnings are advice.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;

$pdo = Database::connection();
$db = (string) Config::get('database.database');
$hard = 0;
$warn = 0;
$ok = static function (string $name, bool $good, string $detail = '', bool $warnOnly = false) use (&$hard, &$warn): void {
    if ($good) {
        echo "[ok]   $name\n";
    } elseif ($warnOnly) {
        $warn++;
        echo "[warn] $name" . ($detail !== '' ? "  -> $detail" : '') . "\n";
    } else {
        $hard++;
        echo "[FAIL] $name" . ($detail !== '' ? "  -> $detail" : '') . "\n";
    }
};
$col = static fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_COLUMN); })();
$val = static fn(string $sql, array $p = []) => (function () use ($pdo, $sql, $p) { $s = $pdo->prepare($sql); $s->execute($p); return $s->fetchColumn(); })();

echo "Database audit: $db\n\n== Structure\n";
$tables = $col("SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' ORDER BY table_name", [$db]);
$ok(count($tables) . ' tables found', count($tables) > 20);
$notInno = $col("SELECT table_name FROM information_schema.tables WHERE table_schema = ? AND table_type = 'BASE TABLE' AND engine <> 'InnoDB'", [$db]);
$ok('Every table is InnoDB (transactions and foreign keys)', !$notInno, implode(', ', $notInno));
$badCs = $col("SELECT DISTINCT table_name FROM information_schema.columns WHERE table_schema = ? AND character_set_name IS NOT NULL AND character_set_name <> 'utf8mb4'", [$db]);
$ok('Every text column uses utf8mb4', !$badCs, implode(', ', $badCs));
$noPk = $col("SELECT t.table_name FROM information_schema.tables t LEFT JOIN information_schema.table_constraints c ON c.table_schema = t.table_schema AND c.table_name = t.table_name AND c.constraint_type = 'PRIMARY KEY'
              WHERE t.table_schema = ? AND t.table_type = 'BASE TABLE' AND c.constraint_name IS NULL", [$db]);
$ok('Every table has a primary key', !$noPk, implode(', ', $noPk));
$ok('Migrations: all applied', (int) $val('SELECT COUNT(*) FROM migrations') === count(glob(dirname(__DIR__) . '/database/migrations/*.php')),
    $val('SELECT COUNT(*) FROM migrations') . ' of ' . count(glob(dirname(__DIR__) . '/database/migrations/*.php')));

// Foreign keys: columns that look like references but have no constraint
$fkCols = $col("SELECT CONCAT(table_name, '.', column_name) FROM information_schema.key_column_usage WHERE table_schema = ? AND referenced_table_name IS NOT NULL", [$db]);
$idCols = $col("SELECT CONCAT(table_name, '.', column_name) FROM information_schema.columns WHERE table_schema = ? AND column_name LIKE '%\\_id' ESCAPE '\\\\' AND column_name <> 'id'", [$db]);
$unconstrained = array_values(array_diff($idCols, $fkCols));
// polymorphic or external references are intentional: entity_id (audit), source_id (ledger), provider ids, session ids
$unconstrained = array_values(array_filter($unconstrained, static fn($c) => !preg_match('/\.(entity_id|source_id|account_id|national_id|provider_message_id|owner_id|client_id|subscription_id|api_user_id|party_id|reference_id|external_id|provider_id)$/', $c)));
$ok(count($fkCols) . ' foreign keys defined; "_id" columns without one: ' . (count($unconstrained) ?: 'none'), !$unconstrained, implode(', ', $unconstrained), true);

// FK columns without an index (InnoDB creates one automatically for the constraint, so this should be empty)
$noIdx = $col("SELECT CONCAT(k.table_name, '.', k.column_name) FROM information_schema.key_column_usage k
               LEFT JOIN information_schema.statistics s ON s.table_schema = k.table_schema AND s.table_name = k.table_name AND s.column_name = k.column_name AND s.seq_in_index = 1
               WHERE k.table_schema = ? AND k.referenced_table_name IS NOT NULL AND s.index_name IS NULL", [$db]);
$ok('Every foreign-key column is indexed', !$noIdx, implode(', ', $noIdx));

// Frequently filtered columns without a leading index (advice)
$hot = $col("SELECT CONCAT(c.table_name, '.', c.column_name) FROM information_schema.columns c
              LEFT JOIN information_schema.statistics s ON s.table_schema = c.table_schema AND s.table_name = c.table_name AND s.column_name = c.column_name
              WHERE c.table_schema = ? AND c.column_name IN ('status', 'created_at', 'recorded_at', 'requested_at', 'due_date', 'expires_at', 'locked_at', 'next_attempt_at') AND s.index_name IS NULL
              AND (SELECT table_rows FROM information_schema.tables t WHERE t.table_schema = c.table_schema AND t.table_name = c.table_name) > 500", [$db]);
$ok('Large tables: commonly filtered columns are indexed', !$hot, implode(', ', $hot), true);

// Money must be integer UGX; weights fixed-point
$float = $col("SELECT CONCAT(table_name, '.', column_name) FROM information_schema.columns WHERE table_schema = ? AND data_type IN ('float', 'double') ", [$db]);
$ok('No floating-point columns (money and weights are integers / fixed-point)', !$float, implode(', ', $float));
$moneyNotBig = $col("SELECT CONCAT(table_name, '.', column_name, ' (', data_type, ')') FROM information_schema.columns WHERE table_schema = ? AND column_name LIKE '%\\_ugx' ESCAPE '\\\\' AND data_type NOT IN ('bigint', 'int')", [$db]);
$ok('Every *_ugx money column is an integer type', !$moneyNotBig, implode(', ', $moneyNotBig));

echo "\n== Record consistency\n";
$ok('Stock: balances equal the sum of the movement ledger', \App\Models\StockBalance::mismatches() === [], json_encode(\App\Models\StockBalance::mismatches()));
$lg = \App\Services\FinanceService::verify();
$ok('Money: the financial ledger verifies (balances, double entries)', $lg === [], json_encode($lg));
$q = static fn(string $label, string $sql, bool $warnOnly = false) => $ok($label, (int) $val($sql) === 0, (string) $val($sql), $warnOnly);
$q('Approved collections all have a receipt', "SELECT COUNT(*) FROM collection_transactions c LEFT JOIN receipts r ON r.collection_id = c.id WHERE c.status = 'approved' AND r.id IS NULL");
$q('Approved collections all have a ledger entry', "SELECT COUNT(*) FROM collection_transactions c WHERE c.status = 'approved' AND NOT EXISTS (SELECT 1 FROM financial_ledger l WHERE l.source_type = 'collection' AND l.source_id = c.id)");
$q('Nobody approved their own collection (two-person rule)', "SELECT COUNT(*) FROM collection_transactions WHERE status IN ('approved', 'reversed') AND decided_by IS NOT NULL AND decided_by = recorded_by");
$q('Net weight = gross - tare on every collection', "SELECT COUNT(*) FROM collection_transactions WHERE net_weight_kg <> gross_weight_kg - tare_weight_kg");
$q('Collection value = net weight x price (rounded) on every collection', "SELECT COUNT(*) FROM collection_transactions WHERE ABS(total_value_ugx - ROUND(net_weight_kg * price_per_kg_ugx)) > 1");
$q('No negative stock on hand or reserved', 'SELECT COUNT(*) FROM inventory WHERE on_hand_kg < 0 OR reserved_kg < 0');
$q('Reserved stock never exceeds stock on hand', 'SELECT COUNT(*) FROM inventory WHERE reserved_kg > on_hand_kg');
$q('Every picker has a user account', 'SELECT COUNT(*) FROM pickers p LEFT JOIN users u ON u.id = p.user_id WHERE u.id IS NULL');
$q('Every user has a valid role', 'SELECT COUNT(*) FROM users u LEFT JOIN roles r ON r.id = u.role_id WHERE r.id IS NULL');
$q('No duplicate phone numbers', 'SELECT COUNT(*) FROM (SELECT phone_e164 FROM users WHERE phone_e164 IS NOT NULL GROUP BY phone_e164 HAVING COUNT(*) > 1) d');
$q('No duplicate email addresses', 'SELECT COUNT(*) FROM (SELECT email FROM users WHERE email IS NOT NULL GROUP BY email HAVING COUNT(*) > 1) d');
$q('Passwords are bcrypt/argon hashes only', "SELECT COUNT(*) FROM users WHERE password_hash IS NOT NULL AND password_hash NOT REGEXP '^\\\\$(2y|argon2id|argon2i)\\\\$'");
$q('Successful mobile-money payments carry a provider transaction reference', "SELECT COUNT(*) FROM payments WHERE status = 'successful' AND method = 'mobile_money' AND COALESCE(provider_reference, '') = ''", true);
$q('No payment stuck in "processing" for over a day', "SELECT COUNT(*) FROM payments WHERE status = 'processing' AND updated_at < UTC_TIMESTAMP() - INTERVAL 1 DAY", true);
$q('No SMS stuck in "sending" for over an hour', "SELECT COUNT(*) FROM sms_outbox WHERE status = 'sending' AND locked_at < UTC_TIMESTAMP() - INTERVAL 1 HOUR", true);

echo "\n== Size\n";
foreach ($pdo->query("SELECT table_name, table_rows, ROUND((data_length + index_length) / 1024) AS kb FROM information_schema.tables WHERE table_schema = " . $pdo->quote($db) . " AND table_type = 'BASE TABLE' ORDER BY (data_length + index_length) DESC LIMIT 6") as $r) {
    printf("  %-28s ~%6d rows  %6d KB\n", $r['table_name'], $r['table_rows'], $r['kb']);
}
echo "\n" . ($hard === 0 ? 'DATABASE OK' : "DATABASE PROBLEMS: $hard") . ($warn ? " ($warn advisory)" : '') . "\n";
exit($hard === 0 ? 0 : 1);
