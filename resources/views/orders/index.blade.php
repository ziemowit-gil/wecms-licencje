@extends('layout')
@section('title', 'Płatności')
@section('content')
    <div class="page-head"><h1>Płatności</h1></div>
    <form method="get" class="filters" aria-label="Filtruj płatności">
        <div class="field">
            <label for="status">Stan</label>
            <select id="status" name="status">
                <option value="">Wszystkie</option>
                @foreach (\App\Models\Order::STATUSES as $key => $label)
                    <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="btn secondary">Filtruj</button>
    </form>
    <p class="muted">Nową płatność tworzysz na stronie witryny. Odnowienia powstają same {{ config('hub.renewal_days') }} dni przed końcem usługi.</p>
    @include('orders.table', ['orders' => $orders, 'showSite' => true])
    <div class="pagination">{{ $orders->links() }}</div>
@endsection
