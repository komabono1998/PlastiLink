<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Helpers\Phone;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\Setting;

/**
 * Public contact details shown on the About, Contact and policy pages.
 * A value saved on the admin screen wins over the CONTACT_* configuration, even when saved empty (that hides it).
 */
final class ContactService
{
    public const FIELDS = [
        'name'     => 'Contact person',
        'phone'    => 'Phone number',
        'whatsapp' => 'WhatsApp number',
        'email'    => 'Email',
        'address'  => 'Where to find us',
        'hours'    => 'Hours',
    ];

    /** Every field with its current value ('' when not set). @return array<string,string> */
    public static function values(): array
    {
        try {
            $saved = Setting::all();
        } catch (\Throwable) {
            $saved = []; // the information pages must still open if the database is unavailable
        }
        $config = (array) Config::get('app.contact', []);
        $out = [];
        foreach (self::FIELDS as $k => $_) {
            $out[$k] = trim((string) (array_key_exists("contact.$k", $saved) ? $saved["contact.$k"] : ($config[$k] ?? '')));
        }
        return $out;
    }

    /** Only the details that are filled in; empty ones are left out of the pages. @return array<string,string> */
    public static function published(): array
    {
        return array_filter(self::values(), static fn(string $v): bool => $v !== '');
    }

    /** @return array{errors:array<string,string>, changed?:list<string>} */
    public static function save(array $in, array $actor): array
    {
        if (($actor['role_slug'] ?? '') !== 'super_admin') {
            return ['errors' => ['_' => 'Only the Super Administrator can change the public contact details.']];
        }
        $clean = [];
        foreach (self::FIELDS as $k => $_) {
            $clean[$k] = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        }
        $errors = Validator::validate($clean, [
            'name'    => [self::FIELDS['name'], 'max:100'],
            'email'   => [self::FIELDS['email'], 'max:150'],
            'address' => [self::FIELDS['address'], 'max:200'],
            'hours'   => [self::FIELDS['hours'], 'max:120'],
        ]);
        foreach (['phone', 'whatsapp'] as $k) {
            if ($clean[$k] === '') {
                continue;
            }
            $n = Phone::normalize($clean[$k]);
            if ($n === null) {
                $errors[$k] = 'Enter a Ugandan number such as 0772 123456, or leave it empty.';
            } else {
                $clean[$k] = $n;
            }
        }
        if ($clean['email'] !== '' && !isset($errors['email']) && !filter_var($clean['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address, or leave it empty.';
        }
        if ($errors) {
            return ['errors' => $errors];
        }
        $old = self::values();
        $changed = array_values(array_filter(array_keys(self::FIELDS), static fn(string $k): bool => $clean[$k] !== $old[$k]));
        if ($changed) {
            Database::transaction(function () use ($clean, $changed, $actor): void {
                $stmt = Database::connection()->prepare(
                    "INSERT INTO system_settings (setting_key, setting_value, value_type, description, is_public)
                     VALUES (?, ?, 'string', ?, 1)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)"
                );
                foreach ($changed as $k) {
                    $stmt->execute(["contact.$k", $clean[$k], 'Public contact: ' . self::FIELDS[$k]]);
                }
                AuditLog::write('contact.changed', (int) $actor['id'], 'setting', null, ['fields' => $changed]);
            });
        }
        return ['errors' => [], 'changed' => $changed];
    }
}
