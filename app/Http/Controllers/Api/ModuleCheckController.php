<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Licensing\LicenseIssuer;
use App\Models\Subscription;
use Illuminate\Http\Request;

/**
 * POST /api/v1/modules/{module}/check  {key, host, module, version} → {valid, plan, expires_at, message}
 *
 * Moduły z osobną licencją (np. Darowizny — Modules\Donations\Services\DonationLicenseService) sprawdzają tu
 * swój klucz. Klucz to module_key usługi witryny; musi pasować moduł i domena (także subdomeny).
 */
class ModuleCheckController extends Controller
{
    public function __invoke(Request $request, string $module)
    {
        $data = $request->validate([
            'key' => ['required', 'string', 'max:200'],
            'host' => ['nullable', 'string', 'max:255'],
        ]);

        $sub = Subscription::with('product', 'site')->where('module_key', trim($data['key']))->first();
        if (! $sub || ! $sub->site || $sub->product->feature !== $module) {
            return response()->json(['valid' => false, 'message' => 'Nieznany klucz licencji modułu.']);
        }

        $host = LicenseIssuer::normalizeDomain((string) ($data['host'] ?? ''));
        $domain = $sub->site->domain;
        if ($host !== '' && $host !== $domain && ! str_ends_with($host, '.'.$domain)) {
            return response()->json(['valid' => false, 'message' => "Klucz wystawiono dla domeny {$domain}."]);
        }

        $sub->site->forceFill(['last_seen_at' => now()])->save();

        if (! $sub->isValid()) {
            return response()->json([
                'valid' => false,
                'plan' => $sub->product->plan,
                'expires_at' => $sub->expires_on?->toDateString(),
                'message' => $sub->status() === 'cancelled' ? 'Licencja modułu zakończona.' : 'Licencja modułu wygasła '.$sub->expires_on?->format('d.m.Y').'.',
            ]);
        }

        return response()->json([
            'valid' => true,
            'plan' => $sub->product->plan ?: 'basic',
            'expires_at' => $sub->expires_on?->toDateString(),
            'message' => 'Licencja aktywna'.($sub->expires_on ? ' do '.$sub->expires_on->format('d.m.Y') : '').'.',
        ]);
    }
}
