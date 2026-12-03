@extends('layout')
@section('title', 'Podgląd wysyłki — '.$template->name)
@section('content')
    <p><a href="{{ route('customers.index', $filter->values) }}">← Klienci</a></p>
    <h1>Podgląd wysyłki: {{ $template->name }}</h1>

    @unless ($mailConfigured)
        <div class="alert error" role="alert">
            Poczta panelu nie jest skonfigurowana (MAIL_MAILER={{ config('mail.default') }}). Maile trafią tylko do dziennika serwera, klienci ich nie dostaną.
            Ustaw MAIL_MAILER, MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD i MAIL_FROM_ADDRESS w .env.
        </div>
    @endunless

    <div class="card" style="margin-bottom:1rem">
        <dl class="details">
            <dt>Odbiorcy</dt><dd>{{ $scope === 'selected' ? 'zaznaczeni klienci' : 'wszyscy klienci z filtra' }} ({{ $customerCount }})</dd>
            <dt>Filtr</dt><dd>{{ $filter->describe() }}</dd>
            <dt>Kilka witryn</dt><dd>{{ \App\Hub\Campaigns::PER_SITE[$perSite] }}</dd>
            <dt>Do wysłania</dt><dd><strong>{{ $toSend->count() }} {{ $toSend->count() === 1 ? 'mail' : 'maili' }}</strong></dd>
            <dt>Pominięte</dt><dd>{{ $skipped->count() }}</dd>
        </dl>
    </div>

    @if ($first)
        <h2>Podgląd dla: {{ $first['customer']->name }} — {{ $first['site']->domain }}</h2>
        <div class="card" style="margin-bottom:1rem">
            <dl class="details" style="margin-bottom:1rem">
                <dt>Do</dt><dd>{{ $first['email'] }}</dd>
                <dt>Temat</dt><dd>{{ $first['mail']['subject'] }}</dd>
            </dl>
            <div class="mail-preview" aria-label="Treść maila">{!! $first['mail']['html'] !!}</div>
        </div>

        <form method="post" action="{{ route('campaigns.store') }}" class="card" style="margin-bottom:1.5rem">
            @csrf
            @foreach ($filter->values as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="template" value="{{ $template->id }}">
            <input type="hidden" name="scope" value="{{ $scope }}">
            <input type="hidden" name="per_site" value="{{ $perSite }}">
            <input type="hidden" name="expected" value="{{ $toSend->count() }}">
            @if ($scope === 'selected')
                @foreach ($ids as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
            @endif
            <ul class="checks">
                <li>
                    <input type="checkbox" id="with_footer" name="with_footer" value="1" aria-describedby="with_footer-hint">
                    <label for="with_footer">Dodaj stopkę „wiadomość wysłana automatycznie”</label>
                    <span id="with_footer-hint" class="hint">Domyślnie bez stopki: to mail wysłany przez człowieka i podpisany, klient może na niego odpowiedzieć (odpowiedź trafi na adres {{ auth()->user()->email }}).</span>
                </li>
                <li>
                    <input type="checkbox" id="confirm" name="confirm" value="1" required @error('confirm') aria-invalid="true" aria-describedby="confirm-error" @enderror>
                    <label for="confirm">Potwierdzam wysyłkę {{ $toSend->count() }} {{ $toSend->count() === 1 ? 'maila' : 'maili' }}</label>
                    @error('confirm')<span id="confirm-error" class="error-text">{{ $message }}</span>@enderror
                </li>
            </ul>
            <button type="submit" class="btn">Wyślij {{ $toSend->count() }} {{ $toSend->count() === 1 ? 'mail' : 'maili' }}</button>
            <p class="hint">Pierwsza partia ({{ config('hub.campaign_batch') }}) wyjdzie od razu, kolejne co minutę.</p>
        </form>
    @else
        <div class="alert error" role="alert">Nie ma do kogo wysłać — wszyscy odbiorcy zostali pominięci.</div>
    @endif

    @if ($toSend->isNotEmpty())
        <h2>Odbiorcy ({{ $toSend->count() }})</h2>
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Maile do wysłania</caption>
                <thead><tr><th scope="col">Klient</th><th scope="col">Witryna</th><th scope="col">E-mail</th><th scope="col">Temat</th></tr></thead>
                <tbody>
                    @foreach ($toSend as $row)
                        <tr><td>{{ $row['customer']->name }}</td><td>{{ $row['site']->domain }}</td><td>{{ $row['email'] }}</td><td>{{ $row['mail']['subject'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($skipped->isNotEmpty())
        <h2>Pominięci ({{ $skipped->count() }})</h2>
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Pominięci odbiorcy i powód</caption>
                <thead><tr><th scope="col">Klient</th><th scope="col">Witryna</th><th scope="col">Powód</th></tr></thead>
                <tbody>
                    @foreach ($skipped as $row)
                        <tr>
                            <td><a href="{{ route('customers.show', $row['customer']) }}">{{ $row['customer']->name }}</a></td>
                            <td>@if ($row['site'])<a href="{{ route('sites.show', $row['site']) }}">{{ $row['site']->domain }}</a>@else — @endif</td>
                            <td>{{ $row['reason'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
