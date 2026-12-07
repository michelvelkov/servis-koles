<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\OrderEvent;
use App\Models\ServiceOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderWorkflowController extends Controller
{
    public function decide(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,declined'],
            'decision_channel' => ['required', 'in:phone,in_person'],
        ]);

        DB::transaction(function () use ($order, $data, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::AwaitingApproval);
            $locked->update($data);
            // Po zavrnitvi je kolo še vedno v delavnici in čaka na izročitev.
            $next = $data['decision'] === 'approved' ? OrderStatus::InRepair : OrderStatus::Ready;
            $locked->recordStatus($next, $request->user());
        });

        $notice = $data['decision'] === 'approved' ? 'Soglasje je zabeleženo.' : 'Zavrnitev je zabeležena. Kolo čaka na prevzem brez popravila.';

        return redirect()->route('orders.show', $order)->with('notice', $notice);
    }

    public function waitForPart(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:250']]);

        DB::transaction(function () use ($order, $data, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::InRepair);
            $locked->recordStatus(OrderStatus::WaitingForPart, $request->user(), $data['note']);
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Nalog čaka na del.');
    }

    public function resume(Request $request, ServiceOrder $order): RedirectResponse
    {
        DB::transaction(function () use ($order, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::WaitingForPart);
            $locked->recordStatus(OrderStatus::InRepair, $request->user());
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Popravilo se nadaljuje.');
    }

    public function ready(Request $request, ServiceOrder $order): RedirectResponse
    {
        DB::transaction(function () use ($order, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::InRepair);
            $locked->recordStatus(OrderStatus::Ready, $request->user());
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Kolo je pripravljeno za prevzem.');
    }

    public function handOver(Request $request, ServiceOrder $order): RedirectResponse
    {
        DB::transaction(function () use ($order, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::Ready);
            $locked->recordStatus(OrderStatus::HandedOver, $request->user());
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Izročitev kolesa je zabeležena.');
    }

    public function reschedulePickup(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'previous_expected_on' => ['present', 'nullable', 'date_format:Y-m-d'],
            'expected_on' => ['present', 'nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'pickup_reason' => ['required', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($order, $data, $request) {
            $locked = ServiceOrder::lockInStatus($order->id, ...OrderStatus::pickupReschedulable());
            $current = $locked->expected_on?->toDateString();

            // Starejši obrazec ne sme prepisati novejšega dogovora.
            if ($current !== $data['previous_expected_on']) {
                throw ValidationException::withMessages(['expected_on' => 'Rok je bil medtem spremenjen. Preverite novi rok in znova potrdite vnos.']);
            }
            if ($current === $data['expected_on']) {
                throw ValidationException::withMessages(['expected_on' => 'Izberite drug rok ali odstranite obstoječega.']);
            }

            $before = $locked->expected_on?->format('d. m. Y') ?? 'brez roka';
            $locked->update(['expected_on' => $data['expected_on']]);
            $after = $locked->expected_on?->format('d. m. Y') ?? 'brez roka';

            $locked->events()->create([
                'kind' => OrderEvent::PICKUP_DATE_CHANGE,
                'status' => $locked->status,
                'user_id' => $request->user()->id,
                'note' => "$before → $after. " . $data['pickup_reason'],
            ]);
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Dogovorjeni prevzem je posodobljen.');
    }
}
