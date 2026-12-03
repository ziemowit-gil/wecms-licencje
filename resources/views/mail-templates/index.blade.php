@extends('layout')
@section('title', 'Szablony maili')
@section('content')
    <div class="page-head">
        <h1>Szablony maili</h1>
        <a class="btn" href="{{ route('mail-templates.create') }}">Dodaj szablon</a>
    </div>
    <p class="muted">Gotowy mail dla klienta przygotujesz na stronie witryny (karta „Maile do klienta”). Pola w nawiasach klamrowych, np. <code>{adres}</code>, uzupełniają się danymi witryny.</p>
    @if ($templates->isEmpty())
        <p>Nie ma jeszcze szablonów.</p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Szablon</th><th scope="col">Temat</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
                <tbody>
                    @foreach ($templates as $template)
                        <tr>
                            <td>{{ $template->name }}<br><span class="muted"><code>{{ $template->code }}</code></span></td>
                            <td>{{ $template->subject }}</td>
                            <td><a href="{{ route('mail-templates.edit', $template) }}">Edytuj<span class="sr-only"> szablon {{ $template->name }}</span></a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
