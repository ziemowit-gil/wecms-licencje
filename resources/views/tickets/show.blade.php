@extends('layout')
@section('title', 'Zgłoszenie #'.$ticket->id)
@section('content')
    <p><a href="{{ route('tickets.index') }}">← Helpdesk</a></p>
    <div class="page-head">
        <h1>#{{ $ticket->id }} {{ $ticket->subject }}</h1>
        <p class="dot {{ $ticket->statusDot() }}">{{ $ticket->statusLabel() }}</p>
    </div>

    <div class="ticket-layout">
        <div class="ticket-main">
            <h2 class="sr-only">Wątek</h2>
            <ol class="thread">
                @foreach ($ticket->messages as $m)
                    @php([$fresh, $quote] = $m->splitQuote())
                    @php($htmlParts = $m->htmlParts())
                    <li class="msg msg-{{ $m->type }}" id="w{{ $m->id }}">
                        <article aria-labelledby="w{{ $m->id }}-h">
                            <header class="msg-head">
                                <h3 id="w{{ $m->id }}-h" class="sub-h">{{ $m->typeLabel() }}</h3>
                                <time datetime="{{ $m->created_at->toIso8601String() }}" class="muted">{{ $m->created_at->format('d.m.Y H:i') }}</time>
                            </header>
                            @if ($m->type === 'incoming')
                                <p class="muted msg-meta">Od: {{ $m->from_email }}@if ($m->cc) · DW: {{ $m->cc }}@endif</p>
                            @elseif ($m->isOutgoing())
                                <p class="msg-meta">
                                    <span class="muted">Do: {{ $m->to_email }} ·</span>
                                    @php([$dLabel, $dDot] = \App\Models\TicketMessage::DELIVERY[$m->delivery] ?? ['—', 'dot-muted'])
                                    <span class="dot {{ $dDot }}">{{ $dLabel }}@if ($m->sent_at) {{ $m->sent_at->format('d.m.Y H:i') }}@endif</span>
                                </p>
                                @if ($m->delivery === 'failed')
                                    <p class="error-text">{{ $m->error }}</p>
                                    <form method="post" action="{{ route('tickets.retry', $m) }}" class="inline-form">
                                        @csrf
                                        <button type="submit" class="btn secondary">Wyślij ponownie</button>
                                    </form>
                                @endif
                            @endif
                            @if ($htmlParts && $htmlParts[0] !== '')
                                {{-- HTML oczyszczony przez HtmlSanitizer (bez skryptów, stylów, obrazków i atrybutów on*). --}}
                                <div class="msg-html">{!! $htmlParts[0] !!}</div>
                                @if ($htmlParts[1])
                                    <details class="msg-quote">
                                        <summary>Pokaż cytowaną treść</summary>
                                        <div class="msg-html">{!! $htmlParts[1] !!}</div>
                                    </details>
                                @endif
                            @else
                                <div class="msg-body">{{ $fresh }}</div>
                                @if ($quote)
                                    <details class="msg-quote">
                                        <summary>Pokaż cytowaną treść</summary>
                                        <div class="msg-body">{{ $quote }}</div>
                                    </details>
                                @endif
                            @endif
                            @if ($m->attachments->isNotEmpty())
                                <ul class="msg-files" aria-label="Załączniki">
                                    @foreach ($m->attachments as $a)
                                        <li><a href="{{ route('tickets.attachment', $a) }}">{{ $a->filename }}</a> <span class="muted">({{ $a->sizeLabel() }})</span></li>
                                    @endforeach
                                </ul>
                            @endif
                        </article>
                    </li>
                @endforeach
            </ol>

            <section class="card" aria-labelledby="reply-h">
                <h2 id="reply-h" class="sub-h">Odpowiedz klientowi</h2>
                <form method="post" action="{{ route('tickets.reply', $ticket) }}">
                    @csrf
                    @include('partials.field', ['name' => 'body', 'id' => 'reply-body', 'label' => 'Treść odpowiedzi do '.$ticket->requester_email, 'type' => 'textarea', 'rows' => 8,
                        'hint' => 'Podpis i numer zgłoszenia dodamy sami. Odpowiedź wysyła cron w ciągu minuty. Pasek narzędzi edytora: Alt+F10.'])
                    <div class="actions">
                        <div class="field" style="margin:0">
                            <label for="reply-status">Stan po wysłaniu</label>
                            <select id="reply-status" name="status">
                                @foreach (\App\Models\Ticket::STATUSES as $key => [$label])
                                    <option value="{{ $key }}" @selected(old('status', 'pending') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button type="submit" class="btn" style="align-self:flex-end">Wyślij odpowiedź</button>
                    </div>
                </form>
            </section>

            <section class="card" aria-labelledby="note-h" style="margin-top:1rem">
                <h2 id="note-h" class="sub-h">Notatka wewnętrzna</h2>
                <form method="post" action="{{ route('tickets.note', $ticket) }}">
                    @csrf
                    @include('partials.field', ['name' => 'note', 'label' => 'Treść notatki', 'type' => 'textarea', 'rows' => 3, 'hint' => 'Widzi ją tylko zespół, nie trafia do klienta. Pasek narzędzi edytora: Alt+F10.'])
                    <button type="submit" class="btn secondary">Dodaj notatkę</button>
                </form>
            </section>
        </div>

        <aside class="ticket-side" aria-label="Szczegóły zgłoszenia">
            <section class="card">
                <h2 class="sub-h">Zgłaszający</h2>
                <p>{{ $ticket->requester_name ?? '—' }}<br><a href="mailto:{{ $ticket->requester_email }}">{{ $ticket->requester_email }}</a></p>
                <dl class="details">
                    <dt>Klient</dt><dd>@if ($ticket->customer)<a href="{{ route('customers.show', $ticket->customer) }}">{{ $ticket->customer->name }}</a>@else nieprzypisany @endif</dd>
                    <dt>Witryna</dt><dd>@if ($ticket->site)<a href="{{ route('sites.show', $ticket->site) }}">{{ $ticket->site->domain }}</a>@else — @endif</dd>
                    <dt>Usługa</dt><dd>{{ $ticket->subscription ? $ticket->subscription->product?->name.' — '.$ticket->subscription->site?->domain : '—' }}</dd>
                    <dt>Założone</dt><dd>{{ $ticket->created_at->format('d.m.Y H:i') }}</dd>
                    @if ($ticket->closed_at)<dt>Zamknięte</dt><dd>{{ $ticket->closed_at->format('d.m.Y H:i') }}</dd>@endif
                </dl>
            </section>

            <section class="card">
                <h2 class="sub-h">Stan</h2>
                <form method="post" action="{{ route('tickets.status', $ticket) }}" class="actions">
                    @csrf
                    @foreach (\App\Models\Ticket::STATUSES as $key => [$label])
                        @if ($key !== $ticket->status)
                            <button type="submit" name="status" value="{{ $key }}" class="btn secondary">{{ $key === 'closed' ? 'Zamknij' : ($key === 'open' ? 'Otwórz ponownie' : 'Oznacz: czeka na klienta') }}</button>
                        @endif
                    @endforeach
                </form>
            </section>

            <section class="card">
                <h2 class="sub-h">Przypisanie</h2>
                <form method="post" action="{{ route('tickets.assign', $ticket) }}">
                    @csrf
                    @include('partials.field', ['name' => 'customer_id', 'label' => 'Klient', 'type' => 'select', 'options' => $customers, 'placeholder' => '— nieprzypisany —', 'value' => $ticket->customer_id])
                    @include('partials.field', ['name' => 'site_id', 'label' => 'Witryna', 'type' => 'select', 'options' => $sites, 'placeholder' => '— brak —', 'value' => $ticket->site_id,
                        'hint' => $ticket->customer ? 'Witryny tego klienta.' : 'Witryna podpowie klienta.'])
                    @include('partials.field', ['name' => 'subscription_id', 'label' => 'Usługa', 'type' => 'select', 'options' => $subscriptions, 'placeholder' => '— brak —', 'value' => $ticket->subscription_id,
                        'hint' => $subscriptions->isEmpty() ? 'Usługi pojawią się po przypisaniu klienta z witrynami.' : 'Gdy zgłoszenie dotyczy innej usługi niż sama witryna (hosting, opieka, moduł).'])
                    <button type="submit" class="btn secondary">Zapisz przypisanie</button>
                </form>
                <p class="hint">Kolejne wiadomości z adresu {{ $ticket->requester_email }} trafią do tego samego klienta.</p>
            </section>

            @if ($others->isNotEmpty())
                <section class="card">
                    <h2 class="sub-h">Inne zgłoszenia</h2>
                    <ul class="plain-list">
                        @foreach ($others as $o)
                            <li><a href="{{ route('tickets.show', $o) }}">#{{ $o->id }} {{ $o->subject }}</a><br><span class="dot {{ $o->statusDot() }}">{{ $o->statusLabel() }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </aside>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/ckeditor5/ckeditor.js') }}"></script>
<script src="{{ asset('vendor/ckeditor5/translations/pl.js') }}"></script>
<script>
// CKEditor 5 w polach odpowiedzi i notatki. Bez skryptu zostaje zwykłe pole tekstowe (serwer zamienia tekst na akapity).
document.querySelectorAll('#reply-body, #f-note').forEach(function (textarea) {
    if (!window.ClassicEditor) return;
    var label = document.querySelector('label[for="' + textarea.id + '"]');
    var describedBy = textarea.getAttribute('aria-describedby');
    ClassicEditor.create(textarea, {
        language: 'pl',
        toolbar: ['bold', 'italic', 'link', '|', 'bulletedList', 'numberedList', 'blockQuote', '|', 'undo', 'redo'],
        removePlugins: ['CKFinder', 'CKFinderUploadAdapter', 'EasyImage', 'CloudServices', 'CKBox', 'Image', 'ImageCaption', 'ImageStyle',
            'ImageToolbar', 'ImageUpload', 'PictureEditing', 'MediaEmbed', 'Table', 'TableToolbar'],
        link: { defaultProtocol: 'https://' }
    }).then(function (editor) {
        var view = editor.editing.view;
        view.change(function (writer) {
            var root = view.document.getRoot();
            if (label) writer.setAttribute('aria-label', label.textContent.trim(), root);
            if (describedBy) writer.setAttribute('aria-describedby', describedBy, root);
            if (textarea.getAttribute('aria-invalid')) writer.setAttribute('aria-invalid', 'true', root);
        });
        if (label) label.addEventListener('click', function () { editor.editing.view.focus(); });
        textarea.form.addEventListener('submit', function () { editor.updateSourceElement(); });
    }).catch(function (error) { console.error(error); });
});
</script>
@endpush
