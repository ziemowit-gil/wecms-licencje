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

    <div class="card">
        <dl class="details">
            <dt>Do</dt><dd>{{ $site->customer->email ?: 'klient nie ma adresu e-mail' }}</dd>
        </dl>
        <div class="field">
            <label for="mail-subject">Temat</label>
            <input id="mail-subject" type="text" value="{{ $mail['subject'] }}" readonly>
        </div>
        <div class="field">
            <label for="mail-body">Treść</label>
            <textarea id="mail-body" rows="22" readonly>{{ $mail['body'] }}</textarea>
        </div>
        <div class="actions">
            <button type="button" class="btn" data-copy="mail-body">Kopiuj treść</button>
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
document.querySelectorAll('[data-copy]').forEach(function (button) {
    button.addEventListener('click', function () {
        var field = document.getElementById(button.dataset.copy), status = document.getElementById('copy-status');
        var done = function () { status.textContent = button.dataset.copy === 'mail-body' ? 'Skopiowano treść.' : 'Skopiowano temat.'; };
        if (navigator.clipboard) { navigator.clipboard.writeText(field.value).then(done); }
        else { field.select(); document.execCommand('copy'); done(); }
    });
});
</script>
@endpush
