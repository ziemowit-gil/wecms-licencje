{{-- Cena wpisywana netto albo brutto. $vat: stawka (liczba) albo null, gdy bierze ją z wybranego produktu (select z data-vat). --}}
@php($pid = $id ?? 'price')
<fieldset class="field price-input" data-price-input @isset($vat) data-vat="{{ $vat }}" @endisset @isset($vatFrom) data-vat-from="{{ $vatFrom }}" @endisset>
    <legend>{{ $label }}</legend>
    <ul class="checks inline-checks">
        <li><input type="radio" id="{{ $pid }}-net" name="price_kind" value="net" @checked(old('price_kind', 'net') === 'net')><label for="{{ $pid }}-net">netto</label></li>
        <li><input type="radio" id="{{ $pid }}-gross" name="price_kind" value="gross" @checked(old('price_kind') === 'gross')><label for="{{ $pid }}-gross">brutto</label></li>
    </ul>
    <label for="{{ $pid }}" class="sr-only">Kwota (zł)</label>
    <input id="{{ $pid }}" type="text" name="price" inputmode="decimal" value="{{ old('price', $value ?? '') }}"
        aria-describedby="{{ $pid }}-both{{ isset($hint) ? ' '.$pid.'-hint' : '' }}{{ $errors->has('price') ? ' '.$pid.'-error' : '' }}" @if ($errors->has('price')) aria-invalid="true" @endif>
    <span id="{{ $pid }}-both" class="hint" role="status" aria-live="polite"></span>
    @isset($hint)<span id="{{ $pid }}-hint" class="hint">{{ $hint }}</span>@endisset
    @error('price')<span id="{{ $pid }}-error" class="error-text">{{ $message }}</span>@enderror
</fieldset>
@once
@push('scripts')
<script>
document.querySelectorAll('[data-price-input]').forEach(function (box) {
    var input = box.querySelector('input[name=price]'), out = box.querySelector('[role=status]');
    var parse = function (v) { v = (v || '').replace(/[\s zł]/g, '').replace(',', '.'); return v === '' || isNaN(parseFloat(v)) ? null : Math.round(parseFloat(v) * 100); };
    var fmt = function (g) { return (g / 100).toLocaleString('pl-PL', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' zł'; };
    var rate = function () {
        if (box.dataset.vatFrom) { var s = document.getElementById(box.dataset.vatFrom), o = s && s.options[s.selectedIndex]; return o && o.dataset.vat !== undefined ? parseInt(o.dataset.vat, 10) : null; }
        return box.dataset.vat !== undefined ? parseInt(box.dataset.vat, 10) : null;
    };
    var gross = function () { return box.querySelector('input[value=gross]').checked; };
    function update() {
        var a = parseFloat(parse(input.value)), r = rate();
        if (isNaN(a) || r === null || isNaN(r)) { out.textContent = ''; return; }
        var net = gross() ? Math.round(a * 100 / (100 + r)) : a;
        out.textContent = 'Netto ' + fmt(net) + ', brutto ' + fmt(gross() ? a : Math.round(net * (100 + r) / 100)) + ' (VAT ' + r + '%).';
    }
    input.addEventListener('input', update);
    box.querySelectorAll('input[name=price_kind]').forEach(function (el) {
        el.addEventListener('change', function () {
            var a = parse(input.value), r = rate();
            if (a !== null && r !== null && !isNaN(r)) {
                var v = el.value === 'gross' ? Math.round(a * (100 + r) / 100) : Math.round(a * 100 / (100 + r));
                input.value = (v / 100).toFixed(2).replace('.', ',');
            }
            update();
        });
    });
    if (box.dataset.vatFrom) { var s = document.getElementById(box.dataset.vatFrom); if (s) s.addEventListener('change', update); }
    update();
});
</script>
@endpush
@endonce
