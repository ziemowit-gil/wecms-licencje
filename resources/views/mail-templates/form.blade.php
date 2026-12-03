@extends('layout')
@section('title', $template->exists ? 'Edytuj szablon maila' : 'Dodaj szablon maila')
@section('content')
    <h1>{{ $template->exists ? $template->name : 'Dodaj szablon maila' }}</h1>
    <form method="post" action="{{ $template->exists ? route('mail-templates.update', $template) : route('mail-templates.store') }}" class="card" novalidate>
        @csrf
        @if ($template->exists) @method('put') @endif
        @include('partials.field', ['name' => 'name', 'label' => 'Nazwa', 'required' => true, 'value' => $template->name])
        @include('partials.field', ['name' => 'code', 'label' => 'Kod', 'required' => true, 'value' => $template->code, 'hint' => 'Litery, cyfry, myślniki, np. demo.'])
        @include('partials.field', ['name' => 'subject', 'label' => 'Temat', 'required' => true, 'value' => $template->subject])
        @include('partials.field', ['name' => 'body', 'label' => 'Treść', 'type' => 'textarea', 'rows' => 18, 'required' => true, 'value' => $template->body,
            'hint' => 'Zwykły tekst. Pola w nawiasach klamrowych, np. {adres}, uzupełniają się danymi witryny (lista pod formularzem).'])
        @include('partials.field', ['name' => 'sort', 'label' => 'Kolejność', 'value' => $template->sort])
        <div class="actions">
            <button type="submit" class="btn">Zapisz</button>
            <a href="{{ route('mail-templates.index') }}">Anuluj</a>
        </div>
    </form>
    @include('mail-templates._fields')
    @if ($template->exists)
        <form method="post" action="{{ route('mail-templates.destroy', $template) }}" data-confirm="Usunąć szablon „{{ $template->name }}”?" style="margin-top:2rem">
            @csrf @method('delete')
            <button type="submit" class="btn danger">Usuń szablon</button>
        </form>
    @endif
@endsection
