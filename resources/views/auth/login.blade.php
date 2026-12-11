@extends('layout')
@section('title', 'Logowanie')
@section('content')
    @php($logto = \App\Hub\Logto::configured())
    @php($password = \App\Hub\Logto::passwordLoginEnabled())
    <div class="login card">
        <h1>Licencje SektorCMS</h1>
        <p class="muted">Zaloguj się, aby zarządzać kluczami licencyjnymi.</p>
        @if ($logto)
            <a class="btn" href="{{ route('login.logto') }}" style="width:100%;justify-content:center">Zaloguj się przez FEER SSO</a>
            <p class="muted" style="font-size:.9rem;margin-top:.5rem">Logowanie jednokrotne Fundacji FEER, to samo konto co w SZO i chmurze.</p>
        @endif
        @if ($password)
            @if ($logto)
                <details style="margin-top:1rem" @if ($errors->any()) open @endif>
                    <summary>Logowanie hasłem panelu</summary>
            @endif
            <form method="post" action="{{ route('login.attempt') }}" novalidate @if ($logto) style="margin-top:1rem" @endif>
                @csrf
                @include('partials.field', ['name' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true, 'autocomplete' => 'username'])
                @include('partials.field', ['name' => 'password', 'label' => 'Hasło', 'type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'value' => ''])
                <button type="submit" class="btn {{ $logto ? 'secondary' : '' }}">Zaloguj się</button>
            </form>
            @if ($logto)
                </details>
            @endif
        @endif
    </div>
@endsection
