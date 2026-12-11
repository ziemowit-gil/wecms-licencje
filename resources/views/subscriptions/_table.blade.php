{{-- Opłaty (usługi) witryny albo usługi dodatkowej: $subs, $storeUrl, $products, $emptyText, opcjonalnie $permanent. --}}
    @if ($subs->isEmpty())
        @unless ($permanent ?? false)<p class="muted">{{ $emptyText }}</p>@endunless
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Usługa</th><th scope="col">Od</th><th scope="col">Do</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">Brutto</th><th scope="col">Stan</th><th scope="col">Klucz</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
                <tbody>
                    @foreach ($subs as $sub)
                        <tr>
                            <td>{{ $sub->product->name }}<br><span class="muted">{{ $sub->product->typeLabel() }}</span></td>
                            <td>{{ $sub->starts_on->format('d.m.Y') }}</td>
                            <td>{{ $sub->expires_on?->format('d.m.Y') ?? 'bezterminowo' }}</td>
                            @if ($sub->unitPrice() === null)
                                <td colspan="2">do ustalenia</td>
                            @else
                                <td class="num-cell">{{ \App\Hub\Money::format($sub->unitPrice()) }}</td>
                                <td class="num-cell"><strong>{{ \App\Hub\Money::format($sub->unitGross()) }}</strong><br><span class="muted">VAT {{ \App\Hub\Invoicing::rateLabel($sub->product->vat_rate) }}</span></td>
                            @endif
                            <td><span class="status status-{{ $sub->status() }}">{{ $sub->statusLabel() }}</span></td>
                            <td>
                                @if ($sub->module_key)<code>{{ \Illuminate\Support\Str::limit($sub->module_key, 14) }}</code>
                                @elseif ($sub->license)<a href="{{ route('licenses.show', $sub->license) }}">klucz #{{ $sub->license->id }}</a>
                                @else — @endif
                            </td>
                            <td>
                                <a href="{{ route('subscriptions.edit', $sub) }}">Zmień<span class="sr-only"> usługę {{ $sub->product->name }}</span></a>
                                @if (! $sub->cancelled_at)
                                    <form method="post" action="{{ route('subscriptions.cancel', $sub) }}" class="inline-form"
                                          data-confirm="Zakończyć usługę „{{ $sub->product->name }}”? Licencja przestanie działać.">
                                        @csrf <button type="submit" class="link-btn danger">Zakończ<span class="sr-only"> usługę {{ $sub->product->name }}</span></button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <details class="card" style="margin-top:1rem">
        <summary><strong>Dodaj usługę bez płatności</strong> (np. licencja z umowy, okres próbny)</summary>
        <form method="post" action="{{ $storeUrl }}" novalidate style="margin-top:1rem">
            @csrf
            <div class="field">
                <label for="f-product_id">Usługa <span aria-hidden="true">*</span></label>
                <select id="f-product_id" name="product_id" required @error('product_id') aria-invalid="true" aria-describedby="f-product_id-error" @enderror>
                    <option value="">— wybierz —</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}" data-vat="{{ $p->vat_rate }}" @selected((string) old('product_id') === (string) $p->id)>{{ $p->name }} ({{ $p->price_net === null ? $p->priceLabel() : \App\Hub\Money::format($p->price_net).' netto / '.\App\Hub\Money::format($p->priceGross()).' brutto'.($p->period === 'once' ? '' : ' / '.$p->periodLabel()) }})</option>
                    @endforeach
                </select>
                @error('product_id')<span id="f-product_id-error" class="error-text">{{ $message }}</span>@enderror
            </div>
            @include('partials.field', ['name' => 'starts_on', 'label' => 'Od', 'type' => 'date', 'required' => true, 'value' => today()->toDateString()])
            @include('partials.field', ['name' => 'expires_on', 'label' => 'Do', 'type' => 'date', 'hint' => 'Puste = okres z cennika (rok / miesiąc); dla jednorazowych bezterminowo.'])
            @include('partials.price-input', ['label' => 'Cena indywidualna (zł)', 'vatFrom' => 'f-product_id', 'hint' => 'Puste = cena z cennika. Używana przy odnowieniach.'])
            @include('partials.field', ['name' => 'notes', 'label' => 'Notatka'])
            <button type="submit" class="btn">Dodaj usługę</button>
        </form>
    </details>
