{{-- Przełączniki „Produkcja” / „Demo” (GET, zachowują pozostałe filtry). Ostatniego włączonego nie da się wyłączyć. --}}
<form method="get" class="env-switch" aria-label="Rodzaj witryn">
    @foreach ($filter->values as $k => $v)
        @continue($k === 'env')
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
    @foreach (\App\Hub\CustomerFilter::ENV as $env => $label)
        @php($next = $filter->envToggled($env))
        <button type="submit" name="env" value="{{ $next }}" class="env-toggle" aria-pressed="{{ $filter->envOn($env) ? 'true' : 'false' }}"
                @disabled($next === null) @if ($next === null) title="Co najmniej jeden przełącznik musi być włączony" @endif>
            <span class="env-track" aria-hidden="true"><span class="env-knob"></span></span>{{ $label }}
        </button>
    @endforeach
</form>
