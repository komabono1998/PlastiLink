<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Services\AuthService;
use App\Services\NotificationService;

/** JSON feed for the notification bell in the top bar: what is waiting for the signed-in person. */
final class NotificationController extends Controller
{
    public function index(Request $request): array
    {
        $items = NotificationService::items(AuthService::user());
        return [
            'total' => NotificationService::total($items),
            'items' => array_map(static fn(array $i) => [
                'n' => $i['n'], 'icon' => $i['icon'], 'label' => $i['label'], 'href' => url($i['href']),
            ], $items),
        ];
    }
}
