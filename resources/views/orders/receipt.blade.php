<!doctype html>
<html lang="sl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title>{{ $handover ? 'Potrdilo o izročitvi' : 'Potrdilo o sprejemu' }} · #{{ $order->id }}</title>
    <script src="{{ asset('tema.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('servis.css') }}">
    <script src="{{ asset('servis.js') }}" defer></script>
</head>
<body class="receipt-page">
    <main class="receipt">
        <div class="actions receipt-controls">
            <a class="button" href="{{ route('orders.show', $order) }}">Nazaj na nalog</a>
            <div class="actions">
                @include('layouts.theme-toggle')
                <button class="button button-primary" type="button" data-print hidden>Natisni</button>
            </div>
        </div>
        <article class="receipt-paper">
            <header class="receipt-header">
                <span class="app-name">Servis koles</span>
                <p class="muted">Servisni nalog #{{ $order->id }}</p>
            </header>
            <h1>{{ $handover ? 'Potrdilo o izročitvi' : 'Potrdilo o sprejemu' }}</h1>
            <dl class="details">
                <div><dt>Stranka</dt><dd>{{ $order->bicycle->customer->name }}</dd></div>
                <div><dt>Kolo</dt><dd>{{ $order->bicycle->name }}</dd></div>
                <div><dt>{{ $handover ? 'Izročeno' : 'Sprejeto' }}</dt><dd>{{ $event->created_at->format('d. m. Y H:i') }}</dd></div>
                <div><dt>Zaposleni</dt><dd>{{ $event->employee->name }}</dd></div>
                @if ($handover)
                    <div class="full-width"><dt>Izid servisa</dt><dd>{{ $order->decision === 'declined' ? 'Izročeno brez popravila' : 'Izročeno po popravilu' }}</dd></div>
                    @if ($order->decision === 'approved')
                        <div><dt>Odobrena ocena stroška</dt><dd>{{ App\Models\ServiceOrder::euros($order->totalCents()) }}</dd></div>
                    @endif
                @else
                    <div class="full-width"><dt>Prijavljena težava</dt><dd class="multiline">{{ $order->reported_issue }}</dd></div>
                    <div><dt>Dogovorjeni prevzem</dt><dd>{{ $order->expected_on?->format('d. m. Y') ?? 'Ni določen' }}</dd></div>
                @endif
            </dl>
        </article>
    </main>
</body>
</html>
