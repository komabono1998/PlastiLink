<?php
declare(strict_types=1);

/**
 * Phone app layout: the bottom menu per role, the home-screen quick actions and the Android shell settings.
 *   php tests/phase14_phone_app.php [base-url]
 * Creates temporary accounts ("P14TEST ...") and removes them afterwards.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/_http.php';

use App\Core\Database;
use App\Helpers\PhoneMenu;
use App\Models\User;

$base = rtrim($argv[1] ?? 'http://localhost/PlastiLink', '/');
$basePath = (string) parse_url($base, PHP_URL_PATH);
$pdo = Database::connection();
$pass = 0;
$fail = 0;

$cleanup = function () use ($pdo): void {
    $usr = implode(',', array_map('intval', $pdo->query("SELECT id FROM users WHERE email LIKE 'phase14test.%'")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $pdo->exec("DELETE FROM audit_logs WHERE user_id IN ($usr) OR (entity_type = 'user' AND entity_id IN ($usr))");
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%phase14test%'");
    $pdo->exec("DELETE FROM users WHERE id IN ($usr)");
};
$cleanup();

// ---- which items each role gets
$item = static fn(string $path, bool $active = false) => ['href' => url($path), 'icon' => 'x', 'label' => $path, 'active' => $active];
$labels = static fn(array $m) => implode(',', array_column($m, 'label'));
$pickerNav = [$item('/picker'), $item('/collections'), $item('/earnings'), $item('/payouts'), $item('/account/password')];
check('Waste picker: Home, Collections, Earnings, Payouts', $labels(PhoneMenu::build($pickerNav, 'waste_picker', false, '/picker')) === 'Home,Collections,Earnings,Payouts');
$hubNav = [$item('/hub'), $item('/approvals'), $item('/pickers'), $item('/collections', true)];
$hub = PhoneMenu::build($hubNav, 'hub_operator', true, '/collections/new');
check('Hub staff: Home, Collections, a main Record button, Pickers', $labels($hub) === 'Home,Collections,Record,Pickers' && $hub[2]['main'] && $hub[2]['href'] === url('/collections/new'));
check('On the Record screen only Record is highlighted', array_column($hub, 'active') === [false, false, true, false]);
check('No Record button without permission to record', $labels(PhoneMenu::build($hubNav, 'hub_manager', false, '/hub')) === 'Home,Collections,Pickers');
check('The menu never adds a page the sidebar does not offer', $labels(PhoneMenu::build([$item('/picker')], 'waste_picker', false, '/picker')) === 'Home');

// ---- signed-in screens
$pw = 'Phase14Test!pw';
$cl = [];
foreach (['pk' => 'waste_picker', 'ho' => 'hub_operator'] as $k => $role) {
    User::create(['role' => $role, 'full_name' => "P14TEST $k", 'email' => "phase14test.$k@example.test", 'password' => $pw, 'status' => 'active']);
    $cl[$k] = newClient();
    login($cl[$k], "phase14test.$k@example.test", $pw);
}
$pk = req($cl['pk'], 'GET', '/picker')['body'];
check('Picker home has the quick actions', str_contains($pk, 'action-tiles') && str_contains($pk, 'Get paid') && str_contains($pk, 'Find a hub'));
check('Picker has no Record button', !str_contains($pk, 'bn-main'));
$ho = req($cl['ho'], 'GET', '/hub')['body'];
check('Hub home has the quick actions and the Record button', str_contains($ho, 'action-tiles') && str_contains($ho, 'Record a collection') && str_contains($ho, 'bn-main'));
check('Hub home no longer says reports are coming later', !str_contains($ho, 'Coming in later phases'));

// ---- Android shell
$root = dirname(__DIR__);
$java = (string) file_get_contents("$root/android/src/org/plastilink/app/MainActivity.java");
$script = (string) file_get_contents("$root/public/assets/js/app.js");
check('Receipts print inside the app (website and app agree on the print address)', str_contains($script, "'plastilink-print:page'") && str_contains($java, '"plastilink-print"') && str_contains($script, 'PlastiLinkApp/'));
check('The app gives the location only to its own site', preg_match('/if \(!sameApp\(Uri\.parse\(origin\)\)\) \{\s*callback\.invoke\(origin, false, false\)/', $java) === 1);
check('The app is built for the live HTTPS site by default', str_contains((string) file_get_contents("$root/android/build.ps1"), "\$ServerUrl = 'https://plastilink.org/'"));

// ---- download button on the home page
$apkFile = "$root/public/downloads/plastilink.apk";
$home = req(newClient(), 'GET', '/')['body'];
if (is_file($apkFile)) {
    check('The home page offers the app download', str_contains($home, 'id="get-app"') && str_contains($home, 'downloads/plastilink.apk?v='));
    $dl = req(newClient(), 'GET', '/downloads/plastilink.apk');
    check('The file downloads and is the one on disk', $dl['status'] === 200 && hash('sha256', $dl['body']) === hash_file('sha256', $apkFile), (string) $dl['status']);
} else {
    check('Without the file there is no download button', !str_contains($home, 'id="get-app"'));
}
check('The button is hidden inside the app', preg_match('/is_file\(\$file\) && !str_contains\(Request::userAgent\(\), \'PlastiLinkApp\/\'\)/', (string) file_get_contents("$root/app/Controllers/HomeController.php")) === 1);

$cleanup();
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
