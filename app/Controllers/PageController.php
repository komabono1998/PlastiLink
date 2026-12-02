<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Session;
use App\Services\AuthService;
use App\Services\DataRequestService;

/** Public information pages, and the public form for requests about personal data. */
final class PageController extends Controller
{
    public function about(Request $request): string
    {
        return $this->view('pages/about', ['title' => 'About', 'contact' => self::contact()]);
    }

    public function contactPage(Request $request): string
    {
        return $this->view('pages/contact', ['title' => 'Contact', 'contact' => self::contact()]);
    }

    public function privacy(Request $request): string
    {
        return $this->view('pages/privacy', ['title' => 'Privacy and data use', 'contact' => self::contact()]);
    }

    public function terms(Request $request): string
    {
        return $this->view('pages/terms', ['title' => 'Terms of use', 'contact' => self::contact()]);
    }

    public function dataRequestForm(Request $request): string
    {
        return $this->view('pages/data-request', ['title' => 'Your data', 'contact' => self::contact()]);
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

    /** Only the details the operator has filled in; empty ones are left out of the pages. */
    private static function contact(): array
    {
        return array_filter(array_map(static fn($v): string => trim((string) $v), (array) Config::get('app.contact', [])), static fn(string $v): bool => $v !== '');
    }
}
