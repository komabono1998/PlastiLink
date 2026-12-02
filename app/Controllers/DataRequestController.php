<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Models\DataRequest;
use App\Services\AuthService;
use App\Services\DataRequestService;

/** Super Administrator screen for personal-data requests (the route restricts the role). */
final class DataRequestController extends Controller
{
    public function index(Request $request): string
    {
        return $this->page($request, 'admin/data-requests', 'Data requests', ['requests' => DataRequest::list()]);
    }

    public function update(Request $request, string $id): string
    {
        $err = DataRequestService::update((int) $id, (string) $request->input('status', ''), (string) $request->input('admin_note', ''), AuthService::user());
        Session::flash($err ? 'danger' : 'success', $err ?? 'Request updated.');
        return redirect('/admin/data-requests');
    }
}
