@extends('layout')
@section('title', 'Korespondencja')
@section('content')
    <div class="page-head">
        <h1>Korespondencja</h1>
        <a class="btn secondary" href="{{ route('customers.index', array_filter(['env' => $filter->get('env')])) }}">Nowa wysyłka</a>
    </div>

    @include('partials.env-switch')

    @if ($campaigns->isEmpty())
        <p class="muted">Brak wysyłek{{ $filter->get('env') ? ' do witryn: '.mb_strtolower(\App\Hub\CustomerFilter::ENV[$filter->get('env')]) : '' }}. Nową zaczynasz na liście klientów.</p>
    @else
        <div class="table-wrap">
            <table>
                <caption class="sr-only">Wysyłki — {{ $campaigns->total() }} pozycji</caption>
                <thead><tr><th scope="col">Nr</th><th scope="col">Kiedy</th><th scope="col">Szablon</th><th scope="col">Kto</th><th scope="col">Wysłane</th><th scope="col">Pominięte</th><th scope="col">Błędy</th><th scope="col">Stan</th></tr></thead>
                <tbody>
                    @foreach ($campaigns as $c)
                        <tr>
                            <td><a href="{{ route('campaigns.show', $c) }}">#{{ $c->id }}</a></td>
                            <td><time datetime="{{ $c->created_at->toIso8601String() }}">{{ $c->created_at->format('d.m.Y H:i') }}</time></td>
                            <td>{{ $c->template_name }}</td>
                            <td>{{ $c->user?->name ?? '—' }}</td>
                            <td>{{ $c->sent }} z {{ $c->total - $c->skipped }}</td>
                            <td>{{ $c->skipped }}</td>
                            <td>{{ $c->failed }}</td>
                            <td><span class="status status-{{ $c->status === 'done' ? ($c->failed ? 'overdue' : 'paid') : 'pending' }}">{{ $c->statusLabel() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="pagination">{{ $campaigns->links() }}</div>
    @endif
@endsection
