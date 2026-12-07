@extends('layouts.workshop')
@section('title', 'Koledar rokov')
@section('content')
    @php
        $scope = $mine ? ['moji' => 1] : [];
        $activeWeek = $today->betweenIncluded($monday, $sunday);
    @endphp
    <div class="page-head">
        <h1>Koledar rokov</h1>
        <div class="actions">
            @if ($mechanic)
                <a class="button" href="{{ route('orders.calendar', ['teden' => $monday->toDateString(), 'moji' => $mine ? null : 1]) }}">{{ $mine ? 'Vsi roki' : 'Moji roki' }}</a>
            @endif
            <a class="button" href="{{ route('orders.index', $mine ? ['zamujeni' => 1, 'serviser' => 'moji'] : ['zamujeni' => 1]) }}">Zamujeni nalogi</a>
        </div>
    </div>

    <section class="panel calendar-panel" aria-labelledby="koledar-teden">
        <div class="calendar-toolbar">
            <h2 id="koledar-teden">{{ $monday->format('j. n.') }} – {{ $sunday->format('j. n. Y') }}{{ $mine ? ' · Moji roki' : '' }}</h2>
            <nav class="actions" aria-label="Izbira tedna">
                <a class="button" href="{{ route('orders.calendar', [...$scope, 'teden' => $monday->subWeek()->toDateString()]) }}">Prejšnji teden</a>
                @unless ($activeWeek)
                    <a class="button button-quiet" href="{{ route('orders.calendar', $scope) }}">Ta teden</a>
                @endunless
                <a class="button" href="{{ route('orders.calendar', [...$scope, 'teden' => $monday->addWeek()->toDateString()]) }}">Naslednji teden</a>
            </nav>
        </div>
        @if ($ordersByDay->isEmpty())
            <p class="empty">{{ $mine ? 'Ta teden nimaš dogovorjenih prevzemov.' : 'V tem tednu ni dogovorjenih prevzemov.' }}</p>
            @if ($previousPickup || $nextPickup)
                <nav class="actions" aria-label="Najbližji roki">
                    @if ($previousPickup)
                        <a class="button" href="{{ route('orders.calendar', [...$scope, 'teden' => $previousPickup->toDateString()]) }}">Prejšnji rok · {{ $previousPickup->format('j. n. Y') }}</a>
                    @endif
                    @if ($nextPickup)
                        <a class="button" href="{{ route('orders.calendar', [...$scope, 'teden' => $nextPickup->toDateString()]) }}">Naslednji rok · {{ $nextPickup->format('j. n. Y') }}</a>
                    @endif
                </nav>
            @endif
        @else
            <div class="calendar-week">
                @foreach ($days as $day)
                    @php($orders = $ordersByDay->get($day->toDateString(), collect()))
                    <section @class(['calendar-day', 'calendar-day-empty' => $orders->isEmpty(), 'calendar-today' => $day->isSameDay($today)])>
                        <h3><time datetime="{{ $day->toDateString() }}" @if ($day->isSameDay($today)) aria-current="date" @endif>{{ Str::ucfirst($day->translatedFormat('l')) }} <span>{{ $day->format('j. n.') }}</span></time></h3>
                        @if ($orders->isNotEmpty())
                            <ul class="calendar-orders">
                                @foreach ($orders as $order)
                                    <li>
                                        <a @class(['calendar-order', 'calendar-overdue' => $order->isOverdue()]) href="{{ route('orders.show', $order) }}">
                                            <strong>{{ $order->bicycle->name }}</strong>
                                            <span class="calendar-order-meta">#{{ $order->id }}{{ $order->assignee ? ' · ' . $order->assignee->name : '' }}</span>
                                            <div class="status-group">@include('orders.status')</div>
                                            @if ($order->isOverdue())
                                                <span class="deadline-overdue">Rok je potekel</span>
                                            @endif
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif
    </section>
@endsection
