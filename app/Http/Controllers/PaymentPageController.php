<?php

namespace App\Http\Controllers;

use App\Hub\Przelewy24;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Publiczna strona płatności zamówienia (link z CMS albo z e-maila): przelew albo Przelewy24. */
class PaymentPageController extends Controller
{
    public function show(string $token, Przelewy24 $p24)
    {
        $order = Order::with('items', 'customer', 'site')->where('pay_token', $token)->firstOrFail();

        return view('pay.show', ['order' => $order, 'p24' => $p24->configured(), 'returned' => false]);
    }

    /** Proforma albo faktura (lokalna) do druku / zapisu jako PDF. Faktura z Fakturowni → jej link. */
    public function document(string $token, string $kind)
    {
        $order = Order::with('items', 'customer', 'site')->where('pay_token', $token)->firstOrFail();
        abort_if($order->status === 'cancelled', 404);

        if ($kind === 'faktura') {
            if ($order->invoice_external_id && $order->invoice_pdf_url) {
                return redirect()->away($order->invoice_pdf_url);
            }
            abort_unless($order->invoice_issued_on && $order->invoice_number, 404);
        }
        abort_unless(\App\Hub\Invoicing::sellerConfigured(), 404);

        return view('documents.invoice', ['order' => $order, 'kind' => $kind]);
    }

    public function online(string $token, Przelewy24 $p24)
    {
        $order = Order::with('customer')->where('pay_token', $token)->firstOrFail();
        abort_unless($order->status === 'pending' && $p24->configured(), 404);

        $email = $order->customer->email ?: config('hub.contact_email');
        if (! $email) {
            return back()->with('error', 'Brak adresu e-mail płacącego — zapłać przelewem.');
        }

        try {
            return redirect()->away($p24->register($order, $email));
        } catch (Throwable $e) {
            Log::warning('P24: rejestracja transakcji nieudana', ['order' => $order->number, 'error' => $e->getMessage()]);

            return back()->with('error', 'Płatność online jest chwilowo niedostępna. Spróbuj później albo zapłać przelewem.');
        }
    }

    public function returned(string $token, Przelewy24 $p24)
    {
        $order = Order::with('items', 'customer', 'site')->where('pay_token', $token)->firstOrFail();

        return view('pay.show', ['order' => $order, 'p24' => $p24->configured(), 'returned' => true]);
    }
}
