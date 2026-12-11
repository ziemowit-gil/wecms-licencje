<?php

namespace App\Hub;

use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Maile o wersji demo do administratora usługi i do klienta (posiadacza dema). */
class DemoNotifier
{
    /** Adresy administratora: HUB_DEMO_NOTIFY_EMAIL, potem HUB_CONTACT_EMAIL, potem użytkownicy panelu. */
    public static function adminEmails(): array
    {
        $configured = array_filter(array_map('trim', explode(',', (string) (config('hub.demo_notify_email') ?: config('hub.contact_email')))));

        return array_values(array_unique($configured ?: User::whereNotNull('email')->pluck('email')->all()));
    }

    /** @return list<string> adresy, do których poszedł mail */
    public static function extended(Site $site, ?string $previous): array
    {
        $until = $site->demo_until->format('d.m.Y');
        $url = 'https://'.$site->domain;
        $customer = "Dzień dobry,\n\nprzedłużyliśmy dostęp do wersji demo strony {$url}.\n"
            ."Wersja demo jest dostępna do {$until} włącznie.\n\n"
            ."Login i hasło pozostają bez zmian.\n";
        $admin = "Wersja demo {$site->domain} ({$site->customer?->name}) przedłużona do {$until}"
            .($previous ? " (wcześniej do {$previous})" : ' (wcześniej bez terminu)').".\n";

        return self::send($site, "Wersja demo przedłużona do {$until} — {$site->domain}", $customer, $admin);
    }

    /** @return list<string> */
    public static function expired(Site $site): array
    {
        $until = $site->demo_until->format('d.m.Y');
        $url = 'https://'.$site->domain;
        $customer = "Dzień dobry,\n\nwersja demo strony {$url} straciła ważność {$until}.\n"
            ."Odwiedzający widzą teraz komunikat „Demo straciło ważność”.\n\n"
            ."Jeśli potrzebują Państwo więcej czasu, prosimy o odpowiedź na tę wiadomość — przedłużymy dostęp.\n";
        $admin = "Wersja demo {$site->domain} ({$site->customer?->name}) straciła ważność {$until}. Przedłużysz ją na karcie witryny w cmslicense.\n";

        return self::send($site, "Wersja demo straciła ważność — {$site->domain}", $customer, $admin);
    }

    private static function send(Site $site, string $subject, string $customerText, string $adminText): array
    {
        $site->loadMissing('customer');
        $sent = [];
        $mail = function (string $to, string $text) use ($subject, &$sent): void {
            try {
                Mail::raw(SystemMail::body($text), fn ($m) => $m->to($to)->subject($subject));
                $sent[] = $to;
            } catch (Throwable $e) {
                Log::warning("Mail o wersji demo do {$to} nie wysłany: {$e->getMessage()}");
            }
        };
        if ($site->customer?->email) {
            $mail($site->customer->email, $customerText);
        }
        foreach (self::adminEmails() as $email) {
            if ($email !== $site->customer?->email) {
                $mail($email, $adminText);
            }
        }

        return $sent;
    }
}
