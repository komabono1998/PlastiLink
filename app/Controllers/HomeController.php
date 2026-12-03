<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Models\Setting;

final class HomeController extends Controller
{
    public function index(Request $request): string
    {
        // Programme targets come from system_settings (not hard-coded in the view).
        $targets = null;
        try {
            $s = Setting::all();
            $targets = [
                'pickers'    => $s['target.pickers'] ?? null,
                'hubs'       => $s['target.hubs'] ?? null,
                'recyclers'  => $s['target.recyclers'] ?? null,
                'kg'         => $s['target.kg_12_months'] ?? null,
                'pilot'      => $s['target.pilot_pickers'] ?? null,
            ];
        } catch (\Throwable) {
            $targets = null; // database unavailable: page still renders
        }

        // Public hub locations for the landing-page map (active hubs with coordinates only)
        $hubs = [];
        try {
            $hubs = \App\Models\Hub::publicLocations();
        } catch (\Throwable) {
            $hubs = [];
        }

        // The Android app is offered only when the file has been put on this server, and not to someone already using the app.
        $file = BASE_PATH . '/public/downloads/plastilink.apk';
        $apk = is_file($file) && !str_contains(Request::userAgent(), 'PlastiLinkApp/')
            ? ['url' => url('/downloads/plastilink.apk') . '?v=' . filemtime($file), 'kb' => (int) ceil(filesize($file) / 1024)]
            : null;

        return $this->view('home/index', [
            'apk'     => $apk,
            'title'   => 'Home',
            'targets' => $targets,
            'hubs'    => $hubs,
            'map'     => (array) \App\Core\Config::get('app.integrations.maps', []),
        ]);
    }
}
