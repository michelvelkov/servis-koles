@extends('layouts.workshop')
@php
    $heading = match ($filter) {
        'awaiting_approval' => 'Soglasja strank',
        'ready' => 'Za prevzem',
        'handed_over' => 'Arhiv nalogov',
        default => $assignment === 'moji' ? 'Moji nalogi' : 'Servisni nalogi',
    };
    $employee = auth()->user();
    $queueFilters = in_array($filter, ['awaiting_approval', 'ready', 'handed_over'], true) ? ['status' => $filter] : [];
    if ($assignment === 'moji') {
        $queueFilters['serviser'] = 'moji';
    }
    $advancedFilters = $overdue || ($assignment !== null && $assignment !== 'moji')
        || ($filter !== 'open' && ! isset($queueFilters['status']));
@endphp
@section('title', $heading)
@section('content')
    <div class="page-head">
        <h1>{{ $heading }}</h1>
        @can('intake', App\Models\ServiceOrder::class)
            <a class="button button-primary" href="{{ route('orders.create') }}">Sprejmi kolo</a>
        @endcan
    </div>

    <form method="get" action="{{ route('orders.index') }}" class="filters panel" role="search" aria-label="Servisni nalogi">
        <div class="filter-toolbar">
            <label class="search-field">
                <span class="visually-hidden">{{ $canSeePhone ? 'Poišči po številki naloga, stranki, telefonu ali kolesu' : 'Poišči po številki naloga, stranki ali kolesu' }}</span>
                <input type="search" name="q" value="{{ $search }}" placeholder="{{ $canSeePhone ? 'Nalog, ime, tel.' : 'Nalog, ime, kolo' }}" maxlength="100">
            </label>
            <button type="submit" class="button">Poišči</button>
            <button type="button" class="button filter-toggle" data-queue-filter-toggle aria-expanded="false" aria-controls="filtri-nalogov" hidden>Filtri</button>
        </div>
        <div id="filtri-nalogov" class="filter-options" data-active-filters="{{ $advancedFilters ? 'true' : 'false' }}">
            <label>Stanje
                <select name="status">
                    <option value="open" @selected($filter === 'open')>Odprti nalogi</option>
                    <option value="all" @selected($filter === 'all')>Vsi nalogi</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filter === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <label>Serviser
                <select name="serviser">
                    <option value="">Vsi serviserji</option>
                    <option value="nedodeljeni" @selected($assignment === 'nedodeljeni')>Nedodeljeni</option>
                    @if ($employee->role === 'serviser')
                        <option value="moji" @selected($assignment === 'moji')>Moji nalogi</option>
                    @endif
                    @foreach ($mechanics as $mechanic)
                        <option value="{{ $mechanic->id }}" @selected($assignment === (string) $mechanic->id)>{{ $mechanic->name }}</option>
                    @endforeach
                </select>
            </label>
            <label class="checkbox-field"><input type="checkbox" name="zamujeni" value="1" @checked($overdue)> Zamujeni</label>
            <button type="submit" class="button">Uporabi filtre</button>
        </div>
        @if ($search !== '' || $advancedFilters)
            <a class="filter-reset" href="{{ route('orders.index', $queueFilters) }}">Počisti {{ $search === '' ? 'filtre' : ($advancedFilters ? 'iskanje in filtre' : 'iskanje') }}</a>
        @endif
    </form>

    @if ($orders->isEmpty())
        @if ($assignment === 'moji' && $filter === 'open' && $search === '' && ! $overdue)
            <div class="empty panel">
                <p>Trenutno nimaš dodeljenih odprtih nalogov.</p>
                <a class="button" href="{{ route('orders.index', ['status' => 'received', 'serviser' => 'nedodeljeni']) }}">Poglej nedodeljene naloge za oceno</a>
            </div>
        @else
            <p class="empty panel">V tem pogledu ni servisnih nalogov.</p>
        @endif
    @else
        <div class="table-panel">
            <table class="orders-table">
                <thead>
                    <tr>
                        <th scope="col">Nalog in kolo</th>
                        <th scope="col">Stranka</th>
                        <th scope="col">Stanje</th>
                        <th scope="col">Rok prevzema</th>
                        <th scope="col">Serviser</th>
                        <th scope="col">Naslednji korak</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr @class(['order-overdue' => $order->isOverdue()])>
                            <th scope="row">
                                <a class="order-link" href="{{ route('orders.show', $order) }}">
                                    {{ $order->bicycle->name }} <span class="order-id">#{{ $order->id }}</span>
                                </a>
                            </th>
                            <td class="row-customer">{{ $order->bicycle->customer->name }}</td>
                            <td class="row-status">
                                @include('orders.status')
                            </td>
                            <td class="row-date">
                                {{ $order->expected_on?->format('d. m. Y') ?? 'Ni določen' }}
                                @if ($order->isOverdue()) <span class="deadline-overdue">Rok je potekel</span> @endif
                            </td>
                            <td class="row-assignee">{{ $order->assignee?->name ?? 'Nedodeljen' }}</td>
                            <td class="row-next">
                                {{ $order->nextActionFor($employee) }}
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($orders->hasPages())
            <nav class="pagination" aria-label="Strani servisnih nalogov">
                @if ($orders->previousPageUrl())
                    <a class="button" href="{{ $orders->previousPageUrl() }}">Prejšnja stran</a>
                @endif
                <span>Stran {{ $orders->currentPage() }} od {{ $orders->lastPage() }}</span>
                @if ($orders->nextPageUrl())
                    <a class="button" href="{{ $orders->nextPageUrl() }}">Naslednja stran</a>
                @endif
            </nav>
        @endif
    @endif
@endsection
