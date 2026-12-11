<?php

namespace App\Http\Controllers;

use App\Licensing\LicenseIssuer;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Site;
use Illuminate\Http\Request;

/**
 * Publiczna strona: token witryny dla bezpłatnej wersji SektorCMS. Każdy może zarejestrować swoją
 * instalację (organizacja, e-mail, domena) i od razu dostaje token do połączenia CMS z usługą.
 * Wersja bezpłatna nie potrzebuje klucza licencji — token daje stan usług, cennik i zamówienia z panelu.
 */
class FreeTokenController extends Controller
{
    public function show()
    {
        abort_unless(config('hub.public_tokens'), 404);

        return view('free-token', ['token' => session('free_token'), 'domain' => session('free_domain')]);
    }

    public function store(Request $request)
    {
        abort_unless(config('hub.public_tokens'), 404);

        // Pułapka na boty: pole niewidoczne dla ludzi musi zostać puste.
        if (filled($request->input('website'))) {
            return redirect()->route('free-token.show');
        }

        $data = $request->validate([
            'organization' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'domain' => ['required', 'string', 'max:255'],
            'consent' => ['accepted'],
        ], [
            'organization.required' => 'Podaj nazwę organizacji.',
            'email.required' => 'Podaj adres e-mail.',
            'email.email' => 'Adres e-mail wygląda na niepełny, np. biuro@fundacja.org.',
            'domain.required' => 'Podaj adres strony.',
            'consent.accepted' => 'Zaznacz zgodę, żebyśmy mogli zapisać dane instalacji.',
        ]);

        $domain = LicenseIssuer::normalizeDomain($data['domain']);
        $request->merge(['domain' => $domain]);
        $request->validate(['domain' => ['regex:/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/']],
            ['domain.regex' => 'Podaj samą domenę strony, np. fundacja.org.pl.']);

        if (Site::where('domain', $domain)->exists()) {
            $contact = config('hub.contact_email');

            return back()->withInput()->withErrors(['domain' => 'Ta domena jest już zarejestrowana. Jeśli to Twoja strona, a nie masz tokenu, napisz do nas'
                .($contact ? ': '.$contact : '').' — wygenerujemy nowy.']);
        }

        $customer = Customer::create(['name' => $data['organization'], 'email' => $data['email'], 'notes' => 'Rejestracja publiczna (wersja bezpłatna).']);
        $site = Site::create(['customer_id' => $customer->id, 'name' => $data['organization'], 'domain' => $domain, 'hosting' => 'client',
            'notes' => 'Wersja bezpłatna — token z publicznej strony '.now()->format('d.m.Y H:i').', IP '.$request->ip().'.']);
        $token = $site->issueToken();
        Activity::log("Rejestracja publiczna wersji bezpłatnej: {$domain} ({$data['email']}).", customer: $customer, site: $site);

        return redirect()->route('free-token.show')->with(['free_token' => $token, 'free_domain' => $domain]);
    }
}
