<!doctype html>
<html lang="sl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>@yield('title') · Servis koles</title>
    <script src="{{ asset('tema.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('servis.css') }}">
    <script src="{{ asset('servis.js') }}" defer></script>
</head>
<body class="@auth workshop @else guest-workshop @endauth">
    <a class="skip" href="#vsebina">Preskoči na vsebino</a>
    @auth
        @php
            $employee = auth()->user();
            $activeStatus = request()->routeIs('orders.index')
                ? request()->query('status')
                : ($order ?? null)?->status?->value;
            $activeSection = match ($activeStatus) {
                'awaiting_approval' => $employee->role === 'sprejem' ? 'approval' : 'open',
                'ready' => 'ready',
                'handed_over' => 'handed_over',
                default => request()->query('serviser') === 'moji' && $employee->role === 'serviser' ? 'mine' : 'open',
            };
            $queueNav = ['open' => ['Odprti nalogi', 'orders', []]];
            if ($employee->role === 'serviser') {
                $queueNav['mine'] = ['Moji nalogi', 'mine', ['serviser' => 'moji']];
            } else {
                $queueNav['approval'] = ['Soglasja strank', 'orders', ['status' => 'awaiting_approval']];
            }
            $queueNav['ready'] = ['Za prevzem', 'pickup', ['status' => 'ready']];
            $queueNav['handed_over'] = ['Arhiv', 'archive', ['status' => 'handed_over']];
        @endphp
        <header class="mobile-header">
            <a class="app-name" href="{{ route('orders.index') }}">Servis koles</a>
            <div class="header-actions">
                @include('layouts.theme-toggle', ['themeVariant' => 'button-on-dark'])
                <button class="button button-on-dark" type="button" data-menu-toggle aria-expanded="false" aria-controls="delovna-navigacija" hidden>Meni</button>
            </div>
        </header>
        <aside class="sidebar" id="delovna-navigacija">
            <a class="app-name sidebar-name" href="{{ route('orders.index') }}">Servis koles</a>
            <nav class="workspace-nav" aria-label="Delavnica">
                @foreach ($queueNav as $section => [$label, $icon, $filters])
                    <a href="{{ route('orders.index', $filters) }}"
                        @if ($activeSection === $section && ! request()->routeIs('orders.calendar')) aria-current="page" @endif>
                        <span class="nav-icon nav-icon-{{ $icon }}" aria-hidden="true"></span>
                        {{ $label }}
                    </a>
                @endforeach
                <a href="{{ route('orders.calendar', $employee->role === 'serviser' ? ['moji' => 1] : []) }}"
                    @if (request()->routeIs('orders.calendar')) aria-current="page" @endif>
                    <span class="nav-icon nav-icon-calendar" aria-hidden="true"></span>
                    Koledar rokov
                </a>
            </nav>
            <div class="sidebar-tools">
                @include('layouts.theme-toggle', ['themeVariant' => 'button-on-dark'])
                <div class="account">
                    <span class="account-mark" aria-hidden="true">{{ Str::substr($employee->name, 0, 1) }}</span>
                    <div class="account-name">
                        <strong>{{ $employee->name }}</strong>
                        <small>{{ Str::ucfirst($employee->role) }}</small>
                    </div>
                    <form action="{{ route('logout') }}" method="post">
                        @csrf
                        <button type="submit" class="button button-on-dark">Odjava</button>
                    </form>
                </div>
            </div>
        </aside>
    @else
        <header class="guest-header">
            <a class="app-name" href="{{ route('login') }}">Servis koles</a>
            @include('layouts.theme-toggle')
        </header>
    @endauth
    <main class="@auth shell @else shell-login @endauth" id="vsebina">
        @if (session('notice'))
            <p class="feedback" role="status">{{ session('notice') }}</p>
        @endif
        @if (auth()->check() && $errors->any())
            <div class="feedback feedback-error" role="alert">
                <strong>Preverite vnos</strong>
                <ul>
                    @foreach (array_unique($errors->all()) as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
</body>
</html>
