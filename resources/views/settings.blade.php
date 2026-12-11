@extends('layout')
@section('title', 'Ustawienia')
@section('content')
    <h1>Ustawienia</h1>

    <h2>Klucz do podpisywania</h2>
    @if ($signer->configured())
        <p>Klucz prywatny: <code>{{ $signer->path() }}</code>. Zrób jego kopię zapasową — bez niego nie wystawisz
            kluczy zgodnych z już działającymi instalacjami.</p>

        <h3>Do pliku <code>.env</code> każdej instalacji SektorCMS</h3>
        <div class="key-box" id="env-line">{{ $envLine }}</div>
        <div class="actions" style="margin-top:.75rem">
            <button type="button" class="btn secondary" data-copy="#env-line">Kopiuj</button>
            <span id="copy-status" role="status" aria-live="polite"></span>
        </div>
    @else
        <div class="alert warn" role="status">
            Brak klucza prywatnego w <code>{{ $signer->path() }}</code>. Wygeneruj go na serwerze:
            <code>php artisan licencje:keypair</code> — albo, jeśli instalacje SektorCMS mają już <code>LICENSE_PUBLIC_KEY</code>,
            wgraj pasujący klucz prywatny i ustaw ścieżkę w <code>LICENSE_PRIVATE_KEY_PATH</code>.
        </div>
    @endif

    <h2>Faktury</h2>
    @if (\App\Hub\Invoicing::fakturowniaConfigured())
        <p class="status status-connected">Fakturownia połączona ({{ config('hub.fakturownia.domain') }}.fakturownia.pl) — faktury powstają tam po opłaceniu zamówienia.</p>
    @elseif (\App\Hub\Invoicing::sellerConfigured())
        <p>Faktury lokalne (numer {{ \App\Hub\Invoicing::localPrefix() }}/nr/rok, dokument do druku). Sprzedawca: <strong>{{ config('hub.seller.name') }}</strong>.</p>
    @else
        <div class="alert warn" role="status">Brak danych sprzedawcy — proformy i faktury się nie wystawią. Uzupełnij w <code>.env</code> usługi:
            <code>HUB_SELLER_NAME</code>, <code>HUB_SELLER_ADDRESS</code>, <code>HUB_SELLER_NIP</code> (opcjonalnie <code>HUB_SELLER_PLACE</code>, <code>HUB_SELLER_VAT_NOTE</code>)
            albo połącz Fakturownię: <code>FAKTUROWNIA_DOMAIN</code>, <code>FAKTUROWNIA_API_TOKEN</code>.</div>
    @endif

    <h2>KSeF</h2>
    @php($ksefEnv = \App\Hub\Ksef\Ksef::ENVS[\App\Hub\Ksef\Ksef::env()]['label'])
    @if (\App\Hub\Invoicing::fakturowniaConfigured())
        <p>Faktury do KSeF wysyła Fakturownia (włącz KSeF w jej ustawieniach).</p>
    @elseif (\App\Hub\Ksef\Ksef::configured())
        <p class="status status-connected">Włączony — środowisko {{ $ksefEnv }}. Faktury lokalne trafiają do KSeF po wystawieniu, numery KSeF odbiera <code>hub:ksef</code> co 5 minut.</p>
    @else
        <div class="alert {{ config('hub.ksef.enabled') ? 'warn' : '' }}" role="status">
            {{ config('hub.ksef.enabled') ? 'KSeF włączony, ale brakuje danych.' : 'Wyłączony.' }}
            Ustaw w <code>.env</code> usługi: <code>KSEF_ENABLED=true</code>, <code>KSEF_ENV</code> (test, demo, prod; teraz: {{ $ksefEnv }}),
            <code>KSEF_TOKEN</code> (token z Aplikacji Podatnika KSeF z uprawnieniem do wystawiania faktur) i <code>HUB_SELLER_NIP</code>.
        </div>
    @endif

    <h2>Helpdesk</h2>
    <p>Skrzynka {{ config('helpdesk.address') ?: '(HELPDESK_ADDRESS nieustawiony)' }}:
        <span class="dot {{ config('helpdesk.fetch_enabled') ? 'dot-ok' : 'dot-muted' }}">pobieranie {{ config('helpdesk.fetch_enabled') ? 'włączone' : 'wyłączone' }}</span>,
        <span class="dot {{ config('helpdesk.send_enabled') ? 'dot-ok' : 'dot-muted' }}">wysyłka {{ config('helpdesk.send_enabled') ? 'włączona' : 'wyłączona' }}</span>
        ({{ config('helpdesk.smtp.host') ? 'SMTP '.config('helpdesk.smtp.host') : 'domyślny mailer, nadawca '.config('mail.from.address') }}).
        Pocztę pobiera <code>hub:helpdesk-fetch</code> co 2 minuty, odpowiedzi wysyła <code>hub:helpdesk-send</code> co minutę.</p>
    <p>FreeScout (historia zgłoszeń sprzed przełączenia): {{ \App\Hub\Helpdesk::configured() ? 'połączony z '.config('hub.helpdesk.url').', odświeżanie co 15 minut.' : 'niepołączony.' }}</p>

    <h2>Sprawdzanie licencji online</h2>
    <p>Instalacje mogą pytać o stan klucza (unieważnienie, zastąpienie):</p>
    <div class="key-box">POST {{ route('api.licenses.check') }}<br>{"key": "WCMS-…", "domain": "klient.pl"}</div>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
        var status = document.getElementById('copy-status');
        navigator.clipboard.writeText(document.querySelector(button.dataset.copy).textContent.trim()).then(function () {
            status.textContent = 'Skopiowano.';
        }, function () {
            status.textContent = 'Nie udało się skopiować — zaznacz tekst i skopiuj ręcznie.';
        });
    });
});
</script>
@endpush
