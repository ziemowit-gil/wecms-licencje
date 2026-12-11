@extends('layout')
@section('title', $service->exists ? 'Zmień usługę dodatkową' : 'Nowa usługa dodatkowa')
@section('content')
    <h1>{{ $service->exists ? 'Zmień: '.$service->name : 'Nowa usługa dodatkowa' }}</h1>
    <form method="post" action="{{ $service->exists ? route('services.update', $service) : route('services.store') }}" class="card" novalidate>
        @csrf
        @if ($service->exists) @method('put') @endif
        @include('partials.field', ['name' => 'customer_id', 'label' => 'Klient', 'type' => 'select', 'options' => $customers, 'placeholder' => '— wybierz —', 'value' => $service->customer_id, 'required' => true])
        @include('partials.field', ['name' => 'kind', 'label' => 'Rodzaj', 'type' => 'select', 'options' => \App\Models\Service::KINDS, 'value' => $service->kind, 'required' => true])
        @include('partials.field', ['name' => 'name', 'label' => 'Nazwa', 'value' => $service->name, 'required' => true, 'hint' => 'Np. „Nextcloud Kreatywnych”.'])
        @include('partials.field', ['name' => 'url', 'label' => 'Adres', 'type' => 'url', 'value' => $service->url, 'hint' => 'Pełny adres z https://, np. https://nc.knc.org.pl. Po nim przypisujemy też zgłoszenia z helpdesku.'])
        @include('partials.field', ['name' => 'server', 'label' => 'Serwer', 'value' => $service->server, 'hint' => 'Np. s89.'])
        @include('partials.field', ['name' => 'path', 'label' => 'Katalog na serwerze', 'value' => $service->path])
        @include('partials.field', ['name' => 'notes', 'label' => 'Notatki', 'type' => 'textarea', 'rows' => 3, 'value' => $service->notes])
        <ul class="checks">
            <li>
                <input type="hidden" name="monitor" value="0">
                <input type="checkbox" id="f-monitor" name="monitor" value="1" @checked(old('monitor', $service->monitor ?? true)) aria-describedby="f-monitor-hint">
                <label for="f-monitor">Sprawdzaj działanie co godzinę</label>
                <span id="f-monitor-hint" class="hint">Kod HTTP, czas odpowiedzi, certyfikat SSL; dla Nextclouda też wersja i tryb konserwacji (status.php).</span>
            </li>
        </ul>
        <div class="actions">
            <button type="submit" class="btn">{{ $service->exists ? 'Zapisz' : 'Dodaj usługę' }}</button>
            <a href="{{ $service->exists ? route('services.show', $service) : route('services.index') }}">Anuluj</a>
        </div>
    </form>
@endsection
