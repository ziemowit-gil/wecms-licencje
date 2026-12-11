<?php

namespace App\Hub;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\MailCampaign;
use App\Models\MailCampaignRecipient;
use App\Models\MailTemplate;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Masowa korespondencja do klientów. Plan (lista maili) liczony jest z filtra albo z zaznaczonych klientów;
 * po potwierdzeniu zapisujemy kampanię z gotowymi treściami, a `hub:campaigns` wysyła je partiami
 * (pierwsza partia od razu). Maile wysyła człowiek z panelu — stopka „wiadomość automatyczna” jest opcjonalna.
 */
class Campaigns
{
    public const PER_SITE = [
        'each' => 'Osobny mail dla każdej witryny klienta',
        'first' => 'Jeden mail na klienta (pierwsza pasująca witryna)',
    ];

    /**
     * @param  Collection<int, Customer>  $customers
     * @return Collection<int, array{customer: Customer, site: ?Site, email: ?string, status: string, reason: ?string, mail: ?array}>
     */
    public static function plan(MailTemplate $template, Collection $customers, CustomerFilter $filter, string $perSite, ?string $signature = null): Collection
    {
        $plan = collect();
        foreach ($customers as $customer) {
            $email = trim((string) $customer->email);
            $sites = $filter->sitesOf($customer);
            if ($perSite === 'first') {
                $sites = $sites->take(1);
            }
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $plan->push(['customer' => $customer, 'site' => $sites->first(), 'email' => $email ?: null, 'status' => 'skipped',
                    'reason' => $email === '' ? 'klient nie ma adresu e-mail' : 'nieprawidłowy adres e-mail', 'mail' => null]);

                continue;
            }
            if ($sites->isEmpty() && $template->getAttribute('format') === 'html') {
                // Dowolna treść idzie też do klientów bez witryny (pola witryny zostają puste).
                $blank = (new Site)->setRelation('customer', $customer);
                $mail = MailTemplates::render($template, $blank, $signature);
                $plan->push(['customer' => $customer, 'site' => null, 'email' => $email,
                    'status' => $mail['missing'] ? 'skipped' : 'pending',
                    'reason' => $mail['missing'] ? 'brak danych: '.implode(', ', array_map(fn ($f) => '{'.$f.'}', $mail['missing'])) : null,
                    'mail' => $mail]);

                continue;
            }
            if ($sites->isEmpty()) {
                $plan->push(['customer' => $customer, 'site' => null, 'email' => $email, 'status' => 'skipped', 'reason' => 'klient nie ma witryny', 'mail' => null]);

                continue;
            }
            foreach ($sites as $site) {
                $site->setRelation('customer', $customer);
                $mail = MailTemplates::render($template, $site, $signature);
                $missing = $mail['missing'];
                $plan->push(['customer' => $customer, 'site' => $site, 'email' => $email,
                    'status' => $missing ? 'skipped' : 'pending',
                    'reason' => $missing ? 'brak danych: '.implode(', ', array_map(fn ($f) => '{'.$f.'}', $missing)) : null,
                    'mail' => $mail]);
            }
        }

        return $plan;
    }

    /** Zapisuje kampanię z planu; treści maili zaszyfrowane w bazie. */
    public static function create(MailTemplate $template, Collection $plan, CustomerFilter $filter, string $scope, string $perSite, bool $withFooter, ?User $user): MailCampaign
    {
        $campaign = MailCampaign::create([
            'mail_template_id' => $template->id,
            'template_name' => $template->getAttribute('format') === 'html' ? 'Dowolna treść: '.Str::limit((string) $template->subject, 200) : $template->name,
            'user_id' => $user?->id,
            'filters' => ['values' => $filter->values, 'label' => $filter->describe()],
            'scope' => $scope,
            'per_site' => $perSite,
            'with_footer' => $withFooter,
            'status' => 'sending',
            'total' => $plan->count(),
            'skipped' => $plan->where('status', 'skipped')->count(),
        ]);

        foreach ($plan as $row) {
            $body = $row['mail']['body'] ?? null;
            $html = $row['mail']['html'] ?? null;
            if ($withFooter && $body !== null) {
                $body = SystemMail::body($body);
                $html .= '<p style="margin:16px 0 0;font-family:Arial,sans-serif;font-size:12px;color:#55554f;">'.nl2br(e(SystemMail::FOOTER), false).'</p>';
            }
            $campaign->recipients()->create([
                'customer_id' => $row['customer']->id,
                'site_id' => $row['site']?->id,
                'customer_name' => $row['customer']->name,
                'email' => $row['email'],
                'subject' => $row['mail']['subject'] ?? null,
                'body' => $body,
                'html' => $html,
                'status' => $row['status'],
                'reason' => $row['reason'],
            ]);
        }

        Activity::create(['user_id' => $user?->id, 'description' => "Masowa wysyłka #{$campaign->id} „{$template->name}”: "
            .($plan->count() - $campaign->skipped)." do wysłania, {$campaign->skipped} pominiętych ({$filter->describe()})."]);

        if ($campaign->total === $campaign->skipped) {
            $campaign->update(['status' => 'done', 'finished_at' => now()]);
        }

        return $campaign;
    }

    /** Wysyła następną partię czekających maili (wszystkich kampanii albo jednej). Zwraca liczbę obsłużonych. */
    public static function sendBatch(?MailCampaign $only = null, ?int $limit = null): int
    {
        $limit ??= max(1, (int) config('hub.campaign_batch', 20));
        $recipients = MailCampaignRecipient::where('status', 'pending')
            ->when($only, fn ($q) => $q->where('mail_campaign_id', $only->id))
            ->with('campaign.user', 'site')->orderBy('id')->limit($limit)->get();

        foreach ($recipients as $r) {
            $campaign = $r->campaign;
            try {
                Mail::html($r->html, function ($m) use ($r, $campaign) {
                    $m->to($r->email, $r->customer_name)->subject($r->subject)->text($r->body);
                    // Odpowiedzi klientów trafiają do helpdesku, gdy jest włączony; inaczej do autora wysyłki.
                    if (config('helpdesk.address') && config('helpdesk.fetch_enabled')) {
                        $m->replyTo(config('helpdesk.address'), config('helpdesk.from_name'));
                    } elseif ($campaign->user?->email) {
                        $m->replyTo($campaign->user->email, $campaign->user->name);
                    }
                });
                $r->update(['status' => 'sent', 'sent_at' => now(), 'reason' => null]);
                $campaign->increment('sent');
                $what = "Wysłano mail „{$r->subject}” na {$r->email} (wysyłka #{$campaign->id}, szablon {$campaign->template_name}).";
            } catch (Throwable $e) {
                $r->update(['status' => 'failed', 'reason' => mb_substr($e->getMessage(), 0, 500)]);
                $campaign->increment('failed');
                $what = "Nie wysłano maila „{$r->subject}” na {$r->email} (wysyłka #{$campaign->id}): błąd poczty.";
            }
            Activity::create(['user_id' => $campaign->user_id, 'customer_id' => $r->customer_id, 'site_id' => $r->site_id, 'description' => $what]);
        }

        foreach ($recipients->pluck('campaign')->unique('id') as $campaign) {
            if (! $campaign->recipients()->where('status', 'pending')->exists()) {
                $campaign->update(['status' => 'done', 'finished_at' => now()]);
            }
        }

        return $recipients->count();
    }

    /**
     * Czy ten proces może wysłać pocztę od razu. Transport sendmail potrzebuje proc_open, które PHP strony WWW
     * na s89 ma wyłączone (błąd krytyczny, którego nie da się złapać), dlatego wtedy wysyła tylko cron (hub:campaigns).
     */
    public static function canSendNow(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return $transport !== 'sendmail' || function_exists('proc_open');
    }

    /** Czy poczta wysyła naprawdę (a nie do dziennika). */
    public static function mailConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null, ''], true);
    }
}
