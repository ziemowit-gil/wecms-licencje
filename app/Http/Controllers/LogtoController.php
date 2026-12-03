<?php

namespace App\Http\Controllers;

use App\Hub\Logto;
use App\Models\Activity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Logowanie do panelu przez Logto. Wchodzi tylko istniejący użytkownik z tym samym, potwierdzonym e-mailem. */
class LogtoController extends Controller
{
    public function redirect(Request $request)
    {
        abort_unless(Logto::configured(), 404);
        $flow = ['state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64)];
        $request->session()->put('logto_flow', $flow);

        return redirect()->away(Logto::authorizeUrl($flow, route('login.logto.callback')));
    }

    public function callback(Request $request)
    {
        abort_unless(Logto::configured(), 404);
        $flow = $request->session()->pull('logto_flow');
        $fail = fn (string $message) => redirect()->route('login')->with('error', $message);

        if ($request->filled('error')) {
            return $fail('Logowanie przez Logto przerwane.');
        }
        if (! $flow || ! hash_equals($flow['state'], (string) $request->query('state')) || ! $request->filled('code')) {
            return $fail('Sesja logowania wygasła. Spróbuj jeszcze raz.');
        }

        try {
            $account = Logto::user((string) $request->query('code'), $flow['verifier'], route('login.logto.callback'));
        } catch (\Throwable $e) {
            Log::warning('Logto: '.$e->getMessage());

            return $fail('Nie udało się zalogować przez Logto. Spróbuj jeszcze raz.');
        }

        $email = Str::lower((string) ($account['email'] ?? ''));
        $user = $email !== '' && ($account['email_verified'] ?? false) === true
            ? User::whereRaw('lower(email) = ?', [$email])->first()
            : null;
        if (! $user) {
            Log::notice('Logto: brak dostępu do panelu dla '.($email ?: 'konta bez e-maila').' ('.$account['sub'].').');

            return $fail('To konto nie ma dostępu do panelu licencji.');
        }

        Auth::login($user);
        $request->session()->regenerate();
        Activity::log("Logowanie przez Logto: {$user->email}.");

        return redirect()->intended(route('dashboard'));
    }
}
