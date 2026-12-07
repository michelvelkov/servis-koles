<span class="status status-{{ $order->status->value }}">{{ $order->status->label() }}</span>
@if ($order->decision === 'declined')
    <span class="status status-declined">Brez popravila</span>
@endif
