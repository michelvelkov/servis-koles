@extends('layouts.workshop')
@section('title', 'Ocena stroška')
@section('content')
    <a class="back-link" href="{{ route('orders.show', $order) }}">Nazaj na nalog</a>
    <div class="page-head">
        <div>
            <p class="eyebrow">#{{ $order->id }} · {{ $order->bicycle->name }}</p>
            <h1>Ocena stroška</h1>
        </div>
    </div>

    <form method="post" action="{{ route('orders.save-estimate', $order) }}" class="panel form-stack estimate-form" data-estimate>
        @csrf
        @method('PUT')
        <input type="hidden" name="estimate_revision" value="{{ old('estimate_revision', $order->estimate_revision) }}">
        <p class="issue"><strong>Prijavljena težava</strong><br>{{ $order->reported_issue }}</p>
        <label>Ugotovitev
            <textarea name="diagnosis" rows="3" required maxlength="2000">{{ old('diagnosis', $order->diagnosis) }}</textarea>
            @error('diagnosis') <span class="field-error">{{ $message }}</span> @enderror
        </label>
        <fieldset class="form-stack">
            <legend>Postavke</legend>
            <div class="form-stack" data-items>
                @php
                    $rows = old('items', $items);
                    $rows = is_array($rows) && $rows !== [] ? array_values($rows) : $items;
                @endphp
                @foreach ($rows as $index => $item)
                    @include('orders.estimate-item', ['index' => $index, 'item' => is_array($item) ? $item : []])
                @endforeach
            </div>
            <template data-item-template>
                @include('orders.estimate-item', ['index' => 0, 'item' => ['kind' => 'labor', 'quantity' => 1]])
            </template>
            <div class="estimate-footer">
                <button type="button" class="button" data-add-item hidden>Dodaj postavko</button>
                <strong>Skupaj <output data-estimate-total>{{ App\Models\ServiceOrder::euros($order->totalCents()) }}</output></strong>
            </div>
        </fieldset>
        <div class="actions">
            <button class="button button-primary" type="submit" name="intent" value="submit">Predloži oceno</button>
            <button class="button" type="submit" name="intent" value="save">Shrani osnutek</button>
        </div>
        <p class="muted compact">Po predložitvi je ocena pripravljena za soglasje in postavk ni več mogoče spreminjati.</p>
    </form>
@endsection
