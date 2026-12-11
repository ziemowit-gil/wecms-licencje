<?php

namespace App\Hub\Tickets;

use App\Models\Customer;
use App\Models\Site;
use App\Models\Ticket;

/**
 * Klient i witryna po adresie nadawcy: wcześniejsze zgłoszenie z tego adresu (przypisanie ręczne się uczy) →
 * customers.email → domena witryny → domena e-maila klienta. Domeny poczty ogólnodostępnej tylko po pełnym adresie.
 */
final class CustomerMatcher
{
    /** @return array{customer: ?Customer, site: ?Site} */
    public static function match(string $email): array
    {
        $email = strtolower(trim($email));
        $domain = substr(strrchr($email, '@') ?: '', 1);

        $previous = Ticket::where('requester_email', $email)->whereNotNull('customer_id')->latest('id')->first();
        if ($previous) {
            return ['customer' => $previous->customer, 'site' => $previous->site];
        }

        $customer = Customer::whereRaw('lower(email) = ?', [$email])->first();
        $site = null;
        $free = in_array($domain, (array) config('helpdesk.free_domains'), true);

        if (! $free && $domain !== '') {
            $site = Site::whereRaw('lower(domain) in (?, ?)', [$domain, 'www.'.$domain])->first();
            if (! $customer && ! $site) {
                $byDomain = Customer::whereRaw('lower(email) like ?', ['%@'.$domain])->limit(2)->get();
                $customer = $byDomain->count() === 1 ? $byDomain->first() : null;
            }
            if ($site && $customer && $site->customer_id !== $customer->id) {
                $site = null;
            }
            $customer ??= $site?->customer;
        }

        if ($customer && ! $site && $customer->sites()->count() === 1) {
            $site = $customer->sites()->first();
        }

        return ['customer' => $customer, 'site' => $site];
    }
}
