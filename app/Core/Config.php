<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Loads config/*.php, then config/<name>.local.php, then environment variables.
 *
 * Priority, lowest to highest:  config/app.php (safe defaults)  <  config/*.local.php  <  .env file  <  real environment variables.
 * Secrets belong in .env (outside git) or in the server's environment, never in config/app.php.
 * Only the variables listed in ENV_MAP are read, so an unrelated environment variable can never change the application.
 */
final class Config
{
    /** @var array<string, array<string, mixed>> */
    private static array $items = [];

    /**
     * Environment variable => [config key, type]. Types: string, int, bool.
     * An empty value means "not set" (the default or local file wins).
     */
    public const ENV_MAP = [
        'APP_ENV'               => ['app.env', 'string'],
        'APP_DEBUG'             => ['app.debug', 'bool'],
        'APP_URL'               => ['app.url', 'string'],
        'APP_TIMEZONE'          => ['app.timezone', 'string'],
        'DB_HOST'               => ['database.host', 'string'],
        'DB_PORT'               => ['database.port', 'int'],
        'DB_DATABASE'           => ['database.database', 'string'],
        'DB_USERNAME'           => ['database.username', 'string'],
        'DB_PASSWORD'           => ['database.password', 'string'],
        'SESSION_SAVE_PATH'     => ['app.session.save_path', 'string'],
        'SESSION_LIFETIME'      => ['app.session.lifetime', 'int'],
        'SECURITY_CSP'          => ['app.security.csp', 'string'],
        'SECURITY_HSTS'         => ['app.security.hsts', 'bool'],
        'BACKUP_KEY'            => ['app.backup.key', 'string'],
        'BACKUP_DIR'            => ['app.backup.directory', 'string'],
        'FINANCE_PROVIDER'      => ['app.finance.provider', 'string'],
        'WEBHOOK_TOKEN'         => ['app.integrations.webhook_token', 'string'],
        'SMS_DRIVER'            => ['app.integrations.sms.driver', 'string'],
        'AT_USERNAME'           => ['app.integrations.sms.africastalking.username', 'string'],
        'AT_API_KEY'            => ['app.integrations.sms.africastalking.api_key', 'string'],
        'AT_SENDER_ID'          => ['app.integrations.sms.africastalking.sender_id', 'string'],
        'AT_SANDBOX'            => ['app.integrations.sms.africastalking.sandbox', 'bool'],
        'USSD_ENABLED'          => ['app.integrations.ussd.enabled', 'bool'],
        'MTN_ENABLED'           => ['app.integrations.momo.mtn.enabled', 'bool'],
        'MTN_BASE_URL'          => ['app.integrations.momo.mtn.base_url', 'string'],
        'MTN_ENVIRONMENT'       => ['app.integrations.momo.mtn.environment', 'string'],
        'MTN_CURRENCY'          => ['app.integrations.momo.mtn.currency', 'string'],
        'MTN_SUBSCRIPTION_KEY'  => ['app.integrations.momo.mtn.subscription_key', 'string'],
        'MTN_API_USER'          => ['app.integrations.momo.mtn.api_user', 'string'],
        'MTN_API_KEY'           => ['app.integrations.momo.mtn.api_key', 'string'],
        'MTN_CALLBACK_URL'      => ['app.integrations.momo.mtn.callback_url', 'string'],
        'AIRTEL_ENABLED'        => ['app.integrations.momo.airtel.enabled', 'bool'],
        'AIRTEL_BASE_URL'       => ['app.integrations.momo.airtel.base_url', 'string'],
        'AIRTEL_COUNTRY'        => ['app.integrations.momo.airtel.country', 'string'],
        'AIRTEL_CURRENCY'       => ['app.integrations.momo.airtel.currency', 'string'],
        'AIRTEL_CLIENT_ID'      => ['app.integrations.momo.airtel.client_id', 'string'],
        'AIRTEL_CLIENT_SECRET'  => ['app.integrations.momo.airtel.client_secret', 'string'],
        'AIRTEL_PIN'            => ['app.integrations.momo.airtel.pin', 'string'],
        'AIRTEL_PUBLIC_KEY'     => ['app.integrations.momo.airtel.public_key', 'string'],
        'AIRTEL_CALLBACK_URL'   => ['app.integrations.momo.airtel.callback_url', 'string'],
        'MAP_TILE_URL'          => ['app.integrations.maps.tile_url', 'string'],
        'CONTACT_NAME'          => ['app.contact.name', 'string'],
        'CONTACT_PHONE'         => ['app.contact.phone', 'string'],
        'CONTACT_WHATSAPP'      => ['app.contact.whatsapp', 'string'],
        'CONTACT_EMAIL'         => ['app.contact.email', 'string'],
        'CONTACT_ADDRESS'       => ['app.contact.address', 'string'],
        'CONTACT_HOURS'         => ['app.contact.hours', 'string'],
    ];

    public static function load(string $dir): void
    {
        $env = self::environment(dirname($dir));
        foreach (['app', 'database'] as $name) {
            $base = is_file("$dir/$name.php") ? require "$dir/$name.php" : [];
            $local = is_file("$dir/$name.local.php") ? require "$dir/$name.local.php" : [];
            self::$items[$name] = array_replace_recursive($base, $local, $env[$name] ?? []);
        }
    }

    /** Overrides from <root>/.env and from the real environment (the environment wins). */
    private static function environment(string $root): array
    {
        $vars = [];
        $file = $root . '/.env';
        if (is_file($file) && is_readable($file)) {
            $vars = self::parseEnv((string) file_get_contents($file));
        }
        foreach (array_keys(self::ENV_MAP) as $key) {
            $v = getenv($key);
            if ($v === false && isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
                $v = $_SERVER[$key];
            }
            if ($v !== false && $v !== null) {
                $vars[$key] = (string) $v;
            }
        }
        return self::overrides($vars);
    }

    /**
     * Parse the text of a .env file: KEY=value lines, "#" comments, optional "export ", single or double quotes.
     * Inside double quotes \n becomes a new line (for PEM keys). No variable expansion, nothing is ever executed.
     * @return array<string,string>
     */
    public static function parseEnv(string $text): array
    {
        $vars = [];
        foreach (preg_split('/\R/', $text) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (str_starts_with($line, 'export ')) {
                $line = ltrim(substr($line, 7));
            }
            if (!preg_match('/^([A-Z][A-Z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
                continue;
            }
            $value = $m[2];
            if (strlen($value) >= 2 && $value[0] === '"' && str_ends_with($value, '"')) {
                $value = str_replace('\\n', "\n", substr($value, 1, -1));
            } elseif (strlen($value) >= 2 && $value[0] === "'" && str_ends_with($value, "'")) {
                $value = substr($value, 1, -1);
            } else {
                $value = trim(preg_replace('/\s+#.*$/', '', $value));   // trailing comment on an unquoted value
            }
            $vars[$m[1]] = $value;
        }
        return $vars;
    }

    /**
     * Turn environment values into nested config overrides: ['app' => ['debug' => false, ...], 'database' => [...]].
     * @param array<string,string> $vars
     * @return array<string, array<string,mixed>>
     */
    public static function overrides(array $vars): array
    {
        $out = [];
        foreach (self::ENV_MAP as $key => [$path, $type]) {
            if (!array_key_exists($key, $vars) || $vars[$key] === '') {
                continue;
            }
            $value = match ($type) {
                'bool' => filter_var($vars[$key], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
                'int'  => filter_var($vars[$key], FILTER_VALIDATE_INT, FILTER_NULL_ON_FAILURE),
                default => $vars[$key],
            };
            if ($value === null) {
                continue;   // an unusable value is ignored rather than breaking the application
            }
            $ref = &$out;
            foreach (explode('.', $path) as $segment) {
                $ref = &$ref[$segment];
            }
            $ref = $value;
            unset($ref);
        }
        return $out;
    }

    /** Dot notation: Config::get('app.session.name'). */
    public static function get(string $key, mixed $default = null): mixed
    {
        $value = self::$items;
        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    /** Test helper. */
    public static function set(string $key, mixed $value): void
    {
        $parts = explode('.', $key);
        $ref = &self::$items;
        foreach ($parts as $p) {
            $ref = &$ref[$p];
        }
        $ref = $value;
    }
}
