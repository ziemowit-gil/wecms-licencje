<?php

namespace App\Http\Controllers;

use App\Licensing\LicenseSigner;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\License;
use App\Models\Order;
use App\Models\Service;
use App\Models\Site;
use App\Models\Subscription;
use App\Models\Ticket;

class DashboardController extends Controller
{
    public function __invoke(LicenseSigner $signer)
    {
        $counts = collect(array_keys(License::STATUSES))
            ->mapWithKeys(fn ($status) => [$status => License::inStatus($status)->count()]);

        return view('dashboard', [
            'counts' => $counts,
            'customers' => Customer::count(),
            'expiring' => License::inStatus('expiring')->with('customer')->orderBy('expires_on')->get(),
            'activities' => Activity::with('user', 'license')->latest('id')->limit(15)->get(),
            'signerReady' => $signer->configured(),
            'sites' => Site::count(),
            'ownHosting' => Site::where('hosting', 'own')->count(),
            'pendingOrders' => Order::pending()->with('customer', 'site')->orderBy('due_on')->get(),
            'expiringSubs' => Subscription::expiringWithin((int) config('hub.renewal_days'))->with('site', 'service', 'product')->orderBy('expires_on')->get(),
            'attention' => Site::with('customer')->orderBy('name')->get()->toBase()
                ->map(fn (Site $s) => ['site' => $s, 'issues' => array_values(array_filter($s->issues(), fn ($i) => $i['level'] !== 'info'))])
                ->filter(fn ($r) => $r['issues'] !== [])->values()
                ->merge(Service::with('customer')->where('monitor', true)->orderBy('name')->get()
                    ->map(fn (Service $s) => ['service' => $s, 'issues' => array_values(array_filter($s->issues(), fn ($i) => $i['level'] !== 'info'))])
                    ->filter(fn ($r) => $r['issues'] !== [])->values()),
            'openTickets' => Ticket::where('status', 'open')->count(),
            'staleSites' => Site::whereNotNull('api_token_hash')->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subDays(3)))->orderBy('name')->get(),
        ]);
    }
}
