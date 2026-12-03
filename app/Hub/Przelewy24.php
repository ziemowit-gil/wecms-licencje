<?php

namespace App\Hub;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Minimalny klient Przelewy24 (REST v1): rejestracja transakcji, weryfikacja powiadomienia. */
class Przelewy24
{
    public function configured(): bool
    {
        return filled(config('hub.p24.merchant_id')) && filled(config('hub.p24.crc')) && filled(config('hub.p24.api_key'));
    }

    private function base(): string
    {
        return config('hub.p24.sandbox') ? 'https://sandbox.przelewy24.pl' : 'https://secure.przelewy24.pl';
    }

    private function posId(): int
    {
        return (int) (config('hub.p24.pos_id') ?: config('hub.p24.merchant_id'));
    }

    private function sign(array $fields): string
    {
        return hash('sha384', json_encode($fields + ['crc' => (string) config('hub.p24.crc')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    private function http()
    {
        return Http::timeout(15)->acceptJson()->withBasicAuth((string) $this->posId(), (string) config('hub.p24.api_key'));
    }

    /** Rejestruje transakcję i zwraca adres, na który przekierować płacącego. */
    public function register(Order $order, string $email): string
    {
        $sessionId = $order->number.'-'.now()->format('YmdHis');
        $amount = $order->total_gross;
        $merchantId = (int) config('hub.p24.merchant_id');

        $response = $this->http()->post($this->base().'/api/v1/transaction/register', [
            'merchantId' => $merchantId,
            'posId' => $this->posId(),
            'sessionId' => $sessionId,
            'amount' => $amount,
            'currency' => 'PLN',
            'description' => 'Zamówienie '.$order->number,
            'email' => $email,
            'country' => 'PL',
            'language' => 'pl',
            'urlReturn' => route('pay.return', $order->pay_token),
            'urlStatus' => route('api.p24.notify'),
            'sign' => $this->sign(['sessionId' => $sessionId, 'merchantId' => $merchantId, 'amount' => $amount, 'currency' => 'PLN']),
        ]);

        $token = $response->json('data.token');
        if (! $response->successful() || ! $token) {
            throw new RuntimeException('Przelewy24 nie przyjęły transakcji (HTTP '.$response->status().').');
        }

        $order->forceFill(['p24_session_id' => $sessionId])->save();

        return $this->base().'/trnRequest/'.$token;
    }

    /** Sprawdza podpis powiadomienia i potwierdza transakcję w P24. Zwraca zamówienie albo null. */
    public function handleNotification(array $n): ?Order
    {
        $expected = $this->sign([
            'merchantId' => (int) ($n['merchantId'] ?? 0),
            'posId' => (int) ($n['posId'] ?? 0),
            'sessionId' => (string) ($n['sessionId'] ?? ''),
            'amount' => (int) ($n['amount'] ?? 0),
            'originAmount' => (int) ($n['originAmount'] ?? 0),
            'currency' => (string) ($n['currency'] ?? ''),
            'orderId' => (int) ($n['orderId'] ?? 0),
            'methodId' => (int) ($n['methodId'] ?? 0),
            'statement' => (string) ($n['statement'] ?? ''),
        ]);
        if (! hash_equals($expected, (string) ($n['sign'] ?? ''))) {
            return null;
        }

        $order = Order::where('p24_session_id', $n['sessionId'])->first();
        if (! $order || $order->total_gross !== (int) $n['amount']) {
            return null;
        }

        $verify = $this->http()->put($this->base().'/api/v1/transaction/verify', [
            'merchantId' => (int) config('hub.p24.merchant_id'),
            'posId' => $this->posId(),
            'sessionId' => $order->p24_session_id,
            'amount' => $order->total_gross,
            'currency' => 'PLN',
            'orderId' => (int) $n['orderId'],
            'sign' => $this->sign(['sessionId' => $order->p24_session_id, 'orderId' => (int) $n['orderId'], 'amount' => $order->total_gross, 'currency' => 'PLN']),
        ]);
        if (! $verify->successful()) {
            return null;
        }

        $order->forceFill(['p24_order_id' => (string) $n['orderId']])->save();

        return $order;
    }
}
