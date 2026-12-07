@extends('layouts.workshop')
@section('title', 'Prijava')
@section('content')
    <div class="panel login-panel">
        <figure class="login-visual" aria-hidden="true">
            <img src="{{ asset('delavnica-kolo.webp') }}" width="900" height="1350" alt="" decoding="async" fetchpriority="low">
        </figure>
        <section class="login-content" aria-labelledby="prijava-naslov">
            <h1 id="prijava-naslov">Prijava zaposlenih</h1>
            <form method="post" action="{{ route('login') }}" class="form-stack" data-login>
                @csrf
                <label>E-poštni naslov
                    <input type="email" name="email" value="{{ is_string(old('email')) ? old('email') : '' }}" autocomplete="username" required
                        @error('email') aria-invalid="true" aria-describedby="login-email-error" @enderror>
                    @error('email') <span class="field-error" id="login-email-error">{{ $message }}</span> @enderror
                </label>
                <div>
                    <label for="login-password">Geslo</label>
                    <div class="password-field">
                        <input id="login-password" type="password" name="password" autocomplete="current-password" required
                            @error('password') aria-invalid="true" aria-describedby="login-password-error" @enderror>
                        <button class="button button-quiet" type="button" data-password-toggle aria-pressed="false" aria-controls="login-password" hidden>Prikaži</button>
                    </div>
                    @error('password') <span class="field-error" id="login-password-error">{{ $message }}</span> @enderror
                </div>
                <button class="button button-primary" type="submit">Prijava</button>
            </form>
            @if (config('workshop.demo_enabled'))
                <section class="demo-options" aria-labelledby="demo-heading" data-demo-password="{{ config('workshop.demo_password') }}" hidden>
                    <h2 id="demo-heading">Predstavitveni računi</h2>
                    <div class="demo-accounts">
                        @foreach (config('workshop.demo_accounts') as $email => $account)
                            <button type="button" class="button" data-demo-email="{{ $email }}">
                                <strong>{{ $account['name'] }}</strong>
                                <span>{{ Str::ucfirst($account['role']) }}</span>
                            </button>
                        @endforeach
                    </div>
                    <dl class="demo-roles">
                        <div><dt>Sprejem</dt><dd>Prevzem koles, soglasja, roki in izročitev.</dd></div>
                        <div><dt>Serviser</dt><dd>Ocene stroška, popravila in priprava za prevzem.</dd></div>
                    </dl>
                </section>
            @endif
        </section>
    </div>
@endsection
