<?php
declare(strict_types=1);

/**
 * Landing-page "Find a hub" map tests.
 *   php tests/phase12_landing_map.php [base-url]
 * Checks what the public can see (active hubs with coordinates only, no private fields), that hub text cannot inject script,
 * that the headers allow location for our own pages only, and that the page and its map assets are wired up.
 * Creates temporary hubs ("P12TEST ...") and removes them afterwards.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/_http.php';

use App\Core\Database;
use App\Models\Hub;
use App\Models\Neighbourhood;

$base = rtrim($argv[1] ?? 'http://localhost/PlastiLink', '/');
$basePath = (string) parse_url($base, PHP_URL_PATH);
$pdo = Database::connection();
$pass = 0;
$fail = 0;
$XSS = '<script>alert(1)</script>"\'><img src=x onerror=alert(2)>';

$cleanup = function () use ($pdo): void {
    $hubs = implode(',', array_map('intval', $pdo->query("SELECT id FROM collection_hubs WHERE name LIKE 'P12TEST%'")->fetchAll(PDO::FETCH_COLUMN))) ?: '0';
    $pdo->exec("DELETE FROM audit_logs WHERE entity_type = 'hub' AND entity_id IN ($hubs)");
    $pdo->exec("DELETE FROM collection_hubs WHERE id IN ($hubs)");
    $pdo->exec("DELETE FROM neighbourhoods WHERE name LIKE 'P12TEST%'");
};
$cleanup();

$nb = Neighbourhood::create('P12TEST Area');
$mk = fn(string $name, string $status, ?string $lat, ?string $lng, ?string $note = null) => Hub::create(
    ['name' => $name, 'neighbourhood_id' => $nb, 'address_note' => $note, 'latitude' => $lat, 'longitude' => $lng, 'status' => $status]
);
$visible = $mk('P12TEST Visible Hub', 'active', '2.778000', '32.292000', 'Near the market ' . $XSS);
$inactive = $mk('P12TEST Inactive Hub', 'inactive', '2.770000', '32.300000');
$noCoords = $mk('P12TEST No Coordinates Hub', 'active', null, null);

// ---- what the public may see
$pub = Hub::publicLocations();
$names = array_column($pub, 'name');
check('Public hub list holds the active hub that has coordinates', in_array('P12TEST Visible Hub', $names, true));
check('Inactive hubs and hubs without coordinates are never published', !in_array('P12TEST Inactive Hub', $names, true) && !in_array('P12TEST No Coordinates Hub', $names, true));
check('Each public hub exposes only id, name, area, note and coordinates (no staff, stock, kilograms, money or status)',
    !array_filter($pub, static fn($h) => array_keys($h) !== ['id', 'name', 'area', 'note', 'hours', 'phone', 'lat', 'lng']));
check('Coordinates are numbers inside Uganda', !array_filter($pub, static fn($h) => !is_float($h['lat']) || !is_float($h['lng']) || $h['lat'] < -1.5 || $h['lat'] > 4.3 || $h['lng'] < 29.5 || $h['lng'] > 35.1));

// ---- the page
$anon = newClient();
$r = req($anon, 'GET', '/');
$body = $r['body'];
check('Home page loads and has the "Find a hub" section, header link and map wiring', $r['status'] === 200 && str_contains($body, 'id="hubs-map"') && str_contains($body, 'data-hub-map')
    && str_contains($body, '#hubs-map">Find a hub') && str_contains($body, 'data-map-load') && str_contains($body, 'data-track-start') && str_contains($body, 'data-track-stop'));
preg_match('/data-hubs="([^"]*)"/', $body, $m);
$json = json_decode(html_entity_decode($m[1] ?? '[]', ENT_QUOTES), true);
$jsonNames = is_array($json) ? array_column($json, 'name') : [];
check('The page carries the same public hubs as the model, as valid JSON', is_array($json) && in_array('P12TEST Visible Hub', $jsonNames, true)
    && !in_array('P12TEST Inactive Hub', $jsonNames, true) && !in_array('P12TEST No Coordinates Hub', $jsonNames, true));
$vis = is_array($json) ? array_values(array_filter($json, fn($h) => $h['name'] === 'P12TEST Visible Hub'))[0] ?? [] : [];
check('Hub text with script tags survives only as inert text (decoded back exactly, never as live markup)', ($vis['note'] ?? '') === 'Near the market ' . $XSS
    && !str_contains($body, '<script>alert(1)</script>') && !str_contains($body, '<img src=x onerror'));
check('The hub list shows the hub name escaped', str_contains($body, 'P12TEST Visible Hub') && str_contains($body, 'Near the market &lt;script&gt;'));
check('Map tile server and Leaflet files come from configuration and the bundled copy', str_contains($body, 'data-tile="https://tile.openstreetmap.org/') && str_contains($body, 'vendor/leaflet/leaflet.js')
    && req($anon, 'GET', '/assets/vendor/leaflet/leaflet.js')['status'] === 200 && req($anon, 'GET', '/assets/vendor/leaflet/leaflet.css')['status'] === 200);
check('The map does not load by itself: tiles are only requested after the visitor presses the button (no tile URL is used in a script or image tag)', !preg_match('#<(img|link|script)[^>]+tile\.openstreetmap#i', $body));
check('Privacy statement about the visitor\'s location is on the page', str_contains($body, 'Your location stays in your browser') && str_contains($body, 'does not receive or store it'));

// ---- headers
$h = $r['headers'];
check('Permissions-Policy allows location for our own pages only, and still blocks camera, microphone and payment', preg_match('/Permissions-Policy:[^\r\n]*geolocation=\(self\)/i', $h) === 1
    && !preg_match('/Permissions-Policy:[^\r\n]*geolocation=\(\)/i', $h) && preg_match('/Permissions-Policy:[^\r\n]*camera=\(\)[^\r\n]*/i', $h) === 1 && preg_match('/microphone=\(\)/i', $h) === 1);
preg_match("/Content-Security-Policy:[^\r\n]*?script-src ([^;]*)/i", $h, $csp);
check('The Content-Security-Policy is unchanged: own scripts only (no inline or eval), no outside connections', trim($csp[1] ?? '') === "'self'" && str_contains($h, "connect-src 'self'"), $csp[1] ?? 'no csp');

// ---- the location code never sends a position anywhere
$js = (string) file_get_contents(dirname(__DIR__) . '/public/assets/js/app.js');
$start = strpos($js, 'Landing page "Find a hub"');
$end = strpos($js, "var mapBtn = document.querySelector('[data-map-toggle]')");
$block = ($start !== false && $end !== false) ? substr($js, $start, $end - $start) : '';
check('The location code is in app.js, uses the browser Geolocation API and never calls fetch, XMLHttpRequest, sendBeacon or a form with the position', $block !== '' && str_contains($block, 'navigator.geolocation.watchPosition')
    && !preg_match('/\b(fetch|XMLHttpRequest|sendBeacon|localStorage|sessionStorage|document\.cookie)\b/', $block));

$cleanup();
printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
