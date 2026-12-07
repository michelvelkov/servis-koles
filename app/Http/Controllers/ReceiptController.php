<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\OrderEvent;
use App\Models\ServiceOrder;
use Illuminate\View\View;

class ReceiptController extends Controller
{
    public function show(ServiceOrder $order, string $kind): View
    {
        $handover = $kind === 'izrocitev';
        abort_if($handover && $order->status !== OrderStatus::HandedOver, 404);

        $status = $handover ? OrderStatus::HandedOver : OrderStatus::Received;
        $event = $order->events()->with('employee')
            ->where('kind', OrderEvent::STATUS_CHANGE)->where('status', $status)->firstOrFail();
        $order->load(['bicycle.customer', 'items']);

        return view('orders.receipt', compact('order', 'handover', 'event'));
    }
}
