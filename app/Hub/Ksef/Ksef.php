<?php

namespace App\Hub\Ksef;

use App\Hub\Invoicing;
use App\Models\Activity;
use App\Models\Order;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Wysyłka faktur do KSeF (API 2.0, sesja interaktywna) i odbiór numeru KSeF.
 *
 * Przebieg: uwierzytelnienie tokenem KSeF (challenge → token|timestamp zaszyfrowany RSA-OAEP → status →
 * accessToken), otwarcie sesji z kluczem AES zaszyfrowanym kluczem MF, wysłanie zaszyfrowanego XML FA(3),
 * zamknięcie sesji, odpytanie stanu faktury (numer KSeF). Stan w kolumnach orders.ksef_*.
 */
final class Ksef
{
    public const ENVS = [
        'test' => ['api' => 'https://api-test.ksef.mf.gov.pl/v2', 'qr' => 'https://qr-test.ksef.mf.gov.pl', 'label' => 'testowe'],
        'demo' => ['api' => 'https://api-demo.ksef.mf.gov.pl/v2', 'qr' => 'https://qr-demo.ksef.mf.gov.pl', 'label' => 'przedprodukcyjne (demo)'],
        'prod' => ['api' => 'https://api.ksef.mf.gov.pl/v2', 'qr' => 'https://qr.ksef.mf.gov.pl', 'label' => 'produkcyjne'],
    ];

    public const STATUSES = [
        'queued' => 'czeka na wysłanie',
        'sent' => 'wysłana, czeka na numer KSeF',
        'accepted' => 'przyjęta w KSeF',
        'rejected' => 'odrzucona przez KSeF',
    ];

    public static function env(): string
    {
        $env = (string) config('hub.ksef.env', 'test');

        return isset(self::ENVS[$env]) ? $env : 'test';
    }

    public static function enabled(): bool
    {
        return (bool) config('hub.ksef.enabled') && ! Invoicing::fakturowniaConfigured();
    }

    public static function configured(): bool
    {
        return self::enabled() && (string) config('hub.ksef.token') !== '' && strlen(self::digits((string) config('hub.seller.nip'))) === 10;
    }

    public static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }

    /** Link weryfikacyjny KSeF (KOD I) faktury wysłanej do KSeF. */
    public static function verificationUrl(Order $order): ?string
    {
        if (! $order->ksef_hash || ! $order->ksef_xml || ! $order->invoice_issued_on) {
            return null;
        }
        $qr = self::ENVS[$order->ksef_env ?: self::env()]['qr'];

        return $qr.'/invoice/'.self::digits((string) config('hub.seller.nip')).'/'.$order->invoice_issued_on->format('d-m-Y').'/'.$order->ksef_hash;
    }

    /** Kod QR (SVG) z linkiem weryfikacyjnym — do wizualizacji faktury. */
    public static function qrSvg(string $url, int $size = 150): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle($size, 0),
            new SvgImageBackEnd,
        );
        $svg = (new Writer($renderer))->writeString($url);

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $svg);
    }

    // ---------------------------------------------------------------- wysyłka

    /** Wysyła fakturę zamówienia do KSeF (raz). Błąd sieci → queued (ponowi `hub:ksef`), odrzucenie → rejected. */
    public static function send(Order $order): Order
    {
        if (! self::configured()) {
            throw new RuntimeException('KSeF nie jest skonfigurowany (KSEF_ENABLED, KSEF_TOKEN, HUB_SELLER_NIP).');
        }
        if (in_array($order->ksef_status, ['sent', 'accepted'], true)) {
            return $order;
        }

        try {
            $xml = InvoiceXml::build($order, now());
            $hash = hash('sha256', $xml, true);
            $client = new self;
            $session = $client->openSession($aesKey = random_bytes(32), $iv = random_bytes(16));
            $encrypted = Crypto::aesEncrypt($xml, $aesKey, $iv);

            $response = $client->api()->post("sessions/online/{$session}/invoices", [
                'invoiceHash' => base64_encode($hash),
                'invoiceSize' => strlen($xml),
                'encryptedInvoiceHash' => base64_encode(hash('sha256', $encrypted, true)),
                'encryptedInvoiceSize' => strlen($encrypted),
                'encryptedInvoiceContent' => base64_encode($encrypted),
            ]);
            $client->ensure($response, 'Wysłanie faktury');
            $reference = (string) $response->json('referenceNumber');

            $order->forceFill([
                'ksef_status' => 'sent',
                'ksef_env' => self::env(),
                'ksef_xml' => $xml,
                'ksef_hash' => Crypto::base64url($hash),
                'ksef_session' => $session,
                'ksef_reference' => $reference,
                'ksef_error' => null,
                'ksef_sent_at' => now(),
            ])->save();
            Activity::log("Faktura {$order->invoice_number} wysłana do KSeF (".self::ENVS[self::env()]['label'].').', order: $order);

            $client->api()->post("sessions/online/{$session}/close");
        } catch (Throwable $e) {
            if ($order->ksef_status !== 'sent') {
                $order->forceFill(['ksef_status' => 'queued', 'ksef_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
            }
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        }

        // Numer KSeF zwykle jest od razu; jeśli nie — dopyta `hub:ksef`.
        for ($i = 0; $i < 4 && $order->ksef_status === 'sent'; $i++) {
            usleep(1_500_000);
            self::refresh($order);
        }

        return $order;
    }

    /** Sprawdza stan wysłanej faktury: numer KSeF albo powód odrzucenia. */
    public static function refresh(Order $order): Order
    {
        if ($order->ksef_status !== 'sent' || ! $order->ksef_session || ! $order->ksef_reference) {
            return $order;
        }
        $client = new self;
        $response = $client->api()->get("sessions/{$order->ksef_session}/invoices/{$order->ksef_reference}");
        $client->ensure($response, 'Stan faktury');
        $code = (int) $response->json('status.code');

        if ($code === 200 && $response->json('ksefNumber')) {
            $order->forceFill([
                'ksef_status' => 'accepted',
                'ksef_number' => (string) $response->json('ksefNumber'),
                'ksef_accepted_at' => now(),
                'ksef_error' => null,
            ])->save();
            Activity::log("KSeF nadał fakturze {$order->invoice_number} numer {$order->ksef_number}.", order: $order);
        } elseif ($code >= 300) {
            $details = implode(' ', (array) $response->json('status.details', []));
            $order->forceFill([
                'ksef_status' => 'rejected',
                'ksef_error' => trim($code.' '.$response->json('status.description').' '.$details),
            ])->save();
            Activity::log("KSeF odrzucił fakturę {$order->invoice_number}: {$order->ksef_error}", order: $order);
        }

        return $order;
    }

    // ------------------------------------------------------------ połączenie

    public function http(): PendingRequest
    {
        return Http::baseUrl(self::ENVS[self::env()]['api'])
            ->timeout((int) config('hub.ksef.timeout', 30))
            ->acceptJson()
            ->withHeaders(['X-Error-Format' => 'problem-details']);
    }

    private function api(): PendingRequest
    {
        return $this->http()->withToken($this->accessToken());
    }

    private function ensure(Response $response, string $what): void
    {
        if (! $response->successful()) {
            $body = $response->json();
            $msg = is_array($body)
                ? trim(($body['title'] ?? '').' '.($body['detail'] ?? '').' '.json_encode($body['errors'] ?? $body['exception'] ?? '', JSON_UNESCAPED_UNICODE))
                : mb_substr((string) $response->body(), 0, 300);
            throw new RuntimeException("{$what}: KSeF odpowiedział kodem {$response->status()}. {$msg}");
        }
    }

    /** Klucz publiczny MF do danego celu (KsefTokenEncryption | SymmetricKeyEncryption). */
    private function publicKey(string $usage): array
    {
        $certs = Cache::remember('ksef.keys.'.self::env(), now()->addHours(6), function () {
            $response = $this->http()->get('security/public-key-certificates');
            $this->ensure($response, 'Klucze publiczne');

            return $response->json();
        });
        foreach ($certs as $cert) {
            if (in_array($usage, $cert['usage'] ?? [], true) && now()->between($cert['validFrom'], $cert['validTo'])) {
                return [Crypto::publicKeyFromDer($cert['certificate']), $cert['publicKeyId'] ?? null];
            }
        }
        throw new RuntimeException("Brak klucza publicznego KSeF do: {$usage}.");
    }

    private function accessToken(): string
    {
        $cacheKey = 'ksef.access.'.self::env().'.'.sha1((string) config('hub.ksef.token'));
        if ($token = Cache::get($cacheKey)) {
            return $token;
        }

        $challenge = $this->http()->post('auth/challenge');
        $this->ensure($challenge, 'Uwierzytelnienie (challenge)');
        [$key, $keyId] = $this->publicKey('KsefTokenEncryption');
        $encrypted = Crypto::rsaOaepSha256(config('hub.ksef.token').'|'.$challenge->json('timestampMs'), $key);

        $init = $this->http()->post('auth/ksef-token', array_filter([
            'challenge' => $challenge->json('challenge'),
            'contextIdentifier' => ['type' => 'Nip', 'value' => self::digits((string) config('hub.seller.nip'))],
            'encryptedToken' => base64_encode($encrypted),
            'publicKeyId' => $keyId,
        ]));
        $this->ensure($init, 'Uwierzytelnienie tokenem KSeF');

        return $this->finishAuth($init, $cacheKey);
    }

    /** Czeka na zakończenie uwierzytelnienia i wymienia token tymczasowy na accessToken. */
    public function finishAuth(Response $init, ?string $cacheKey = null): string
    {
        $reference = $init->json('referenceNumber');
        $authToken = $init->json('authenticationToken.token');
        for ($i = 0; $i < 20; $i++) {
            $status = $this->http()->withToken($authToken)->get("auth/{$reference}");
            $this->ensure($status, 'Stan uwierzytelnienia');
            $code = (int) $status->json('status.code');
            if ($code === 200) {
                break;
            }
            if ($code >= 300) {
                throw new RuntimeException('KSeF odrzucił uwierzytelnienie: '.$status->json('status.description').' '.implode(' ', (array) $status->json('status.details', [])));
            }
            usleep(1_000_000);
        }

        $redeem = $this->http()->withToken($authToken)->post('auth/token/redeem');
        $this->ensure($redeem, 'Pobranie tokena dostępowego');
        $token = (string) $redeem->json('accessToken.token');
        if ($cacheKey) {
            Cache::put($cacheKey, $token, now()->addMinutes(10));
        }

        return $token;
    }

    private function openSession(string $aesKey, string $iv): string
    {
        [$key, $keyId] = $this->publicKey('SymmetricKeyEncryption');
        $response = $this->api()->post('sessions/online', [
            'formCode' => ['systemCode' => 'FA (3)', 'schemaVersion' => '1-0E', 'value' => 'FA'],
            'encryption' => array_filter([
                'encryptedSymmetricKey' => base64_encode(Crypto::rsaOaepSha256($aesKey, $key)),
                'initializationVector' => base64_encode($iv),
                'publicKeyId' => $keyId,
            ]),
        ]);
        $this->ensure($response, 'Otwarcie sesji');

        return (string) $response->json('referenceNumber');
    }

    /** Do testów (środowisko testowe): adres API bieżącego środowiska. */
    public static function apiUrl(): string
    {
        return self::ENVS[self::env()]['api'];
    }
}
