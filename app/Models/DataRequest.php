<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class DataRequest
{
    public const TYPES = ['access' => 'See my data', 'correct' => 'Correct my data', 'delete' => 'Delete my data'];
    public const STATUSES = ['new' => 'New', 'in_progress' => 'In progress', 'completed' => 'Completed', 'refused' => 'Refused'];

    /** @return string the reference to give to the person */
    public static function create(array $d): string
    {
        $pdo = Database::connection();
        $pdo->prepare(
            'INSERT INTO data_requests (request_type, full_name, phone_e164, email, details, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
        )->execute([$d['request_type'], $d['full_name'], $d['phone_e164'], $d['email'], $d['details'], $d['ip_address']]);
        $id = (int) $pdo->lastInsertId();
        $reference = 'DR-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE data_requests SET reference = ? WHERE id = ?')->execute([$reference, $id]);
        return $reference;
    }

    /** Open requests first, then the most recent closed ones. */
    public static function list(int $limit = 200): array
    {
        return Database::connection()->query(
            "SELECT r.*, u.full_name AS handled_by_name FROM data_requests r LEFT JOIN users u ON u.id = r.handled_by
             ORDER BY (r.status IN ('new','in_progress')) DESC, r.id DESC LIMIT " . max(1, min(500, $limit))
        )->fetchAll();
    }

    public static function find(int $id): ?array
    {
        $s = Database::connection()->prepare('SELECT * FROM data_requests WHERE id = ?');
        $s->execute([$id]);
        return $s->fetch() ?: null;
    }

    public static function setStatus(int $id, string $status, ?string $note, int $by): void
    {
        Database::connection()->prepare(
            'UPDATE data_requests SET status = ?, admin_note = ?, handled_by = ?, handled_at = UTC_TIMESTAMP() WHERE id = ?'
        )->execute([$status, $note, $by, $id]);
    }

    public static function openCount(): int
    {
        return (int) Database::connection()->query("SELECT COUNT(*) FROM data_requests WHERE status IN ('new','in_progress')")->fetchColumn();
    }

    public static function recentFrom(string $ip): int
    {
        $s = Database::connection()->prepare('SELECT COUNT(*) FROM data_requests WHERE ip_address = ? AND created_at > UTC_TIMESTAMP() - INTERVAL 1 HOUR');
        $s->execute([$ip]);
        return (int) $s->fetchColumn();
    }
}
