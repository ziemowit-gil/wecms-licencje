@if ($orders->isEmpty())
    <p class="muted">Brak płatności.</p>
@else
    <div class="table-wrap">
        <table>
            <thead><tr><th scope="col">Numer</th>@if ($showSite)<th scope="col">Witryna lub usługa</th>@endif<th scope="col">Data</th><th scope="col" class="num-cell">Kwota brutto</th><th scope="col">Termin</th><th scope="col">Stan</th></tr></thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><a href="{{ route('orders.show', $order) }}">{{ $order->number }}</a></td>
                        @if ($showSite)<td>{{ $order->ownerLabel() ?? '—' }}<br><span class="muted">{{ $order->customer->name }}</span></td>@endif
                        <td>{{ $order->created_at->format('d.m.Y') }}</td>
                        <td class="num-cell">{{ $order->grossLabel() }}</td>
                        <td>{{ $order->due_on?->format('d.m.Y') ?? '—' }}</td>
                        <td>
                            @if ($order->isOverdue())<span class="status status-overdue">Po terminie</span>
                            @else<span class="status status-{{ $order->status }}">{{ $order->statusLabel() }}</span>@endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
