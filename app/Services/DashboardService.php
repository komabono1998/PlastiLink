<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Helpers\Dates;

/** Live figures for the dashboard charts and activity feed. Everything is read from the database at the moment the page opens. */
final class DashboardService
{
    private static function offset(): int
    {
        return (new \DateTimeZone((string) Config::get('app.timezone', 'Africa/Kampala')))->getOffset(new \DateTimeImmutable('now'));
    }

    /**
     * Approved net kilograms and number of collections for each of the last $days local days (days with nothing show 0).
     * @param int[]|null $hubScope null = all hubs
     * @return array{labels:list<string>, kg:list<float>, count:list<int>, totalKg:float, totalCount:int}
     */
    public static function collectionsTrend(int $days = 30, ?array $hubScope = null): array
    {
        $days = max(2, min(90, $days));
        $today = Dates::todayYmd();
        $start = (new \DateTimeImmutable($today))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $range = Dates::dayRangeUtc($start);
        $where = "status = 'approved' AND recorded_at >= ?";
        $args = [$range[0] ?? gmdate('Y-m-d H:i:s', strtotime("-$days days"))];
        if ($hubScope !== null) {
            $where .= $hubScope ? ' AND hub_id IN (' . implode(',', array_map('intval', $hubScope)) . ')' : ' AND 1 = 0';
        }
        $s = Database::connection()->prepare(
            "SELECT DATE(DATE_ADD(recorded_at, INTERVAL " . self::offset() . " SECOND)) AS d, COALESCE(SUM(net_weight_kg), 0) AS kg, COUNT(*) AS n
             FROM collection_transactions WHERE $where GROUP BY d"
        );
        $s->execute($args);
        $byDay = [];
        foreach ($s->fetchAll() as $r) {
            $byDay[$r['d']] = $r;
        }
        $out = ['labels' => [], 'kg' => [], 'count' => [], 'totalKg' => 0.0, 'totalCount' => 0];
        for ($i = 0; $i < $days; $i++) {
            $d = (new \DateTimeImmutable($start))->modify("+$i days");
            $key = $d->format('Y-m-d');
            $kg = round((float) ($byDay[$key]['kg'] ?? 0), 2);
            $n = (int) ($byDay[$key]['n'] ?? 0);
            $out['labels'][] = $d->format('j M');
            $out['kg'][] = $kg;
            $out['count'][] = $n;
            $out['totalKg'] += $kg;
            $out['totalCount'] += $n;
        }
        $out['totalKg'] = round($out['totalKg'], 2);
        return $out;
    }

    /**
     * Hubs ranked by approved net kilograms over the last $days days.
     * @param int[]|null $hubScope
     * @return array{labels:list<string>, kg:list<float>}
     */
    public static function topHubs(int $days = 30, int $limit = 5, ?array $hubScope = null): array
    {
        $range = Dates::dayRangeUtc((new \DateTimeImmutable(Dates::todayYmd()))->modify('-' . (max(1, $days) - 1) . ' days')->format('Y-m-d'));
        $where = "c.status = 'approved' AND c.recorded_at >= ?";
        if ($hubScope !== null) {
            $where .= $hubScope ? ' AND c.hub_id IN (' . implode(',', array_map('intval', $hubScope)) . ')' : ' AND 1 = 0';
        }
        $s = Database::connection()->prepare(
            "SELECT h.name, SUM(c.net_weight_kg) AS kg FROM collection_transactions c JOIN collection_hubs h ON h.id = c.hub_id
             WHERE $where GROUP BY h.id, h.name ORDER BY kg DESC LIMIT " . max(1, min(10, $limit))
        );
        $s->execute([$range[0] ?? gmdate('Y-m-d H:i:s', strtotime("-$days days"))]);
        $rows = $s->fetchAll();
        return ['labels' => array_column($rows, 'name'), 'kg' => array_map(static fn($r) => round((float) $r['kg'], 2), $rows)];
    }

    /** What each audit action links to and who may follow the link. */
    private const LINKS = [
        'collection' => ['/collections/', ['collections.view']], 'picker' => ['/pickers/', ['pickers.view']], 'hub' => ['/hubs/', ['hubs.view']],
        'order' => ['/orders/', ['orders.review', 'orders.manage']], 'user' => ['/users/', ['users.view']], 'invoice' => ['/invoices/', ['invoices.view']],
        'payment' => ['/payments/', ['payments.view']], 'recycler' => ['/recyclers/', ['recyclers.approve', 'recyclers.manage']],
    ];

    /**
     * Recent things people did in the system, in plain words. Sign-in noise is left out; details (which can hold personal data) are never shown.
     * @return list<array{who:string,text:string,when:string,href:?string}>
     */
    public static function activity(int $limit = 8): array
    {
        $s = Database::connection()->prepare(
            "SELECT a.action, a.entity_type, a.entity_id, a.created_at, u.full_name
             FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             WHERE a.action NOT LIKE 'auth.%' AND a.action NOT LIKE 'report.%'
             ORDER BY a.id DESC LIMIT " . max(1, min(30, $limit))
        );
        $s->execute();
        $perms = AuthService::permissions();
        $rows = [];
        foreach ($s->fetchAll() as $r) {
            $href = null;
            $link = self::LINKS[$r['entity_type'] ?? ''] ?? null;
            if ($link && $r['entity_id'] && array_intersect($link[1], $perms)) {
                $href = $link[0] . (int) $r['entity_id'];
            }
            $rows[] = [
                'who' => (string) ($r['full_name'] ?? 'System'),
                'text' => ucfirst(str_replace(['.', '_'], ' ', (string) $r['action'])),
                'when' => (string) $r['created_at'],
                'href' => $href,
            ];
        }
        return $rows;
    }
}
