<?php
declare(strict_types=1);

namespace App\Helpers;

/**
 * The bottom menu shown on phones: the few things each role does most, with short labels.
 * It only picks from the sidebar items the user may already open, so it can never add access.
 */
final class PhoneMenu
{
    /** role => list of [path, label, icon|null]. '@home' is the role's dashboard; '!' marks the main action. */
    private const MENUS = [
        'waste_picker' => [['@home', 'Home', 'house'], ['/collections', 'Collections', null], ['/earnings', 'Earnings', null], ['/payouts', 'Payouts', null]],
        'hub_manager'  => [['@home', 'Home', 'house'], ['/collections', 'Collections', null], ['!/collections/new', 'Record', 'plus-lg'], ['/pickers', 'Pickers', null]],
        'hub_operator' => [['@home', 'Home', 'house'], ['/collections', 'Collections', null], ['!/collections/new', 'Record', 'plus-lg'], ['/pickers', 'Pickers', null]],
        'recycler'     => [['@home', 'Home', 'house'], ['/marketplace', 'Market', null], ['/orders', 'Orders', null], ['/invoices', 'Invoices', null]],
        '*'            => [['@home', 'Home', 'house'], ['/approvals', 'Approvals', null], ['/collections', 'Collections', null], ['/reports', 'Reports', null]],
    ];

    /**
     * @param list<array{href:string, icon:string, label:string, active?:bool}> $nav sidebar items; the first one is the dashboard
     * @param bool $canRecord whether the user may record a collection (that page has no sidebar item of its own)
     * @return list<array{href:string, icon:string, label:string, active:bool, main:bool}>
     */
    public static function build(array $nav, string $role, bool $canRecord, string $currentPath): array
    {
        $out = [];
        foreach (self::MENUS[$role] ?? self::MENUS['*'] as [$path, $label, $icon]) {
            $main = str_starts_with($path, '!');
            $path = ltrim($path, '!');
            if ($main) {
                if ($canRecord) {
                    $out[] = ['href' => url($path), 'icon' => (string) $icon, 'label' => $label, 'active' => $currentPath === $path, 'main' => true];
                }
                continue;
            }
            $item = $path === '@home' ? ($nav[0] ?? null) : null;
            if ($path !== '@home') {
                foreach ($nav as $n) {
                    if ($n['href'] === url($path)) {
                        $item = $n;
                        break;
                    }
                }
            }
            if ($item) {
                // On the "Record" screen only the Record button is highlighted, not Collections as well.
                $active = !empty($item['active']) && !($currentPath === '/collections/new' && $path === '/collections');
                $out[] = ['href' => $item['href'], 'icon' => $icon ?? $item['icon'], 'label' => $label, 'active' => $active, 'main' => false];
            }
        }
        return $out;
    }
}
