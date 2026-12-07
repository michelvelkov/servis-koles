@extends('layouts.workshop')
@section('title', $order->exists ? 'Uredi sprejem' : 'Sprejem kolesa')
@section('content')
    <a class="back-link" href="{{ $order->exists ? route('orders.show', $order) : route('orders.index') }}">Nazaj na {{ $order->exists ? 'nalog' : 'naloge' }}</a>
    <div class="page-head">
        <h1>{{ $order->exists ? 'Uredi sprejem' : 'Sprejem kolesa' }}</h1>
    </div>
    @if (! $order->exists && $customer === null)
        <section class="panel form-panel contact-lookup" aria-labelledby="iskanje-stranke">
            <h2 id="iskanje-stranke">Obstoječa stranka</h2>
            <form method="get" action="{{ route('orders.create') }}" class="contact-search">
                <label>Ime ali telefon
                    <input type="search" name="iskanje" value="{{ $customerSearch }}" minlength="2" maxlength="100" required>
                </label>
                <button type="submit" class="button">Poišči stranko</button>
            </form>
            @if ($customerSearch !== '')
                @if ($customerMatches->isEmpty())
                    <p class="muted">{{ Str::length($customerSearch) < 2 ? 'Vnesite vsaj dva znaka.' : 'Za ta vnos ni zadetkov.' }}</p>
                @else
                    <ul class="contact-results">
                        @foreach ($customerMatches as $match)
                            <li>
                                <a href="{{ route('orders.create', ['stranka' => $match->id]) }}">
                                    <strong>{{ $match->name }}</strong>
                                    <span>{{ $match->phone }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($moreCustomers)
                        <p class="muted">Za natančnejše zadetke dopišite ime ali telefonsko številko.</p>
                    @endif
                @endif
            @endif
        </section>
    @endif
    <form method="post" class="panel form-stack form-panel" data-intake
        action="{{ $order->exists ? route('orders.update', $order) : route('orders.store') }}">
        @csrf
        @if ($order->exists)
            @method('PATCH')
            <div>
                <strong>{{ $order->bicycle->name }}</strong>
                <span class="muted"> · {{ $order->bicycle->customer->name }}</span>
            </div>
        @elseif ($customer === null)
            <fieldset class="form-stack">
                <legend>Nova stranka</legend>
                <div class="form-columns">
                    <label>Ime stranke
                        <input name="customer_name" value="{{ old('customer_name') }}" maxlength="120" required>
                        @error('customer_name') <span class="field-error">{{ $message }}</span> @enderror
                    </label>
                    <label>Telefon
                        <input type="tel" name="phone" value="{{ old('phone') }}" maxlength="40" required>
                        @error('phone') <span class="field-error">{{ $message }}</span> @enderror
                    </label>
                </div>
            </fieldset>
        @else
            <div class="selected-contact">
                <div>
                    <strong>{{ $customer->name }}</strong>
                    <span class="muted">{{ $customer->phone }}</span>
                </div>
                <a class="button button-quiet" href="{{ route('orders.create') }}">Zamenjaj stranko</a>
                <input type="hidden" name="customer_id" value="{{ $customer->id }}">
            </div>
        @endif
        @unless ($order->exists)
            <fieldset class="form-stack">
                <legend>Kolo</legend>
                @if ($bicycles->isNotEmpty())
                    <label>Izberi kolo
                        <select name="bicycle_id">
                            <option value="">Novo kolo</option>
                            @foreach ($bicycles as $bicycle)
                                <option value="{{ $bicycle->id }}" @selected(old('bicycle_id') == $bicycle->id)>{{ $bicycle->name }}</option>
                            @endforeach
                        </select>
                        @error('bicycle_id') <span class="field-error">{{ $message }}</span> @enderror
                    </label>
                @endif
                <label data-new-bike>Oznaka kolesa
                    <input name="bicycle_name" value="{{ old('bicycle_name') }}" maxlength="120" placeholder="Npr. mestno kolo, modro" @required($bicycles->isEmpty())>
                    @error('bicycle_name') <span class="field-error">{{ $message }}</span> @enderror
                </label>
            </fieldset>
        @endunless
        <fieldset class="form-stack">
            <legend>Servisni nalog</legend>
            <label>Prijavljena težava
                <textarea name="reported_issue" required rows="4" maxlength="2000">{{ old('reported_issue', $order->reported_issue) }}</textarea>
                @error('reported_issue') <span class="field-error">{{ $message }}</span> @enderror
            </label>
            <label>Dogovorjeni datum prevzema <span class="muted">(po potrebi)</span>
                <input type="date" name="expected_on" value="{{ old('expected_on', $order->expected_on?->format('Y-m-d')) }}">
                @error('expected_on') <span class="field-error">{{ $message }}</span> @enderror
            </label>
            @unless ($order->exists)
                <label>Serviser
                    <select name="assigned_to">
                        <option value="">Nedodeljen</option>
                        @foreach ($mechanics as $mechanic)
                            <option value="{{ $mechanic->id }}" @selected(old('assigned_to') == $mechanic->id)>{{ $mechanic->name }}</option>
                        @endforeach
                    </select>
                    @error('assigned_to') <span class="field-error">{{ $message }}</span> @enderror
                </label>
            @endunless
        </fieldset>
        <div class="actions">
            <button type="submit" class="button button-primary">{{ $order->exists ? 'Shrani spremembe' : 'Odpri nalog' }}</button>
            <a class="button button-quiet" href="{{ $order->exists ? route('orders.show', $order) : route('orders.index') }}">Prekliči</a>
        </div>
    </form>
@endsection
