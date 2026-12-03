<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\AuthService;
use App\Services\ContactService;

/** Super Administrator screen for the public contact details (the route restricts the role). */
final class ContactSettingsController extends Controller
{
    public function edit(Request $request): string
    {
        return $this->page($request, 'admin/contact', 'Contact details', ['contact' => ContactService::values()]);
    }

    public function update(Request $request): string
    {
        $r = ContactService::save($request->body, AuthService::user());
        if ($r['errors']) {
            return $this->invalid($r['errors'], $request->body, '/admin/contact');
        }
        Session::flash('success', $r['changed'] ? 'Contact details saved. They are now on the public pages.' : 'Nothing changed.');
        return redirect('/admin/contact');
    }
}
