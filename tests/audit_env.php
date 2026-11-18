<?php
declare(strict_types=1);

/**
 * Environment configuration audit.
 *   php tests/audit_env.php [base-url]
 * Checks the .env parser, the type handling, the priority order (defaults < local file < .env < real environment),
 * that .env.example is tracked while .env is ignored, that every setting in .env.example is understood by the loader,
 * and that /.env cannot be downloaded. Uses a temporary folder; changes nothing in the project.
 */

if (PHP_SAPI !== 'cli') {
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/_http.php';

use App\Core\Config;

$base = rtrim($argv[1] ?? 'http://localhost/PlastiLink', '/');
$basePath = (string) parse_url($base, PHP_URL_PATH);
$pass = 0;
$fail = 0;
$root = dirname(__DIR__);

// ---- parser
$v = Config::parseEnv("# comment\n\nAPP_ENV=production\nexport APP_URL=https://a.example\nDB_HOST = 'local host'\nDB_PASSWORD=\"p#ss w0rd\"\nAIRTEL_PUBLIC_KEY=\"-----BEGIN-----\\nABC\\n-----END-----\"\nAPP_DEBUG=false   # never true live\nthis is not a setting\nlower=ignored\n");
check('Parser: plain, export, quoted and commented values', $v['APP_ENV'] === 'production' && $v['APP_URL'] === 'https://a.example' && $v['DB_HOST'] === 'local host'
    && $v['DB_PASSWORD'] === 'p#ss w0rd' && $v['APP_DEBUG'] === 'false', json_encode($v));
check('Parser: \\n inside double quotes becomes a new line; junk and lowercase names are ignored', str_contains($v['AIRTEL_PUBLIC_KEY'], "\nABC\n") && !isset($v['lower']) && count($v) === 6, (string) count($v));

// ---- overrides: types and nesting
$o = Config::overrides(['APP_DEBUG' => 'false', 'DB_PORT' => '3307', 'DB_HOST' => 'db.internal', 'AT_SANDBOX' => 'no', 'MTN_ENABLED' => 'TRUE', 'BACKUP_KEY' => '', 'SESSION_LIFETIME' => 'abc', 'APP_ENV' => 'staging', 'NOT_MAPPED' => 'x', 'AT_API_KEY' => 'k']);
check('Overrides: booleans and integers are converted, nested keys are placed correctly',
    $o['app']['debug'] === false && $o['database']['port'] === 3307 && $o['database']['host'] === 'db.internal'
    && $o['app']['integrations']['sms']['africastalking']['sandbox'] === false && $o['app']['integrations']['momo']['mtn']['enabled'] === true
    && $o['app']['integrations']['sms']['africastalking']['api_key'] === 'k' && $o['app']['env'] === 'staging', json_encode($o));
check('Overrides: empty values, unusable values and unknown variables are ignored', !isset($o['app']['backup']) && !isset($o['app']['session']) && !isset($o['NOT_MAPPED']) && !array_key_exists('NOT_MAPPED', $o['app']));

// ---- priority order, using a throw-away config folder
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'plenv' . bin2hex(random_bytes(4));
mkdir($tmp . '/config', 0777, true);
file_put_contents($tmp . '/config/app.php', "<?php return ['env' => 'production', 'debug' => false, 'url' => 'https://default.example', 'finance' => ['provider' => 'manual']];");
file_put_contents($tmp . '/config/app.local.php', "<?php return ['debug' => true, 'url' => 'https://local-file.example'];");
file_put_contents($tmp . '/config/database.php', "<?php return ['host' => 'default-host', 'port' => 3306];");
file_put_contents($tmp . '/.env', "APP_URL=https://dotenv.example\nDB_HOST=dotenv-host\nFINANCE_PROVIDER=mtn_momo\n");
foreach (['APP_URL', 'DB_HOST', 'APP_DEBUG', 'FINANCE_PROVIDER'] as $k) {
    putenv($k);
}
Config::load($tmp . '/config');
check('Priority: a value in config/app.local.php beats the default', Config::get('app.debug') === true);
check('Priority: a value in .env beats the local file and the default', Config::get('app.url') === 'https://dotenv.example' && Config::get('database.host') === 'dotenv-host' && Config::get('app.finance.provider') === 'mtn_momo');
putenv('APP_URL=https://real-env.example');
putenv('APP_DEBUG=false');
Config::load($tmp . '/config');
check('Priority: a real environment variable beats .env and the local file', Config::get('app.url') === 'https://real-env.example' && Config::get('app.debug') === false);
putenv('APP_URL');
putenv('APP_DEBUG');
unlink($tmp . '/.env');
Config::load($tmp . '/config');
check('Without a .env the other layers work exactly as before', Config::get('app.url') === 'https://local-file.example' && Config::get('database.port') === 3306);
foreach (glob($tmp . '/config/*') as $f) { unlink($f); }
rmdir($tmp . '/config');
rmdir($tmp);

// ---- the template and git
$example = (string) file_get_contents($root . '/.env.example');
preg_match_all('/^#?\s*([A-Z][A-Z0-9_]*)=/m', $example, $m);
$inExample = array_unique($m[1]);
$unknown = array_diff($inExample, array_keys(Config::ENV_MAP));
$missing = array_diff(array_keys(Config::ENV_MAP), $inExample);
check('.env.example documents every setting the loader reads, and nothing it ignores', !$unknown && !$missing, 'unknown: ' . implode(',', $unknown) . ' missing: ' . implode(',', $missing));
check('.env.example holds no real secrets (every secret value is empty)', !preg_match('/^(DB_PASSWORD|BACKUP_KEY|WEBHOOK_TOKEN|AT_API_KEY|MTN_API_KEY|MTN_SUBSCRIPTION_KEY|AIRTEL_CLIENT_SECRET|AIRTEL_PIN|AIRTEL_PUBLIC_KEY)=.+$/m', $example));
$git = static function (string $path) use ($root): int {
    exec('git -C ' . escapeshellarg($root) . ' check-ignore -q ' . escapeshellarg($path) . ' 2>&1', $o, $code);
    return $code;
};
check('git ignores .env but tracks .env.example', $git('.env') === 0 && $git('.env.example') === 1);

// ---- the web server never serves it
$tmpEnv = $root . '/.env';
$created = false;
if (!is_file($tmpEnv)) {
    file_put_contents($tmpEnv, "# temporary audit file\n");
    $created = true;
}
$anon = newClient();
$st = req($anon, 'GET', '/.env')['status'];
$st2 = req($anon, 'GET', '/.env.example')['status'];
if ($created) {
    unlink($tmpEnv);
}
check('/.env cannot be downloaded (refused or not found)', in_array($st, [403, 404], true), (string) $st);
check('/.env.example cannot be downloaded either', in_array($st2, [403, 404], true), (string) $st2);

printf("\n%d passed, %d failed\n", $pass, $fail);
exit($fail === 0 ? 0 : 1);
