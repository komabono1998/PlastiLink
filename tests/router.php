<?php
declare(strict_types=1);

/**
 * Router script for PHP's built-in web server, mirroring public/.htaccess:
 * real files in public/ are served directly, dotfiles are refused, everything else goes to the front controller.
 *
 *   php -S localhost:8100 -t public tests/router.php
 *   PLASTILINK_TEST_URL=http://localhost:8100 php tests/run_all.php
 *
 * Development and testing only; it is not part of the deployment package. The built-in server handles one request at a time.
 */

$public = dirname(__DIR__) . '/public';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if (preg_match('#(^|/)\.#', $path) && !str_starts_with($path, '/.well-known/')) {
    http_response_code(403);   // like Apache: .htaccess, .env and other dotfiles are never served
    exit;
}
if ($path !== '/' && is_file($public . $path)) {
    return false;              // let the server send the static file
}

$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $public . '/index.php';
require $public . '/index.php';
