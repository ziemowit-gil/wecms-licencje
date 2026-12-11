@extends('layout')
@section('title', ($free ? 'Dowolna treść' : 'Podgląd wysyłki — '.$template->name))
@section('content')
    <p><a href="{{ route('customers.index', $filter->values) }}">← Klienci</a></p>
    <h1>Wysyłka: {{ $template->name }}</h1>

    @if ($free)
        <form method="post" action="{{ route('campaigns.create') }}" class="card" style="margin-bottom:1rem" aria-labelledby="compose-h">
            @csrf
            <h2 id="compose-h" class="sub-h">Treść maila</h2>
            @foreach ($filter->values as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="template" value="free">
            <input type="hidden" name="scope" value="{{ $scope }}">
            @if ($scope === 'selected')
                @foreach ($ids as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
            @endif
            @include('partials.field', ['name' => 'subject', 'id' => 'mail-subject', 'label' => 'Temat', 'value' => $template->subject, 'required' => true])
            @include('partials.field', ['name' => 'body', 'id' => 'mail-body', 'label' => 'Treść', 'type' => 'textarea', 'rows' => 12, 'value' => $template->body,
                'hint' => 'Pola uzupełniane dla każdego odbiorcy: '.collect(\App\Hub\MailTemplates::FIELDS)->map(fn ($d, $k) => '{'.$k.'} — '.$d)->implode('; ').'. Pasek narzędzi edytora: Alt+F10.'])
            @include('partials.field', ['name' => 'per_site', 'id' => 'mail-per-site', 'label' => 'Klient z kilkoma witrynami', 'type' => 'select', 'options' => \App\Hub\Campaigns::PER_SITE, 'value' => $perSite,
                'hint' => 'Klienci bez witryny też dostaną mail (pola witryny zostaną puste, więc taki mail z polem witryny zostanie pominięty).'])
            <button type="submit" class="btn">{{ $composing ? 'Pokaż podgląd' : 'Odśwież podgląd' }}</button>
        </form>
    @endif

    @unless ($mailConfigured)
        <div class="alert error" role="alert">
            Poczta panelu nie jest skonfigurowana (MAIL_MAILER={{ config('mail.default') }}): maile trafią tylko do dziennika serwera.
            Ustaw MAIL_* w .env.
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

    @if ($composing)
        <p class="muted">Wpisz temat i treść, potem „Pokaż podgląd”. Wysyłka wymaga jeszcze potwierdzenia.</p>
    @elseif ($first)
        <h2>Podgląd dla: {{ $first['customer']->name }}{{ $first['site'] ? ' — '.$first['site']->domain : '' }}</h2>
        <div class="card" style="margin-bottom:1rem">
            <dl class="details" style="margin-bottom:1rem">
                <dt>Do</dt><dd>{{ $first['email'] }}</dd>
                <dt>Temat</dt><dd>{{ $first['mail']['subject'] }}</dd>
            </dl>
            <div class="mail-preview" role="region" aria-label="Treść maila">{!! $first['mail']['html'] !!}</div>
        </div>

        <form method="post" action="{{ route('campaigns.store') }}" class="card" style="margin-bottom:1.5rem">
            @csrf
            @foreach ($filter->values as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
            <input type="hidden" name="template" value="{{ $free ? 'free' : $template->id }}">
            @if ($free)
                <input type="hidden" name="subject" value="{{ $template->subject }}">
                <input type="hidden" name="body" value="{{ $template->body }}">
            @endif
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
                    <span id="with_footer-hint" class="hint">Odpowiedzi klientów trafią na {{ auth()->user()->email }}.</span>
                </li>
                <li>
                    <input type="checkbox" id="confirm" name="confirm" value="1" required @error('confirm') aria-invalid="true" aria-describedby="confirm-error" @enderror>
                    <label for="confirm">Potwierdzam wysyłkę {{ $toSend->count() }} {{ $toSend->count() === 1 ? 'maila' : 'maili' }}</label>
                    @error('confirm')<span id="confirm-error" class="error-text">{{ $message }}</span>@enderror
                </li>
            </ul>
            <button type="submit" class="btn">Wyślij {{ $toSend->count() }} {{ $toSend->count() === 1 ? 'mail' : 'maili' }}</button>
            <p class="hint">Po {{ config('hub.campaign_batch') }} maili co minutę.</p>
        </form>
    @else
        <div class="alert error" role="alert">Nie ma do kogo wysłać: wszyscy odbiorcy są pominięci.</div>
    @endif

    @if ($toSend->isNotEmpty())
        <h2>Odbiorcy ({{ $toSend->count() }})</h2>
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Maile do wysłania</caption>
                <thead><tr><th scope="col">Klient</th><th scope="col">Witryna</th><th scope="col">E-mail</th><th scope="col">Temat</th></tr></thead>
                <tbody>
                    @foreach ($toSend as $row)
                        <tr><td>{{ $row['customer']->name }}</td><td>{{ $row['site']?->domain ?? '—' }}</td><td>{{ $row['email'] }}</td><td>{{ $row['mail']['subject'] }}</td></tr>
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

@if ($free)
    @push('scripts')
        @include('partials.ckeditor', ['fields' => '#mail-body', 'toolbar' => ['heading', '|', 'bold', 'italic', 'link', '|', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo']])
    @endpush
@endif
