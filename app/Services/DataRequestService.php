<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Request;
use App\Helpers\Phone;
use App\Helpers\Validator;
use App\Models\AuditLog;
use App\Models\DataRequest;

/**
 * Requests to see, correct or delete personal data. Anyone can send one; nothing is shown or changed automatically.
 * The Super Administrator confirms who the person is (by calling the phone number on their account) before acting.
 */
final class DataRequestService
{
    private const MAX_PER_HOUR = 3;

    /** @return array{errors:array<string,string>, reference?:string} */
    public static function submit(array $in): array
    {
        $ip = Request::ip();
        if (DataRequest::recentFrom($ip) >= self::MAX_PER_HOUR) {
            return ['errors' => ['_' => 'Too many requests from this connection. Please try again later or ask at a collection hub.']];
        }
        $errors = Validator::validate($in, [
            'request_type' => ['Request', 'required|in:access,correct,delete'],
            'full_name'    => ['Full name', 'required|max:150'],
            'phone'        => ['Phone number', 'required|phone'],
            'email'        => ['Email', 'max:150'],
            'details'      => ['Details', 'max:1000'],
        ]);
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && !isset($errors['email']) && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address, or leave it empty.';
        }
        if ($errors) {
            return ['errors' => $errors];
        }
        $reference = DataRequest::create([
            'request_type' => $in['request_type'], 'full_name' => trim((string) $in['full_name']),
            'phone_e164' => (string) Phone::normalize((string) $in['phone']), 'email' => $email === '' ? null : $email,
            'details' => trim((string) ($in['details'] ?? '')) ?: null, 'ip_address' => $ip,
        ]);
        AuditLog::write('data_request.received', null, 'data_request', null, ['reference' => $reference, 'type' => $in['request_type']]);
        return ['errors' => [], 'reference' => $reference];
    }

    /** Record what was done. Closing a request needs a note saying what was done or why it was refused. @return string|null error */
    public static function update(int $id, string $status, string $note, array $actor): ?string
    {
        $row = DataRequest::find($id);
        if (!$row) {
            return 'Request not found.';
        }
        if (!isset(DataRequest::STATUSES[$status]) || $status === 'new') {
            return 'Choose a status.';
        }
        $note = mb_substr(trim($note), 0, 1000);
        if (in_array($status, ['completed', 'refused'], true) && mb_strlen($note) < 5) {
            return 'Write a short note saying what you did, or why the request was refused.';
        }
        DataRequest::setStatus($id, $status, $note === '' ? null : $note, (int) $actor['id']);
        AuditLog::write('data_request.' . $status, (int) $actor['id'], 'data_request', $id, ['reference' => $row['reference']]);
        return null;
    }
}
