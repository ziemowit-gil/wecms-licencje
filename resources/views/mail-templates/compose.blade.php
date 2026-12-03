@extends('layout')
@section('title', $template->name.' — '.$site->name)
@section('content')
    <p><a href="{{ route('sites.show', $site) }}">← {{ $site->name }}</a></p>
    <div class="page-head">
        <h1>{{ $template->name }}</h1>
        <a class="btn secondary" href="{{ route('mail-templates.edit', $template) }}">Edytuj szablon</a>
    </div>

    @if ($mail['missing'])
        <div class="alert error" role="alert">
            Brakuje danych dla pól:
            @foreach ($mail['missing'] as $field)<code>{{ '{'.$field.'}' }}</code> ({{ \App\Hub\MailTemplates::FIELDS[$field] ?? $field }})@if (! $loop->last), @endif @endforeach.
            W treści zostały nawiasy, uzupełnij je przed wysłaniem.
        </div>
    @endif
    @if (preg_match('/\{(login|haslo|konta)\}/', $template->body.$template->subject))
        <div class="card" style="margin-bottom:1rem">
            <p style="margin-top:0">
                @if (array_intersect(['login', 'haslo', 'konta'], $mail['missing']))
                    Brakuje danych wersji demo albo kont w CMS. Uzupełnij je; mail uzupełni się sam. Istniejące dane zostaną bez zmian.
                @else
                    Dane wersji demo i konta są gotowe. Uzupełnianie dodaje tylko brakujące konta, istniejących haseł nie zmienia.
                @endif
            </p>
            <div class="actions">
                <form method="post" action="{{ route('sites.demo-generate', $site) }}" class="inline-form">
                    @csrf
                    <input type="hidden" name="mail" value="{{ $template->id }}">
                    <button type="submit" class="btn {{ $mail['missing'] ? '' : 'secondary' }}">Uzupełnij dane wersji demo i konta</button>
                </form>
                @if ($site->demo_password_hash)
                    <form method="post" action="{{ route('sites.demo-generate', $site) }}" class="inline-form"
                          data-confirm="Wygenerować NOWE hasła wersji demo i wszystkich kont demo? Obecne przestaną działać.">
                        @csrf
                        <input type="hidden" name="mail" value="{{ $template->id }}">
                        <input type="hidden" name="nowe" value="1">
                        <button type="submit" class="link-btn danger">Nowe hasła</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    <div class="card">
        <dl class="details">
            <dt>Do</dt><dd>{{ $site->customer->email ?: 'klient nie ma adresu e-mail' }}</dd>
        </dl>
        <div class="field">
            <label for="mail-subject">Temat</label>
            <input id="mail-subject" type="text" value="{{ $mail['subject'] }}" readonly>
        </div>
        <h2 id="mail-preview-h" style="font-size:1rem;margin-bottom:.4rem">Treść</h2>
        <div id="mail-html" aria-labelledby="mail-preview-h" style="border:2px solid #d8d6cf;border-radius:8px;padding:1rem;background:#fff;overflow-x:auto">{!! $mail['html'] !!}</div>
        <details style="margin-top:.75rem">
            <summary>Wersja tekstowa</summary>
            <label for="mail-body" class="sr-only">Treść tekstowa</label>
            <textarea id="mail-body" rows="22" readonly style="font-family:ui-monospace,Menlo,Consolas,monospace;margin-top:.5rem">{{ $mail['body'] }}</textarea>
        </details>
        <div class="actions" style="margin-top:1rem">
            <button type="button" class="btn" data-copy-html>Kopiuj treść z tabelą</button>
            <button type="button" class="btn secondary" data-copy="mail-body">Kopiuj jako tekst</button>
            <button type="button" class="btn secondary" data-copy="mail-subject">Kopiuj temat</button>
            @if ($site->customer->email)
                <a class="btn secondary" href="mailto:{{ $site->customer->email }}?subject={{ rawurlencode($mail['subject']) }}&amp;body={{ rawurlencode($mail['body']) }}">Otwórz w programie pocztowym</a>
            @endif
        </div>
        <p class="muted" role="status" aria-live="polite" id="copy-status"></p>
    </div>

    @if ($templates->count() > 1)
        <h2>Inne szablony</h2>
        <ul>
            @foreach ($templates as $other)
                @continue($other->is($template))
                <li><a href="{{ route('sites.mail', [$site, $other]) }}">{{ $other->name }}</a></li>
            @endforeach
        </ul>
    @endif
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-copy-html]').forEach(function (button) {
    button.addEventListener('click', function () {
        var html = document.getElementById('mail-html').innerHTML, text = document.getElementById('mail-body').value, status = document.getElementById('copy-status');
        if (window.ClipboardItem && navigator.clipboard && navigator.clipboard.write) {
            navigator.clipboard.write([new ClipboardItem({
                'text/html': new Blob([html], { type: 'text/html' }),
                'text/plain': new Blob([text], { type: 'text/plain' })
            })]).then(function () { status.textContent = 'Skopiowano treść z tabelą. Wklej ją w nowej wiadomości.'; });
        } else {
            var range = document.createRange(); range.selectNodeContents(document.getElementById('mail-html'));
            var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(range); document.execCommand('copy'); sel.removeAllRanges();
            status.textContent = 'Skopiowano treść z tabelą.';
        }
    });
});
document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
        var field = document.getElementById(button.dataset.copy), status = document.getElementById('copy-status');
        var done = function () { status.textContent = button.dataset.copy === 'mail-body' ? 'Skopiowano treść jako tekst.' : 'Skopiowano temat.'; };
        if (navigator.clipboard) { navigator.clipboard.writeText(field.value).then(done); }
        else { field.select(); document.execCommand('copy'); done(); }
    });
});
</script>
@endpush
