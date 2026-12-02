<?php
declare(strict_types=1);

/**
 * Link, button and asset audit.
 *   php tests/audit_links.php [base-url]
 * Signs in as each of the six roles and follows every internal link it finds (breadth-first), checking that:
 *   - no page a user can reach from the screen answers 403, 404 or 5xx (a link shown to someone who cannot use it is a bug);
 *   - every form posts to a route that exists (an unauthenticated-token POST must be refused with 400/403, never 404/405/500);
 *   - every stylesheet, script and image the pages reference loads;
 *   - pages carry a title and one visible heading, and answer quickly.
 * Creates temporary data (phase11test.* / P11TEST) and removes it afterwards.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/_http.php';

use App\Core\Database;
use App\Models\Hub;
use App\Models\Neighbourhood;
use App\Models\Picker;
use App\Models\Price;
use App\Models\User;
use App\Services\CollectionService;
use App\Services\PickerService;
use App\Services\RecyclerService;

$base = rtrim($argv[1] ?? 'http://localhost/PlastiLink', '/');
$basePath = (string) parse_url($base, PHP_URL_PATH);
$pdo = Database::connection();
$PW = 'Phase11Test!pw';
$pass = 0;
$fail = 0;

$cleanup = function () use ($pdo): void {
    $ids = fn(string $sql): string => implode(',', array_map('intval', $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $hub = $ids("SELECT id FROM collection_hubs WHERE name LIKE 'P11TEST%'");
    $usr = $ids("SELECT id FROM users WHERE email LIKE 'phase11test.%' OR phone_e164 LIKE '+25670007%'");
    $col = $ids("SELECT id FROM collection_transactions WHERE hub_id IN ($hub) OR recorded_by IN ($usr)");
    $prc = $ids("SELECT id FROM price_lists WHERE hub_id IN ($hub) OR note LIKE 'P11TEST%'");
    $rec = $ids("SELECT id FROM recyclers WHERE user_id IN ($usr)");
    $nb = $ids("SELECT id FROM neighbourhoods WHERE name LIKE 'P11TEST%'");
    $pdo->exec("DELETE FROM audit_logs WHERE user_id IN ($usr) OR (entity_type = 'collection' AND entity_id IN ($col)) OR (entity_type = 'price' AND entity_id IN ($prc))
                OR (entity_type IN ('user', 'picker') AND entity_id IN ($usr)) OR (entity_type = 'hub' AND entity_id IN ($hub)) OR (entity_type = 'neighbourhood' AND entity_id IN ($nb)) OR (entity_type = 'recycler' AND entity_id IN ($rec))");
    $pdo->exec("DELETE FROM financial_ledger WHERE source_type = 'collection' AND source_id IN ($col)");
    $pdo->exec("DELETE FROM stock_movements WHERE hub_id IN ($hub)");
    $pdo->exec("DELETE FROM inventory WHERE hub_id IN ($hub)");
    $pdo->exec("DELETE FROM receipts WHERE collection_id IN ($col)");
    $pdo->exec("DELETE FROM weighing_records WHERE collection_id IN ($col)");
    $pdo->exec("DELETE FROM collection_transactions WHERE id IN ($col)");
    $pdo->exec("DELETE FROM price_lists WHERE id IN ($prc)");
    $pdo->exec("DELETE FROM pickers WHERE user_id IN ($usr)");
    $pdo->exec("DELETE FROM recyclers WHERE id IN ($rec)");
    $pdo->exec("DELETE FROM collection_hubs WHERE id IN ($hub)");
    $pdo->exec("DELETE FROM neighbourhoods WHERE id IN ($nb)");
    $pdo->exec("DELETE FROM password_resets WHERE user_id IN ($usr)");
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%phase11test%' OR identifier LIKE '%700070%'");
    $pdo->exec("DELETE FROM users WHERE id IN ($usr)");
    $pdo->exec('DELETE FROM sms_outbox WHERE user_id IS NULL');
};
$cleanup();

// ---------------------------------------------------------------- one account per role, with a little data to click through
$ids = [];
foreach (['super_admin' => 'sa', 'project_manager' => 'pm', 'hub_manager' => 'hm', 'hub_operator' => 'ho'] as $role => $k) {
    $ids[$k] = User::create(['role' => $role, 'full_name' => "P11 $k", 'email' => "phase11test.$k@example.test", 'password' => $PW, 'status' => 'active']);
}
$nbId = Neighbourhood::create('P11TEST Area');
$catId = (int) $pdo->query("SELECT id FROM plastic_categories WHERE code = 'PET'")->fetchColumn();
$hub = Hub::create(['name' => 'P11TEST Hub', 'neighbourhood_id' => $nbId, 'address_note' => null, 'latitude' => null, 'longitude' => null, 'status' => 'active']);
Hub::assign($hub, $ids['hm'], 'manager');
Hub::assign($hub, $ids['ho'], 'operator');
Price::create($catId, $hub, 1000, 'P11TEST price', $ids['sa']);
$U = fn(string $k) => User::findById($ids[$k]);
$sa = $U('sa');
$r = PickerService::registerByStaff(['full_name' => 'P11 Picker', 'phone' => '0700070101', 'neighbourhood_id' => $nbId, 'preferred_hub_id' => $hub, 'national_id' => 'NIN070101ZZ', 'consent' => '1', 'age_confirmed' => '1'], $sa);
$picker = Picker::find((int) $r['id']);
User::updatePassword((int) $picker['user_id'], $PW);
$rr = RecyclerService::registerByStaff(['business_name' => 'P11TEST Recycling', 'contact_person' => 'P11 Rec', 'email' => 'phase11test.r1@example.test', 'phone' => '0700070201', 'address' => 'Gulu', 'consent' => '1', 'age_confirmed' => '1'], $sa);
User::updatePassword((int) \App\Models\Recycler::find((int) $rr['id'])['user_id'], $PW);
$rec = CollectionService::record(['token' => bin2hex(random_bytes(16)), 'picker_id' => (int) $r['id'], 'hub_id' => $hub, 'plastic_category_id' => $catId, 'gross_weight_kg' => '20', 'tare_weight_kg' => '', 'notes' => ''], $U('ho'));
CollectionService::approve((int) $rec['id'], $U('hm'));

$accounts = [
    'Super Administrator' => 'phase11test.sa@example.test', 'Project Manager' => 'phase11test.pm@example.test',
    'Hub Manager' => 'phase11test.hm@example.test', 'Hub Operator' => 'phase11test.ho@example.test',
    'Waste Picker' => '0700070101', 'Recycler' => 'phase11test.r1@example.test',
];

/** Normalise an href to an internal path (without the base path), or null if it is external / not navigable. */
$internal = function (string $href) use ($basePath): ?string {
    $href = trim(html_entity_decode($href, ENT_QUOTES));
    if ($href === '' || $href[0] === '#' || preg_match('#^(mailto:|tel:|javascript:|data:|plastilink-retry:)#i', $href)) {
        return null;
    }
    if (preg_match('#^https?://#i', $href)) {
        return null; // external
    }
    $path = parse_url($href, PHP_URL_PATH) ?? '';
    $query = parse_url($href, PHP_URL_QUERY);
    if ($basePath !== '' && str_starts_with($path, $basePath)) {
        $path = substr($path, strlen($basePath));
    } elseif ($basePath !== '' && $path !== '' && $path[0] === '/') {
        return null; // outside the app
    }
    $path = $path === '' ? '/' : $path;
    return $path . ($query ? '?' . $query : '');
};

$totalPages = 0;
$slowPages = [];
$assetsChecked = [];
foreach ($accounts as $label => $ident) {
    $c = newClient();
    $lr = login($c, $ident, $PW);
    check("$label signs in", $lr['status'] === 303 && loc($lr) !== '/login');
    $queue = [loc($lr) ?: '/dashboard'];
    $seen = [];
    $broken = [];
    $formBroken = [];
    $assetBroken = [];
    $noHeading = [];
    $pages = 0;
    while ($queue && $pages < 220) {
        $path = array_shift($queue);
        $key = preg_replace('#[?&]page=\d+#', '', $path);
        if (isset($seen[$key]) || preg_match('#^/(logout|health)#', $path)) {
            continue;
        }
        $seen[$key] = true;
        $t0 = microtime(true);
        $resp = req($c, 'GET', $path);
        $ms = (microtime(true) - $t0) * 1000;
        $pages++;
        $totalPages++;
        if ($resp['status'] >= 300 && $resp['status'] < 400) {
            $to = loc($resp);
            if ($to !== '' && !isset($seen[$to]) && !str_starts_with($to, '/login')) {
                $queue[] = $to;
            }
            continue;
        }
        if ($resp['status'] !== 200) {
            $broken[] = "$path -> {$resp['status']}";
            continue;
        }
        if ($ms > 1500) {
            $slowPages[] = sprintf('%s %s (%d ms)', $label, $path, $ms);
        }
        $html = $resp['body'];
        if (!str_contains($resp['headers'], 'application/json') && str_contains($html, '<html')) {
            if (!preg_match('#<title>[^<]{3,}</title>#', $html) || !preg_match('#<h1[ >]#', $html)) {
                $noHeading[] = $path;
            }
            // links
            preg_match_all('#<a\s[^>]*href="([^"]*)"#i', $html, $m);
            foreach ($m[1] as $href) {
                $p = $internal($href);
                if ($p !== null && !isset($seen[preg_replace('#[?&]page=\d+#', '', $p)])) {
                    $queue[] = $p;
                }
            }
            // forms: a POST with no CSRF token must be refused (400/403), proving the route exists
            preg_match_all('#<form\s[^>]*method="post"[^>]*action="([^"]*)"|<form\s[^>]*action="([^"]*)"[^>]*method="post"#i', $html, $fm, PREG_SET_ORDER);
            foreach ($fm as $f) {
                $act = $internal($f[1] !== '' ? $f[1] : ($f[2] ?? ''));
                if ($act === null) {
                    continue;
                }
                $fk = 'POST ' . preg_replace('#\d+#', 'N', parse_url($act, PHP_URL_PATH));
                if (isset($seen[$fk])) {
                    continue;
                }
                $seen[$fk] = true;
                $pr = req($c, 'POST', $act, []);
                if (!in_array($pr['status'], [400, 403], true)) {
                    $formBroken[] = "$act on $path -> {$pr['status']}";
                }
            }
            // assets
            preg_match_all('#(?:<link[^>]*href|<script[^>]*src|<img[^>]*src)="([^"]+)"#i', $html, $am);
            foreach ($am[1] as $a) {
                $ap = $internal($a);
                $ak = $ap === null ? '' : parse_url($ap, PHP_URL_PATH);
                if ($ap === null || isset($assetsChecked[$ak])) {
                    continue;
                }
                $assetsChecked[$ak] = true;
                $ar = req($c, 'GET', $ap);
                if ($ar['status'] !== 200) {
                    $assetBroken[] = "$ak -> {$ar['status']}";
                }
            }
        }
    }
    check("$label: $pages pages followed, no link leads to a 403, 404 or server error", !$broken, implode('; ', array_slice($broken, 0, 6)));
    check("$label: every form posts to an existing, protected route", !$formBroken, implode('; ', array_slice($formBroken, 0, 6)));
    check("$label: every page has a title and a heading", !$noHeading, implode(', ', array_slice($noHeading, 0, 6)));
    // Notification bell feed: staff get a consistent JSON summary, pickers and recyclers are refused
    $nr = req($c, 'GET', '/notifications');
    if (in_array($label, ['Waste Picker', 'Recycler', 'Hub Operator'], true)) {   // roles with nothing to approve: no bell, feed refused
        check("$label: the notification feed is refused (nothing for them to approve)", $nr['status'] === 403, (string) $nr['status']);
    } else {
        $nj = json_decode($nr['body'], true);
        $sum = is_array($nj) ? array_sum(array_column($nj['items'] ?? [], 'n')) : -1;
        check("$label: the notification feed is valid JSON and its total equals the sum of its items",
            $nr['status'] === 200 && is_array($nj) && ($nj['total'] ?? -2) === $sum && !array_filter($nj['items'], static fn($i) => !str_starts_with((string) $i['href'], $basePath . '/')), (string) $nr['status'] . ' ' . substr($nr['body'], 0, 120));
        $notifyTotals[$label] = $sum;
    }
    $allAssetBroken = array_merge($allAssetBroken ?? [], $assetBroken);
}
check('A Hub Manager is never told about more waiting items than the Super Administrator (hub scoping)', ($notifyTotals['Hub Manager'] ?? 0) <= ($notifyTotals['Super Administrator'] ?? 0), json_encode($notifyTotals ?? []));
check('Every stylesheet, script and image referenced by any page loads (' . count($assetsChecked) . ' distinct files)', empty($allAssetBroken), implode('; ', array_slice($allAssetBroken ?? [], 0, 6)));
check("No page took longer than 1.5 s ($totalPages pages crawled)", !$slowPages, implode('; ', array_slice($slowPages, 0, 5)));

$cleanup();
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
