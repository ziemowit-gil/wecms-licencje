@extends('layout')
@section('title', $site->name)
@section('content')
    <div class="page-head">
        <h1>{{ $site->name }}</h1>
        <div class="actions">
            @if ($site->api_token_hash && ! $site->isSelfAdmin())
                <form method="post" action="{{ route('sites.admin-login', $site) }}" target="_blank" class="inline-form">
                    @csrf
                    <button type="submit" class="btn">Zaloguj do panelu CMS<span class="sr-only"> (otwiera nową kartę)</span></button>
                </form>
            @endif
            <a class="btn secondary" href="{{ route('sites.summary', $site) }}" target="_blank" rel="noopener">Zestawienie<span class="sr-only"> (nowa karta)</span></a>
            <a class="btn secondary" href="{{ route('sites.edit', $site) }}">Edytuj dane</a>
            <form method="post" action="{{ route('sites.package', $site) }}" class="inline-form">
                @csrf
                <button type="submit" class="btn secondary">Wydaj paczkę</button>
            </form>
            @unless ($site->permanent)<a class="btn" href="{{ route('orders.create', ['site' => $site->id]) }}">Nowa płatność</a>@endunless
        </div>
    </div>

    @if ($newToken)
        <div class="alert ok" role="status">
            <p>Token API witryny (pokazujemy go tylko raz — skopiuj teraz):</p>
            <p class="key-box" id="new-token">{{ $newToken }}</p>
            <p>W CMS: <strong>System → Licencje i płatności → Połącz</strong> i wklej token. Albo w <code>.env</code> instalacji:
                <code>WECMS_HUB_TOKEN={{ $newToken }}</code>, potem <code>php84 artisan wecms-hub:sync</code>.</p>
        </div>
    @endif

    @php($issues = $site->issues())
    @php($http = $site->health['http'] ?? null)
    @php($nextSub = $site->subscriptions->whereNull('cancelled_at')->whereNotNull('expires_on')->sortBy('expires_on')->first())
    <ul class="summary" aria-label="Najważniejsze">
        <li>
            <span class="summary-label">Połączenie z CMS</span>
            <span class="dot dot-{{ $site->connectionState() === 'connected' ? 'ok' : 'warn' }}">{{ $site->connectionLabel() }}</span>
        </li>
        <li>
            <span class="summary-label">Strona</span>
            <span class="dot dot-{{ $http === null ? 'muted' : (($http >= 200 && $http < 400) || $http === 401 ? 'ok' : 'danger') }}">{{ $site->health ? \App\Hub\SiteHealth::httpLabel($http) : 'jeszcze nie sprawdzona' }}</span>
        </li>
        <li>
            <span class="summary-label">Wersja demo</span>
            @if (! $site->demo_login || ! $site->demo_enabled)
                <span class="dot dot-muted">wyłączona</span>
            @elseif ($site->demoExpired())
                <span class="dot dot-danger">straciła ważność {{ $site->demo_until->format('d.m.Y') }}</span>
            @elseif ($site->demo_until)
                <span class="dot dot-{{ today()->diffInDays($site->demo_until) < 7 ? 'warn' : 'ok' }}">ważna do {{ $site->demo_until->format('d.m.Y') }}</span>
            @else
                <span class="dot dot-ok">włączona, bez terminu</span>
            @endif
        </li>
        <li>
            <span class="summary-label">Usługi</span>
            @if ($site->permanent)
                <span class="dot dot-ok">pełna wersja na stałe</span>
            @elseif ($nextSub)
                <span class="dot dot-{{ ['expired' => 'danger', 'expiring' => 'warn'][$nextSub->status()] ?? 'ok' }}">najbliższy koniec {{ $nextSub->expires_on->format('d.m.Y') }}</span>
            @else
                <span class="dot dot-muted">brak usług z terminem</span>
            @endif
        </li>
    </ul>

    <nav class="section-nav" aria-label="Sekcje karty witryny">
        <a href="#dane-h">Dane</a>
        <a href="#stan-h">Połączenie i stan</a>
        <a href="#demo-h">Wersja demo</a>
        <a href="#mails-h">Maile do klienta</a>
        <a href="#uslugi">Usługi i licencje</a>
        <a href="#samodzielna">Samodzielna administracja</a>
        <a href="#paczka">Paczka</a>
        <a href="#klucze">Klucze</a>
        <a href="#platnosci">Płatności</a>
    </nav>

    <div class="two-col">
        <section class="card" aria-labelledby="dane-h">
            <h2 id="dane-h" style="margin-top:0">Dane</h2>
            <dl class="details">
                <dt>Klient</dt><dd><a href="{{ route('customers.show', $site->customer) }}">{{ $site->customer->name }}</a></dd>
                <dt>Domena</dt><dd><a href="https://{{ $site->domain }}" rel="noopener">{{ $site->domain }}</a></dd>
                @if ($site->permanent)<dt>Wersja</dt><dd>Pełna na stałe — nasza instalacja, bez licencji i płatności</dd>@endif
                <dt>Hosting</dt><dd>{{ $site->hostingLabel() }}@if ($site->server) — {{ $site->server }}@endif</dd>
                @if ($site->path)<dt>Katalog</dt><dd><code class="wrap">{{ $site->path }}</code></dd>@endif
                <dt>BIP podmiotu</dt><dd>{{ $site->bip_enabled ? 'uruchomiony' : 'nieaktywny' }}</dd>
                @if ($site->branch)<dt>Gałąź</dt><dd>{{ $site->branch }}</dd>@endif
                @if ($site->notes)<dt>Notatki</dt><dd>{!! nl2br(e($site->notes)) !!}</dd>@endif
            </dl>
        </section>

        <section class="card" aria-labelledby="stan-h">
            <h2 id="stan-h" style="margin-top:0">Połączenie i stan instalacji</h2>
            @if ($issues)
                <ul class="issues">
                    @foreach ($issues as $issue)
                        <li class="lvl-{{ $issue['level'] }}"><strong>{{ ['error' => 'Błąd', 'warn' => 'Uwaga', 'info' => 'Informacja'][$issue['level']] }}:</strong> {{ $issue['text'] }}</li>
                    @endforeach
                </ul>
            @else
                <p class="dot dot-ok">Wszystko w porządku.</p>
            @endif
            <dl class="details">
                <dt>Ostatni kontakt</dt><dd>{{ $site->last_seen_at?->format('d.m.Y H:i') ?? '—' }}</dd>
                @if (! empty($site->last_report['cms_version']))<dt>Wersja weCMS</dt><dd>{{ $site->last_report['cms_version'] }}@if (\App\Hub\SiteHealth::latestVersion()) <span class="muted">(najnowsza {{ \App\Hub\SiteHealth::latestVersion() }})</span>@endif</dd>@endif
                @foreach (['edition' => 'Edycja', 'edition_reason' => 'Skąd edycja', 'template' => 'Szablon', 'branch' => 'Gałąź w CMS', 'php' => 'PHP'] as $k => $label)
                    @if (! empty($site->last_report[$k]))<dt>{{ $label }}</dt><dd>{{ $site->last_report[$k] }}</dd>@endif
                @endforeach
                @if (! empty($site->last_report['modules']))<dt>Aktywne moduły</dt><dd>{{ implode(', ', $site->last_report['modules']) }}</dd>@endif
                @if ($site->health)
                    <dt>Strona</dt><dd>{{ \App\Hub\SiteHealth::httpLabel($http) }}@if (! empty($site->health['ms'])), {{ $site->health['ms'] }} ms @endif</dd>
                    <dt>Certyfikat SSL</dt><dd>{{ ! empty($site->health['ssl_expires_at']) ? 'ważny do '.date('d.m.Y', strtotime($site->health['ssl_expires_at'])) : '—' }}</dd>
                    <dt>Sprawdzono</dt><dd>{{ $site->health_checked_at?->format('d.m.Y H:i') }}</dd>
                @endif
                <dt>Token API</dt><dd>{{ $site->token_hint ? 'kończy się na …'.$site->token_hint : 'brak' }}</dd>
                @php($siteTickets = $site->tickets()->active()->count())
                <dt>Zgłoszenia</dt><dd><a href="{{ route('tickets.index', ['stan' => 'aktywne', 'witryna' => $site->id]) }}">aktywne: {{ $siteTickets }}</a></dd>
                @if ($site->customer->helpdesk)
                    <dt>FreeScout</dt><dd><a href="{{ route('customers.show', $site->customer) }}">{{ $site->customer->helpdesk['code'] }}</a>, otwarte zgłoszenia: {{ $site->customer->openTickets() }}</dd>
                @endif
            </dl>
            <div class="actions" style="margin-top:1rem">
                <form method="post" action="{{ route('sites.check', $site) }}" class="inline-form">
                    @csrf
                    <button type="submit" class="btn secondary">Sprawdź teraz</button>
                </form>
                <form method="post" action="{{ route('sites.token', $site) }}" class="inline-form"
                      @if ($site->api_token_hash) data-confirm="Nowy token unieważni obecny (…{{ $site->token_hint }}). CMS trzeba będzie połączyć ponownie. Kontynuować?" @endif>
                    @csrf
                    <button type="submit" class="btn secondary">{{ $site->api_token_hash ? 'Wygeneruj nowy token' : 'Wygeneruj token API' }}</button>
                </form>
            </div>
        </section>
    </div>

    <section aria-labelledby="tickets-h" style="margin-top:1rem">
        <h2 id="tickets-h">Zgłoszenia</h2>
        @php($siteTicketList = $site->tickets()->with('customer', 'subscription.product')->limit(10)->get())
        @if ($siteTicketList->isEmpty())
            <p class="muted">Brak zgłoszeń dotyczących tej witryny.</p>
        @else
            @include('tickets._table', ['tickets' => $siteTicketList, 'caption' => 'Zgłoszenia dotyczące witryny', 'hideCustomer' => true])
            <p><a href="{{ route('tickets.index', ['stan' => 'wszystkie', 'witryna' => $site->id]) }}">Wszystkie zgłoszenia witryny</a></p>
        @endif
    </section>

    <section class="card" aria-labelledby="demo-h" style="margin-top:1rem">
        <h2 id="demo-h" style="margin-top:0">Wersja demo</h2>
        <p class="muted">Odwiedzający widzi stronę „To jest wersja demo” i wpisuje login i hasło. Po terminie widzi „Demo straciło ważność”.
            Zmiany CMS pobiera od razu albo przy najbliższej synchronizacji.</p>
        <div class="two-col">
            <div>
                <h3 class="sub-h">Dostęp</h3>
                @if ($site->demo_login)
                    <dl class="details">
                        <dt>Stan</dt><dd>
                            @if (! $site->demo_enabled)
                                <span class="dot dot-muted">wyłączona</span>
                            @elseif ($site->demoExpired())
                                <span class="dot dot-danger">straciła ważność</span>
                            @else
                                <span class="dot dot-ok">włączona</span>
                            @endif
                            @if (isset($site->last_report['demo_gate'])) <span class="muted">(CMS: {{ $site->last_report['demo_gate'] ? 'strona logowania działa' : 'bez logowania' }})</span>@endif
                        </dd>
                        <dt>Ważna do</dt><dd>
                            @if (! $site->demo_until)
                                bez terminu
                            @elseif ($site->demoExpired())
                                <strong style="color:var(--danger)">{{ $site->demo_until->format('d.m.Y') }}</strong>
                            @else
                                <strong>{{ $site->demo_until->format('d.m.Y') }}</strong> <span class="muted">(zostało dni: {{ (int) today()->diffInDays($site->demo_until) + 1 }})</span>
                            @endif
                        </dd>
                        <dt>Login</dt><dd><code>{{ $site->demo_login }}</code></dd>
                        <dt>Hasło</dt><dd><span data-mask aria-hidden="true">••••••••</span><code data-secret hidden>{{ $site->demo_password }}</code>
                            <button type="button" class="link-btn" data-reveal aria-pressed="false" style="margin-left:.5rem">Pokaż hasło</button></dd>
                        <dt>Pasek na stronie</dt><dd>{{ filled($site->demo_bar) ? '„'.$site->demo_bar.'”' : 'bez paska' }}</dd>
                    </dl>

                    <form method="post" action="{{ route('sites.demo-extend', $site) }}" novalidate class="extend-box">
                        @csrf
                        <h3 class="sub-h" style="margin-top:0">Przedłuż dostęp</h3>
                        <div class="actions">
                            <button type="submit" class="btn secondary" name="mode" value="7">+7 dni</button>
                            <button type="submit" class="btn secondary" name="mode" value="14">+14 dni</button>
                            <button type="submit" class="btn secondary" name="mode" value="month">+1 miesiąc</button>
                        </div>
                        <div class="actions" style="margin-top:.75rem;align-items:flex-end">
                            <div>
                                <label for="demo_until"><strong>Albo do dnia</strong></label><br>
                                <input type="date" id="demo_until" name="demo_until" min="{{ today()->toDateString() }}"
                                       value="{{ old('demo_until', $site->demo_until?->toDateString()) }}" aria-describedby="demo-extend-hint @error('demo_until') demo-until-error @enderror"
                                       @error('demo_until') aria-invalid="true" @enderror>
                                @error('demo_until')<span id="demo-until-error" class="error-text">{{ $message }}</span>@enderror
                            </div>
                            <button type="submit" class="btn secondary" name="mode" value="date">Ustaw datę</button>
                        </div>
                        <p class="muted" id="demo-extend-hint" style="margin:.75rem 0 0">Od obecnego terminu, a gdy minął albo go nie ma — od dziś.
                            Mail dostaje klient{{ $site->customer?->email ? ' ('.$site->customer->email.')' : ' (brak adresu e-mail klienta)' }} i administrator.</p>
                    </form>
                @else
                    <p class="muted">Wersja demo nie jest jeszcze ustawiona. Wpisz login i hasło obok.</p>
                @endif
            </div>

            <form method="post" action="{{ route('sites.demo', $site) }}" novalidate>
                @csrf
                <h3 class="sub-h">Dane logowania i pasek</h3>
                <ul class="checks"><li><input type="checkbox" id="demo_enabled" name="demo_enabled" value="1" @checked(old('demo_enabled', $site->demo_login ? $site->demo_enabled : true))><label for="demo_enabled">Wymagaj logowania do wersji demo</label></li></ul>
                @include('partials.field', ['name' => 'demo_login', 'label' => 'Login', 'required' => true, 'value' => $site->demo_login, 'autocomplete' => 'off'])
                @include('partials.field', ['name' => 'demo_password', 'label' => $site->demo_login ? 'Nowe hasło' : 'Hasło', 'required' => ! $site->demo_login, 'autocomplete' => 'new-password',
                    'hint' => $site->demo_login ? 'Puste = bez zmiany. Co najmniej 6 znaków.' : 'Co najmniej 6 znaków.'])
                @include('partials.field', ['name' => 'demo_bar', 'label' => 'Napis paska na górze strony', 'value' => $site->demo_login ? $site->demo_bar : 'Wersja demo',
                    'hint' => 'Żółty pasek nad nagłówkiem każdej strony CMS. Puste = bez paska.'])
                <button type="submit" class="btn">Zapisz dane wersji demo</button>
            </form>
        </div>

        <h3 class="sub-h" style="margin-top:1.5rem">Konta demo w panelu CMS</h3>
        @if ($site->demo_accounts)
            <div class="table-wrap">
                <table>
                    <caption class="sr-only">Konta demo w panelu CMS</caption>
                    <thead><tr><th scope="col">Rola</th><th scope="col">Login (e-mail)</th><th scope="col">Hasło</th></tr></thead>
                    <tbody>
                        @foreach ($site->demo_accounts as $account)
                            <tr>
                                <td>{{ $account['label'] }}</td>
                                <td><code>{{ $account['email'] }}</code></td>
                                <td><span data-mask aria-hidden="true">••••••••</span><code data-secret hidden>{{ $account['password'] }}</code>
                                    <button type="button" class="link-btn" data-reveal aria-pressed="false" style="margin-left:.5rem">Pokaż hasło</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @elseif (is_array($site->demo_accounts))
            <p class="muted">Konta demo są wyłączone.</p>
        @else
            <p class="muted">Brak kont demo. Zaznacz role i kliknij „Uzupełnij”.</p>
        @endif
        <form method="post" action="{{ route('sites.demo-generate', $site) }}" style="margin-top:1rem">
            @csrf
            <input type="hidden" name="roles_sent" value="1">
            <fieldset style="border:0;padding:0;margin:0">
                <legend><strong>Role kont demo</strong></legend>
                @php($chosen = $site->demo_accounts ? array_column($site->demo_accounts, 'role') : array_keys($site->demoRoles()))
                <ul class="checks" style="columns:2 14rem">
                    @foreach ($site->demoRoles() as $role => $label)
                        <li><input type="checkbox" id="role-{{ $role }}" name="roles[]" value="{{ $role }}" @checked(in_array($role, $chosen, true))><label for="role-{{ $role }}">{{ $label }}</label></li>
                    @endforeach
                </ul>
            </fieldset>
            <button type="submit" class="btn secondary">Uzupełnij dane wersji demo i konta</button>
            <span class="muted">Istniejący login, hasło i konta zostają bez zmian; dochodzą tylko brakujące. Odznaczona rola = konto wyłączone w CMS.</span>
        </form>
        <div class="actions" style="margin-top:.75rem">
            @if ($site->demo_password_hash)
                <form method="post" action="{{ route('sites.demo-generate', $site) }}" class="inline-form"
                      data-confirm="Wygenerować NOWE hasła wersji demo i wszystkich kont demo? Obecne przestaną działać, CMS dostanie zmianę od razu.">
                    @csrf <input type="hidden" name="nowe" value="1">
                    <button type="submit" class="link-btn danger">Wygeneruj nowe hasła</button>
                </form>
            @endif
            @if ($site->demo_accounts)
                <form method="post" action="{{ route('sites.demo-accounts-disable', $site) }}" class="inline-form"
                      data-confirm="Wyłączyć wszystkie konta demo w CMS (np. przed uruchomieniem strony)?">
                    @csrf <button type="submit" class="link-btn danger">Wyłącz konta demo</button>
                </form>
            @endif
        </div>
    </section>

    <section class="card" aria-labelledby="mails-h" style="margin-top:1rem">
        <h2 id="mails-h" style="margin-top:0">Maile do klienta</h2>
        @if ($mailTemplates->isEmpty())
            <p class="muted">Nie ma szablonów. <a href="{{ route('mail-templates.create') }}">Dodaj szablon maila</a>.</p>
        @else
            <p class="muted">Gotowy mail z danymi tej witryny (adres, dane wersji demo, ostatnia płatność do zapłaty) do skopiowania albo otwarcia w programie pocztowym.</p>
            <ul class="actions" style="list-style:none;padding:0;display:flex;flex-wrap:wrap;gap:.5rem">
                @foreach ($mailTemplates as $mailTemplate)
                    <li><a class="btn secondary" href="{{ route('sites.mail', [$site, $mailTemplate]) }}">{{ $mailTemplate->name }}</a></li>
                @endforeach
            </ul>
        @endif
    </section>

    <h2 id="uslugi">Usługi i licencje</h2>
    @if ($site->permanent)
        <p>Pełna wersja na stałe: to nasza instalacja, nie potrzebuje licencji ani odnowień.</p>
    @endif
    @if ($site->subscriptions->isEmpty())
        @unless ($site->permanent)<p class="muted">Witryna nie ma jeszcze usług.</p>@endunless
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Usługa</th><th scope="col">Od</th><th scope="col">Do</th><th scope="col" class="num-cell">Netto</th><th scope="col" class="num-cell">Brutto</th><th scope="col">Stan</th><th scope="col">Klucz</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
                <tbody>
                    @foreach ($site->subscriptions as $sub)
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
        <form method="post" action="{{ route('subscriptions.store', $site) }}" novalidate style="margin-top:1rem">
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

    <h2 id="samodzielna">Samodzielna administracja</h2>
    <div class="card">
        @php($cmsSelfAdmin = ! empty($site->last_report['self_admin']))
        @if ($site->isSelfAdmin())
            <p><strong>Witryna jest w samodzielnej administracji</strong>{{ $site->self_admin_at ? ' od '.$site->self_admin_at->format('d.m.Y H:i') : '' }}.
                Usługa nie loguje się do panelu CMS i nie zakłada kont. Licencje, płatności i synchronizacja działają dalej.</p>
            <p>W CMS: {{ $cmsSelfAdmin ? 'dostęp wyłączony' : ($site->last_seen_at ? 'czeka na synchronizację' : 'CMS jeszcze się nie połączył') }}.
                Dostęp przywraca tylko administrator witryny w CMS (Licencje i płatności).</p>
            @if ($site->self_admin_at)
                <form method="post" action="{{ route('sites.self-admin-cancel', $site) }}" class="inline-form"
                      data-confirm="Cofnąć oznaczenie w panelu? Jeśli CMS już wyłączył dostęp, przywrócić go może tylko administrator witryny.">
                    @csrf
                    <button type="submit" class="btn secondary">Cofnij oznaczenie w panelu</button>
                </form>
            @endif
        @else
            <p>Usługa może logować się do panelu CMS jako administrator i zakładać konta demo. Gdy klient przejmuje witrynę,
                oddaj ją do samodzielnej administracji: CMS przestanie przyjmować logowanie z usługi i zmiany kont. Przywrócić dostęp może tylko administrator witryny.</p>
            <form method="post" action="{{ route('sites.self-admin', $site) }}" class="inline-form"
                  data-confirm="Oddać {{ $site->domain }} do samodzielnej administracji? Usługa straci dostęp do panelu CMS, a przywrócić go może tylko administrator witryny.">
                @csrf
                <button type="submit" class="btn">Oddaj do samodzielnej administracji</button>
            </form>
        @endif
    </div>

    <h2 id="paczka">Paczka instalacyjna</h2>
    <div class="card">
        @if ($packageInfo)
            <p>„Wydaj paczkę” pobiera ZIP z aktualnymi plikami weCMS ({{ $packageInfo['version'] }}, zbudowana {{ $packageInfo['built'] }}),
                gotowym plikiem <code>.env</code> dla {{ $site->domain }} i instrukcją instalacji.</p>
            <p>Klucz w paczce:
                @if ($packageLicense)
                    <a href="{{ route('licenses.show', $packageLicense) }}">#{{ $packageLicense->id }}</a> — {{ $packageLicense->editionLabel() }},
                    {{ $packageLicense->expires_on ? 'ważny do '.$packageLicense->expires_on->format('d.m.Y') : 'bezterminowy' }}.
                @else
                    brak aktualnego klucza dla tej domeny — paczka będzie w wersji bezpłatnej.
                @endif
            </p>
        @else
            <p>Nie ma jeszcze wzorcowej paczki weCMS. Zbuduj ją w feer-web: <code>scripts/wecms-package.sh --upload</code>.</p>
        @endif
    </div>

    <h2 id="klucze">Klucze licencji tej domeny</h2>
    @if ($licenses->isEmpty())
        <p>Brak kluczy dla {{ $site->domain }}. <a href="{{ route('licenses.create', ['customer' => $site->customer_id]) }}">Wystaw klucz</a></p>
    @else
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Klucz</th><th scope="col">Edycja</th><th scope="col">Ważny do</th><th scope="col">Stan</th><th scope="col"><span class="sr-only">Akcje</span></th></tr></thead>
                <tbody>
                    @foreach ($licenses as $license)
                        <tr>
                            <td><a href="{{ route('licenses.show', $license) }}">#{{ $license->id }}</a></td>
                            <td>{{ $license->editionLabel() }}</td>
                            <td>{{ $license->expires_on?->format('d.m.Y') ?? 'bezterminowo' }}</td>
                            <td><span class="status status-{{ $license->status() }}">{{ $license->statusLabel() }}</span></td>
                            <td>
                                <form method="post" action="{{ route('licenses.destroy', $license) }}" class="inline-form"
                                      data-confirm="Usunąć klucz #{{ $license->id }}? Zniknie z panelu razem z historią. Instalacja, która go używa, będzie go uznawać offline do daty ważności — jeśli ma przestać działać, najpierw go unieważnij.">
                                    @csrf @method('delete')
                                    <input type="hidden" name="site" value="{{ $site->id }}">
                                    <button type="submit" class="link-btn danger">Usuń klucz<span class="sr-only"> #{{ $license->id }}</span></button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 id="platnosci">Płatności</h2>
    @include('orders.table', ['orders' => $orders, 'showSite' => false])

    <h2>Usuń witrynę</h2>
    <form method="post" action="{{ route('sites.destroy', $site) }}" class="card"
          data-confirm="Usunąć witrynę {{ $site->domain }}? Tego nie można cofnąć.">
        @csrf @method('delete')
        <p>Usuwa witrynę z panelu razem z usługami ({{ $site->subscriptions->count() }}) i jej historią. Płatności ({{ $orders->count() }}) zostają w zestawieniu, bez przypisanej witryny.
            Klucze licencji domeny zostają — usuń je osobno powyżej.</p>
        @include('partials.field', ['name' => 'confirm_domain', 'label' => 'Wpisz domenę, żeby potwierdzić: '.$site->domain, 'required' => true])
        <button type="submit" class="btn danger">Usuń witrynę</button>
    </form>
@endsection

@push('scripts')
<script>
document.querySelectorAll('[data-reveal]').forEach(function (button) {
    button.addEventListener('click', function () {
        var dd = button.closest('dd, td'), shown = button.getAttribute('aria-pressed') === 'true';
        dd.querySelector('[data-secret]').hidden = shown;
        dd.querySelector('[data-mask]').hidden = ! shown;
        button.setAttribute('aria-pressed', shown ? 'false' : 'true');
        button.textContent = shown ? 'Pokaż hasło' : 'Ukryj hasło';
    });
});
</script>
@endpush
