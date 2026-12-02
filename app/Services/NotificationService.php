<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Collection;
use App\Models\Payment;
use App\Models\PaymentRequest;
use App\Models\Picker;
use App\Models\PurchaseOrder;
use App\Models\Recycler;
use App\Models\StockAdjustment;

/**
 * "Needs your attention": what is waiting for THIS person to act on, computed live from the database.
 * It respects the user's permissions and hub scope, so a Hub Manager only sees counts for their own hubs.
 * Used by the dashboard cards and by the notification bell, so both always agree.
 */
final class NotificationService
{
    /** @return list<array{n:int,icon:string,label:string,href:string,btn:string}> only items with something waiting */
    public static function items(array $user): array
    {
        $can = static fn(string ...$p): bool => (bool) array_intersect($p, AuthService::permissions());
        $scope = HubScope::forUser($user);   // null = every hub
        $items = [];
        $add = static function (bool $show, int $n, string $icon, string $one, string $many, string $href, string $btn) use (&$items): void {
            if ($show && $n > 0) {
                $items[] = ['n' => $n, 'icon' => $icon, 'label' => $n === 1 ? $one : $many, 'href' => $href, 'btn' => $btn];
            }
        };

        $registrations = ($can('pickers.manage') ? (int) (Picker::countByStatus($scope)['pending'] ?? 0) : 0)
            + ($can('recyclers.approve') ? (int) (Recycler::countByStatus()['pending'] ?? 0) : 0);
        $add($registrations > 0, $registrations, 'patch-check', 'registration waiting for approval', 'registrations waiting for approval', '/approvals', 'Review');

        $pending = $can('collections.approve') ? (int) (Collection::summary($scope, null)['pending'] ?? 0) : 0;
        $add($pending > 0, $pending, 'box-seam', 'collection waiting for approval', 'collections waiting for approval', '/collections?status=pending', 'Review');

        $toApprove = $can('payments.approve') ? PaymentRequest::pendingApprovalCount($scope) : 0;
        $add($toApprove > 0, $toApprove, 'cash-stack', 'payout request waiting for approval', 'payout requests waiting for approval', '/payouts?status=pending_approval', 'Review');

        $toPay = $can('payments.process') ? Payment::awaitingProcessCount($scope) : 0;
        $add($toPay > 0, $toPay, 'credit-card', 'approved payout ready to pay', 'approved payouts ready to pay', '/payments', 'Pay');

        $orders = $can('orders.review') ? (int) (PurchaseOrder::stats('seller', null, $scope)['awaiting'] ?? 0) : 0;
        $add($orders > 0, $orders, 'receipt-cutoff', 'purchase request waiting for a response', 'purchase requests waiting for a response', '/orders', 'Open');

        $adjust = $can('inventory.approve') ? StockAdjustment::pendingCount($scope) : 0;
        $add($adjust > 0, $adjust, 'clipboard-check', 'stock adjustment waiting for approval', 'stock adjustments waiting for approval', '/inventory/adjustments?status=pending', 'Review');

        $requests = ($user['role_slug'] ?? '') === 'super_admin' ? \App\Models\DataRequest::openCount() : 0;
        $add($requests > 0, $requests, 'shield-lock', 'personal-data request waiting', 'personal-data requests waiting', '/admin/data-requests', 'Open');

        return $items;
    }

    /** @param list<array{n:int}> $items */
    public static function total(array $items): int
    {
        return (int) array_sum(array_column($items, 'n'));
    }

    /** Permissions that make the bell worth showing at all. */
    public const BELL_PERMISSIONS = ['pickers.manage', 'recyclers.approve', 'collections.approve', 'payments.approve', 'payments.process', 'orders.review', 'inventory.approve'];
}
