<?php
declare(strict_types=1);

/**
 * Public information pages, the 18+ check, personal-data requests, public hub details and the admin contact screen.
 *   php tests/phase13_public_pages.php [base-url]
 * Creates temporary records ("P13TEST ...") and removes them afterwards.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/_http.php';

use App\Core\Database;
use App\Models\DataRequest;
use App\Models\Hub;
use App\Models\Neighbourhood;
use App\Models\User;
use App\Services\ContactService;
use App\Services\DataRequestService;
use App\Services\HubService;
use App\Services\PickerService;

$base = rtrim($argv[1] ?? 'http://localhost/PlastiLink', '/');
$basePath = (string) parse_url($base, PHP_URL_PATH);
$pdo = Database::connection();
$pass = 0;
$fail = 0;

$savedContact = $pdo->query("SELECT setting_key, setting_value, value_type, description, is_public FROM system_settings WHERE setting_key LIKE 'contact.%'")->fetchAll(PDO::FETCH_NUM);
$cleanup = function () use ($pdo, $savedContact): void {
    // the real contact details are put back exactly as they were
    $pdo->exec("DELETE FROM system_settings WHERE setting_key LIKE 'contact.%'");
    foreach ($savedContact as $row) {
        $pdo->prepare('INSERT INTO system_settings (setting_key, setting_value, value_type, description, is_public) VALUES (?, ?, ?, ?, ?)')->execute($row);
    }
    $usr = implode(',', array_map('intval', $pdo->query("SELECT id FROM users WHERE email LIKE 'phase13test.%'")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $pdo->exec("DELETE FROM audit_logs WHERE user_id IN ($usr) OR (entity_type = 'user' AND entity_id IN ($usr))");
    $pdo->exec("DELETE FROM login_attempts WHERE identifier LIKE '%phase13test%'");
    $pdo->exec("DELETE FROM users WHERE id IN ($usr)");
    $pdo->exec("DELETE FROM data_requests WHERE full_name LIKE 'P13TEST%'");
    $pdo->exec("DELETE FROM audit_logs WHERE action LIKE 'data_request.%' AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR");
    $hubs = implode(',', array_map('intval', $pdo->query("SELECT id FROM collection_hubs WHERE name LIKE 'P13TEST%'")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $pdo->exec("DELETE FROM audit_logs WHERE entity_type = 'hub' AND entity_id IN ($hubs)");
    $pdo->exec("DELETE FROM collection_hubs WHERE id IN ($hubs)");
    $pdo->exec("DELETE FROM neighbourhoods WHERE name LIKE 'P13TEST%'");
};
$cleanup();

// ---- public pages
$anon = newClient();
foreach (['/about' => 'About PlastiLink', '/contact' => 'Contact us', '/privacy' => 'Privacy and data use', '/terms' => 'Terms of use', '/data-request' => 'Your personal data'] as $path => $heading) {
    $r = req($anon, 'GET', $path);
    check("$path opens for a visitor", $r['status'] === 200 && str_contains($r['body'], $heading), (string) $r['status']);
}
$home = req($anon, 'GET', '/')['body'];
check('Footer links to About, Contact, Privacy, Terms and Your data', !array_filter(['/about', '/contact', '/privacy', '/terms', '/data-request'], static fn($p) => !str_contains($home, $p . '"')));
$reg = req($anon, 'GET', '/register')['body'];
check('Picker registration links the agreement and asks for the 18+ confirmation', str_contains($reg, '/privacy"') && str_contains($reg, 'name="age_confirmed"'));
check('Home page words the kilogram target as a yearly rate by month 12', str_contains($home, 'Goal by month 12') && !str_contains($home, '12-month goal'));

// ---- 18+ is enforced on the server, not only in the browser
$r = PickerService::registerPublic(['full_name' => 'P13TEST Minor', 'phone' => '0700013001', 'neighbourhood_id' => '1', 'password' => 'secret77', 'password_confirmation' => 'secret77', 'consent' => '1']);
check('A picker cannot register without confirming they are 18 or older', isset($r['errors']['age_confirmed']));

// ---- data requests
$page = req($anon, 'GET', '/data-request');
$noCsrf = req($anon, 'POST', '/data-request', ['request_type' => 'access', 'full_name' => 'P13TEST NoToken', 'phone' => '0700013002']);
check('A data request without the form token is refused', $noCsrf['status'] >= 400, (string) $noCsrf['status']);
$bad = DataRequestService::submit(['request_type' => 'everything', 'full_name' => '', 'phone' => 'abc', 'email' => 'no']);
check('Bad request type, name, phone and email are rejected', count(array_intersect(array_keys($bad['errors']), ['request_type', 'full_name', 'phone', 'email'])) === 4);
$ok = req($anon, 'POST', '/data-request', ['_csrf' => csrfFrom($page['body']), 'request_type' => 'delete', 'full_name' => 'P13TEST <script>alert(1)</script>', 'phone' => '0700013003', 'details' => 'P13 details']);
$after = follow($anon, $ok)['body'];
check('A valid request is saved and the visitor gets a reference number', preg_match('/DR-\d{6}/', $after) === 1);
$row = $pdo->query("SELECT * FROM data_requests WHERE full_name LIKE 'P13TEST%' ORDER BY id DESC LIMIT 1")->fetch();
check('The saved request is new, with a normalised phone number', $row && $row['status'] === 'new' && $row['phone_e164'] === '+256700013003');
$denied = req($anon, 'GET', '/admin/data-requests');
check('Visitors cannot open the data-request admin screen', $denied['status'] === 303 && loc($denied) === '/login' && !str_contains($denied['body'], 'P13TEST'));

$adminId = (int) $pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = 'super_admin' ORDER BY u.id LIMIT 1")->fetchColumn();
$admin = User::findById($adminId);
check('Closing a request needs a note', DataRequestService::update((int) $row['id'], 'completed', '', $admin) !== null);
check('A request can be completed with a note', DataRequestService::update((int) $row['id'], 'completed', 'P13 checked and done', $admin) === null && DataRequest::find((int) $row['id'])['status'] === 'completed');
DataRequestService::submit(['request_type' => 'access', 'full_name' => 'P13TEST Two', 'phone' => '0700013004']);
DataRequestService::submit(['request_type' => 'access', 'full_name' => 'P13TEST Three', 'phone' => '0700013005']);
DataRequestService::submit(['request_type' => 'access', 'full_name' => 'P13TEST Four', 'phone' => '0700013006']);
$limited = DataRequestService::submit(['request_type' => 'access', 'full_name' => 'P13TEST Five', 'phone' => '0700013007']);
check('Repeated requests from one connection are limited', isset($limited['errors']['_']));

// ---- public hub details
$nb = Neighbourhood::create('P13TEST Area');
$in = ['name' => 'P13TEST Hub', 'neighbourhood_id' => (string) $nb, 'status' => 'active', 'latitude' => '2.775', 'longitude' => '32.295', 'opening_hours' => 'Mon to Sat, 8am to 5pm', 'public_phone' => '0700013100'];
check('A bad public phone number is rejected', isset(HubService::save(null, ['public_phone' => '12'] + $in, $admin)['errors']['public_phone']));
$saved = HubService::save(null, $in, $admin);
$pub = array_values(array_filter(Hub::publicLocations(), static fn($h) => $h['name'] === 'P13TEST Hub'))[0] ?? [];
check('Opening hours and phone are saved and published for the hub', !$saved['errors'] && ($pub['hours'] ?? '') === 'Mon to Sat, 8am to 5pm' && ($pub['phone'] ?? '') === '+256700013100');
check('The home page shows them in the hub list', str_contains(req($anon, 'GET', '/')['body'], 'Mon to Sat, 8am to 5pm'));

// ---- contact details edited by the Super Administrator
$pw = 'Phase13Test!pw';
$cl = [];
foreach (['sa' => 'super_admin', 'pm' => 'project_manager'] as $k => $role) {
    User::create(['role' => $role, 'full_name' => "P13TEST $k", 'email' => "phase13test.$k@example.test", 'password' => $pw, 'status' => 'active']);
    $cl[$k] = newClient();
    login($cl[$k], "phase13test.$k@example.test", $pw);
}
$guest = req(newClient(), 'GET', '/admin/contact');
check('Visitors are sent to sign in from the contact settings', $guest['status'] === 303 && loc($guest) === '/login');
check('A Project Manager cannot open or save the contact settings', req($cl['pm'], 'GET', '/admin/contact')['status'] === 403
    && req($cl['pm'], 'POST', '/admin/contact', ['_csrf' => 'x', 'name' => 'P13TEST PM'])['status'] >= 400);
check('The service refuses a non-administrator too', isset(ContactService::save(['name' => 'P13TEST PM'], ['id' => 1, 'role_slug' => 'project_manager'])['errors']['_']));
$form = req($cl['sa'], 'GET', '/admin/contact');
check('The Super Administrator sees the form and the menu link', $form['status'] === 200 && str_contains($form['body'], 'name="whatsapp"') && str_contains($form['body'], 'Contact details'));
check('The form refuses a POST without its token', req($cl['sa'], 'POST', '/admin/contact', ['name' => 'P13TEST NoToken'])['status'] >= 400);
$in = ['name' => 'P13TEST <b>Desk</b>', 'phone' => '0700013200', 'whatsapp' => '', 'email' => 'desk@example.test', 'address' => 'P13TEST Road', 'hours' => 'P13TEST weekdays'];
$bad = req($cl['sa'], 'POST', '/admin/contact', ['_csrf' => csrfFrom($form['body']), 'phone' => '12', 'email' => 'nope'] + $in);
$badPage = follow($cl['sa'], $bad)['body'];
check('Bad phone and email are rejected, keeping what was typed', str_contains($badPage, 'Enter a Ugandan number') && str_contains($badPage, 'valid email') && str_contains($badPage, 'value="nope"'));
$saved = req($cl['sa'], 'POST', '/admin/contact', ['_csrf' => csrfFrom($badPage)] + $in);
check('Saving succeeds with a confirmation', str_contains(follow($cl['sa'], $saved)['body'], 'Contact details saved'));
$public = req(newClient(), 'GET', '/contact')['body'];
check('The Contact page shows the saved details, escaped and with the phone normalised', str_contains($public, 'P13TEST &lt;b&gt;Desk') && str_contains($public, '+256700013200') && str_contains($public, 'desk@example.test') && !str_contains($public, 'wa.me'));
ContactService::save(['name' => ''] + $in, ['id' => (int) $adminId, 'role_slug' => 'super_admin']);
check('Clearing a field hides it from the public page', !str_contains(req(newClient(), 'GET', '/contact')['body'], 'P13TEST &lt;b&gt;Desk'));
check('The change is in the audit trail', (int) $pdo->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'contact.changed' AND created_at > UTC_TIMESTAMP() - INTERVAL 5 MINUTE")->fetchColumn() >= 2);
$pdo->exec("DELETE FROM audit_logs WHERE action = 'contact.changed' AND created_at > UTC_TIMESTAMP() - INTERVAL 5 MINUTE");

$cleanup();
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
