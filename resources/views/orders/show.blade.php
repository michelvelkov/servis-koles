@extends('layouts.workshop')
@section('title', 'Nalog #' . $order->id)
@section('content')
    @php
        use App\Enums\OrderStatus;
        use App\Models\OrderEvent;
        use App\Models\ServiceOrder;
        $employee = auth()->user();
        $customer = $order->bicycle->customer;
        $number = $canSeePhone ? $customer->dialingNumber() : null;
        $needsDecision = $canSeePhone && $order->status === OrderStatus::AwaitingApproval;
        $statusEvent = $order->events->last(fn (OrderEvent $event) => $event->kind === OrderEvent::STATUS_CHANGE);
        $nextOwner = match ($order->status) {
            OrderStatus::AwaitingApproval, OrderStatus::Ready => 'Sprejem',
            OrderStatus::Received => $order->assignee?->name ?? ($employee->role === 'sprejem' ? 'Sprejem' : 'Serviser'),
            OrderStatus::InRepair, OrderStatus::WaitingForPart => $order->assignee?->name ?? 'Serviser',
            OrderStatus::HandedOver => null,
        };
    @endphp
    <a class="back-link" href="{{ route('orders.index') }}">Vsi nalogi</a>
    <div class="page-head order-head">
        <div>
            <p class="eyebrow">Servisni nalog #{{ $order->id }}</p>
            <h1>{{ $order->bicycle->name }}</h1>
        </div>
        <div class="order-head-actions">
            <div class="status-group">@include('orders.status')</div>
            @can('intake', ServiceOrder::class)
                <div class="actions">
                    <a class="button" href="{{ route('orders.receipt', [$order, 'sprejem']) }}">Potrdilo o sprejemu</a>
                    @if ($order->status === OrderStatus::HandedOver)
                        <a class="button" href="{{ route('orders.receipt', [$order, 'izrocitev']) }}">Potrdilo o izročitvi</a>
                    @endif
                </div>
            @endcan
        </div>
    </div>

    <section class="panel action-panel" aria-label="Naslednji korak">
        <div>
            @if ($nextOwner !== null)
                <p class="workflow-owner muted compact">Na potezi <strong>{{ $nextOwner }}</strong></p>
            @endif
            <h2>{{ $order->nextActionFor($employee) }}</h2>
            @if ($order->status === OrderStatus::AwaitingApproval)
                <p class="muted">Ocena stroška: {{ ServiceOrder::euros($order->totalCents()) }}</p>
                @if ($needsDecision && $number !== null)
                    <a class="contact-call" href="tel:{{ $number }}">Pokliči {{ $customer->name }} · {{ $customer->phone }}</a>
                @endif
            @elseif ($order->status === OrderStatus::WaitingForPart)
                <p class="muted multiline">{{ $statusEvent?->note }}</p>
            @elseif ($order->status === OrderStatus::HandedOver)
                <p class="muted">Izročitev je zabeležena {{ $statusEvent?->created_at->format('d. m. Y H:i') }}.</p>
            @endif
        </div>
        @can('repair', ServiceOrder::class)
            @if ($order->status === OrderStatus::Received)
                <a class="button button-primary" href="{{ route('orders.estimate', $order) }}">{{ $order->items->isEmpty() ? 'Odpri oceno' : 'Nadaljuj osnutek' }}</a>
            @elseif ($order->status === OrderStatus::InRepair)
                <div class="workflow-actions">
                    <form method="post" action="{{ route('orders.ready', $order) }}">
                        @csrf
                        <button type="submit" class="button button-primary">Označi pripravljeno</button>
                    </form>
                    <details class="wait-details" @if ($errors->has('note')) open @endif>
                        <summary class="button">Čaka na del</summary>
                        <form method="post" action="{{ route('orders.wait', $order) }}" class="form-stack">
                            @csrf
                            <label>Razlog čakanja
                                <input name="note" maxlength="250" value="{{ old('note') }}" required>
                                @error('note') <span class="field-error">{{ $message }}</span> @enderror
                            </label>
                            <button type="submit" class="button">Shrani razlog</button>
                        </form>
                    </details>
                </div>
            @elseif ($order->status === OrderStatus::WaitingForPart)
                <form method="post" action="{{ route('orders.resume', $order) }}">
                    @csrf
                    <button type="submit" class="button button-primary">Nadaljuj popravilo</button>
                </form>
            @endif
        @endcan
        @can('intake', ServiceOrder::class)
            @if ($order->status === OrderStatus::AwaitingApproval)
                <form method="post" action="{{ route('orders.decide', $order) }}" class="decision-form">
                    @csrf
                    <fieldset @error('decision') aria-describedby="odlocitev-napaka" @enderror>
                        <legend>Odločitev stranke</legend>
                        <div class="decision-options">
                            <label><input type="radio" name="decision" value="approved" @checked(old('decision') === 'approved')> Odobreno</label>
                            <label><input type="radio" name="decision" value="declined" @checked(old('decision') === 'declined')> Zavrnjeno</label>
                        </div>
                        @error('decision') <span class="field-error" id="odlocitev-napaka">{{ $message }}</span> @enderror
                    </fieldset>
                    <label>Način prejema odločitve
                        <select name="decision_channel" @error('decision_channel') aria-invalid="true" aria-describedby="nacin-napaka" @enderror>
                            <option value="">Izberite način</option>
                            <option value="phone" @selected(old('decision_channel') === 'phone')>Po telefonu</option>
                            <option value="in_person" @selected(old('decision_channel') === 'in_person')>Osebno</option>
                        </select>
                        @error('decision_channel') <span class="field-error" id="nacin-napaka">{{ $message }}</span> @enderror
                    </label>
                    <button type="submit" class="button button-primary">Shrani odločitev</button>
                </form>
            @elseif ($order->status === OrderStatus::Ready)
                <form method="post" action="{{ route('orders.handover', $order) }}">
                    @csrf
                    <button type="submit" class="button button-primary">Potrdi izročitev</button>
                </form>
            @elseif ($order->status === OrderStatus::Received && $order->assigned_to === null)
                <a class="button button-primary" href="#dodelitev">Izberi serviserja</a>
            @endif
        @endcan
    </section>

    <div class="detail-grid">
        <div class="detail-stack">
            <section class="panel">
                <h2>Sprejem</h2>
                <dl class="details">
                    <div><dt>Stranka</dt><dd>{{ $customer->name }}</dd></div>
                    @if ($canSeePhone)
                        <div><dt>Telefon</dt><dd>
                            @if (! $needsDecision && $number !== null)
                                <a href="tel:{{ $number }}">{{ $customer->phone }}</a>
                            @else
                                {{ $customer->phone }}
                            @endif
                        </dd></div>
                    @endif
                    <div><dt>Prevzeto v delavnico</dt><dd>{{ $order->created_at->format('d. m. Y H:i') }}</dd></div>
                    <div>
                        <dt>Dogovorjeni prevzem</dt>
                        <dd>
                            {{ $order->expected_on?->format('d. m. Y') ?? 'Ni določen' }}
                            @if ($order->isOverdue()) <span class="deadline-overdue">Rok je potekel</span> @endif
                        </dd>
                    </div>
                    <div><dt>Serviser</dt><dd>{{ $order->assignee?->name ?? 'Nedodeljen' }}</dd></div>
                    <div class="full-width"><dt>Prijavljena težava</dt><dd class="multiline">{{ $order->reported_issue }}</dd></div>
                </dl>
                @can('intake', ServiceOrder::class)
                    @if (in_array($order->status, OrderStatus::pickupReschedulable(), true))
                        @php
                            $pickupDate = old('expected_on', $order->expected_on?->toDateString());
                            $pickupReason = old('pickup_reason');
                        @endphp
                        <details class="pickup-change" @if ($errors->hasAny(['expected_on', 'pickup_reason', 'previous_expected_on'])) open @endif>
                            <summary>Spremeni rok prevzema</summary>
                            <form method="post" action="{{ route('orders.reschedule-pickup', $order) }}" class="form-stack">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="previous_expected_on" value="{{ $order->expected_on?->toDateString() }}">
                                <label>Novi datum prevzema
                                    <input type="date" name="expected_on" value="{{ is_string($pickupDate) ? $pickupDate : '' }}"
                                        aria-describedby="rok-namig @error('expected_on') rok-napaka @enderror"
                                        @error('expected_on') aria-invalid="true" @enderror>
                                    <span class="muted compact" id="rok-namig">Pusti prazno, če nov rok še ni dogovorjen.</span>
                                    @error('expected_on') <span class="field-error" id="rok-napaka">{{ $message }}</span> @enderror
                                </label>
                                <label>Razlog spremembe
                                    <textarea name="pickup_reason" rows="2" maxlength="200"
                                        @error('pickup_reason') aria-invalid="true" aria-describedby="razlog-roka-napaka" @enderror>{{ is_string($pickupReason) ? $pickupReason : '' }}</textarea>
                                    @error('pickup_reason') <span class="field-error" id="razlog-roka-napaka">{{ $message }}</span> @enderror
                                </label>
                                <button type="submit" class="button">Shrani rok</button>
                            </form>
                        </details>
                    @endif
                    @if (in_array($order->status, OrderStatus::assignable(), true))
                        <form method="post" action="{{ route('orders.assign', $order) }}" class="assignment-form" id="dodelitev">
                            @csrf
                            @method('PATCH')
                            <label>Dodeli serviserja
                                <select name="assigned_to">
                                    <option value="">Nedodeljen</option>
                                    @foreach ($mechanics as $mechanic)
                                        <option value="{{ $mechanic->id }}" @selected(old('assigned_to', $order->assigned_to) == $mechanic->id)>{{ $mechanic->name }}</option>
                                    @endforeach
                                </select>
                                @error('assigned_to') <span class="field-error">{{ $message }}</span> @enderror
                            </label>
                            <button type="submit" class="button">Shrani dodelitev</button>
                        </form>
                    @endif
                @endcan
                @if ($order->status === OrderStatus::Received)
                    @can('intake', ServiceOrder::class)
                        <div class="actions">
                            <a class="button" href="{{ route('orders.edit', $order) }}">Uredi sprejem</a>
                            <details class="delete-details">
                                <summary>Izbriši nalog</summary>
                                <form method="post" action="{{ route('orders.destroy', $order) }}">
                                    @csrf
                                    @method('DELETE')
                                    <p>Brisanje odstrani nalog in njegove postavke.</p>
                                    <button type="submit" class="button button-danger">Potrdi brisanje</button>
                                </form>
                            </details>
                        </div>
                    @endcan
                @endif
            </section>

            <section class="panel">
                <h2>Ocena stroška</h2>
                @if ($order->items->isEmpty())
                    <p class="muted">Ocena še ni pripravljena.</p>
                @else
                    <p class="multiline">{{ $order->diagnosis }}</p>
                    <ul class="estimate-lines">
                        @foreach ($order->items as $item)
                            <li>
                                <span>{{ $item->description }} <small class="muted">{{ $item->kindLabel() }} · {{ $item->quantity }} × {{ ServiceOrder::euros($item->unit_cents) }}</small></span>
                                <strong>{{ ServiceOrder::euros($item->lineTotalCents()) }}</strong>
                            </li>
                        @endforeach
                        <li class="total-line"><strong>Skupaj</strong><strong>{{ ServiceOrder::euros($order->totalCents()) }}</strong></li>
                    </ul>
                    @if ($order->decision !== null)
                        <p class="decision-label">{{ $order->decision === 'approved' ? 'Odobreno' : 'Zavrnjeno' }} · {{ $order->decision_channel === 'phone' ? 'po telefonu' : 'osebno' }}</p>
                    @elseif ($order->status === OrderStatus::Received)
                        <p class="muted">Osnutek ocene</p>
                    @endif
                @endif
            </section>
        </div>
        <div class="detail-stack">
            <section class="panel">
                <h2>Potek tega naloga</h2>
                <ol class="timeline">
                    @foreach ($order->events as $event)
                        <li>
                            <strong>{{ $event->label() }}</strong>
                            <span class="muted">{{ $event->created_at->format('d. m. Y H:i') }} · {{ $event->employee->name }}</span>
                            @if ($event->note)
                                <p class="timeline-note multiline">{{ $event->note }}</p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
            <section class="panel">
                <h2>Servisna zgodovina kolesa</h2>
                <ul class="history-list">
                    @foreach ($bikeOrders as $bikeOrder)
                        <li @if ($bikeOrder->id === $order->id) aria-current="true" @endif>
                            <div class="history-heading">
                                @if ($bikeOrder->id === $order->id)
                                    <strong>Nalog #{{ $bikeOrder->id }}</strong>
                                    <span class="history-current">Ta nalog</span>
                                @else
                                    <a href="{{ route('orders.show', $bikeOrder) }}">Nalog #{{ $bikeOrder->id }}</a>
                                @endif
                                <time class="muted compact" datetime="{{ $bikeOrder->created_at->toDateString() }}">{{ $bikeOrder->created_at->format('d. m. Y') }}</time>
                            </div>
                            <p class="history-issue">{{ Str::limit($bikeOrder->reported_issue, 120) }}</p>
                            <div class="status-group">@include('orders.status', ['order' => $bikeOrder])</div>
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    </div>
@endsection
