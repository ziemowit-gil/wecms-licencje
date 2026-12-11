@extends('layout')
@section('title', $site->exists ? 'Edytuj witrynę' : 'Dodaj witrynę')
@section('content')
    <h1>{{ $site->exists ? 'Edytuj witrynę '.$site->domain : 'Dodaj witrynę' }}</h1>

    <form method="post" action="{{ $site->exists ? route('sites.update', $site) : route('sites.store') }}" class="card" novalidate>
        @csrf
        @if ($site->exists) @method('put') @endif

        @if ($customers->isEmpty())
            <div class="alert warn" role="status">Najpierw <a href="{{ route('customers.create') }}">dodaj klienta</a>.</div>
        @endif
        @include('partials.field', ['name' => 'customer_id', 'label' => 'Klient', 'type' => 'select', 'required' => true,
            'options' => $customers, 'value' => $site->customer_id, 'placeholder' => '— wybierz —'])
        @include('partials.field', ['name' => 'name', 'label' => 'Nazwa witryny', 'required' => true, 'value' => $site->name])
        @include('partials.field', ['name' => 'domain', 'label' => 'Domena', 'required' => true, 'value' => $site->domain,
            'hint' => 'Np. knc.org.pl (www. i https:// zostaną pominięte). Licencje modułów działają też na subdomenach.'])
        @include('partials.field', ['name' => 'hosting', 'label' => 'Hosting', 'type' => 'select', 'required' => true,
            'options' => \App\Models\Site::HOSTING, 'value' => $site->hosting])
        @include('partials.field', ['name' => 'server', 'label' => 'Serwer', 'value' => $site->server,
            'hint' => 'Dla witryn u nas, np. s89. Dla hostingu klienta: nazwa firmy hostingowej.'])
        @include('partials.field', ['name' => 'path', 'label' => 'Katalog aplikacji', 'value' => $site->path,
            'hint' => 'Np. ~/domains/knc.org.pl/app — przydaje się przy wdrożeniach.'])
        @include('partials.field', ['name' => 'branch', 'label' => 'Gałąź SektorCMS', 'value' => $site->branch, 'hint' => 'Np. kreatywni, pietrus, main.'])
        <ul class="checks">
            <li><input type="checkbox" id="bip_enabled" name="bip_enabled" value="1" aria-describedby="bip_enabled-hint" @checked(old('bip_enabled', $site->bip_enabled))><label for="bip_enabled">Uruchom BIP podmiotu</label></li>
        </ul>
        <ul class="checks">
            <li><input type="checkbox" id="permanent" name="permanent" value="1" aria-describedby="permanent-hint" @checked(old('permanent', $site->permanent))><label for="permanent">Pełna wersja na stałe (nasza instalacja)</label></li>
        </ul>
        <p id="permanent-hint" class="muted">Np. feer.org.pl: nasz CMS na naszej stronie. Bez licencji, odnowień i płatności; panel nie pokazuje brakujących usług jako problemu.</p>
        <p id="bip_enabled-hint" class="muted">Bez zaznaczenia moduł BIP w połączonym SektorCMS pokazuje komunikat „Moduł BIP nieaktywny”. Zmiana dociera do CMS przy najbliższej synchronizacji.</p>
        @include('partials.field', ['name' => 'notes', 'label' => 'Notatki', 'type' => 'textarea', 'value' => $site->notes])

        <div class="actions">
            <button type="submit" class="btn">Zapisz</button>
            <a href="{{ $site->exists ? route('sites.show', $site) : route('sites.index') }}">Anuluj</a>
        </div>
    </form>
@endsection
