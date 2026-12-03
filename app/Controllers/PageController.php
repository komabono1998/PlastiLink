<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\ContactService;
use App\Services\DataRequestService;

/** Public information pages, and the public form for requests about personal data. */
final class PageController extends Controller
{
    public function about(Request $request): string
    {
        return $this->view('pages/about', ['title' => 'About', 'contact' => ContactService::published()]);
    }

    public function contactPage(Request $request): string
    {
        return $this->view('pages/contact', ['title' => 'Contact', 'contact' => ContactService::published()]);
    }

    public function privacy(Request $request): string
    {
        return $this->view('pages/privacy', ['title' => 'Privacy and data use', 'contact' => ContactService::published()]);
    }

    public function terms(Request $request): string
    {
        return $this->view('pages/terms', ['title' => 'Terms of use', 'contact' => ContactService::published()]);
    }

    public function dataRequestForm(Request $request): string
    {
        return $this->view('pages/data-request', ['title' => 'Your data', 'contact' => ContactService::published()]);
    }

    public function dataRequestSubmit(Request $request): string
    {
        $r = DataRequestService::submit($request->body);
        if ($r['errors']) {
            if (isset($r['errors']['_'])) {
                Session::flash('danger', $r['errors']['_']);
                return redirect('/data-request');
            }
            return $this->invalid($r['errors'], $request->body, '/data-request');
        }
        Session::flash('success', 'Your request was received. Your reference is ' . $r['reference']
            . '. Write it down. We will call the phone number you gave to confirm who you are before we share or change anything.');
        return redirect('/data-request');
    }
}
