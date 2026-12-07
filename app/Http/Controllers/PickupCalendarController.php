<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\ServiceOrder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PickupCalendarController extends Controller
{
    public function __invoke(Request $request): View
    {
        $today = CarbonImmutable::instance(today());
        $monday = $today->startOfWeek(CarbonInterface::MONDAY);
        $selected = $request->query('teden');

        if (is_string($selected) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $selected)) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $selected);
            if ($date !== false && $date->format('Y-m-d') === $selected) {
                $monday = CarbonImmutable::instance($date)->startOfWeek(CarbonInterface::MONDAY);
            }
        }

        $mechanic = $request->user()->role === 'serviser';
        $mine = $mechanic && $request->boolean('moji');
        $sunday = $monday->addDays(6);
        $firstDate = $monday->toDateString();
        $nextWeek = $monday->addWeek()->toDateString();
        $activeOrders = ServiceOrder::query()
            ->where('status', '!=', OrderStatus::HandedOver)
            ->when($mine, fn ($query) => $query->where('assigned_to', $request->user()->id));

        $orders = (clone $activeOrders)
            ->where('expected_on', '>=', $firstDate)
            // Izključimo ponedeljek naslednjega tedna in tako zajamemo vso nedeljo.
            ->where('expected_on', '<', $nextWeek)
            ->with(['bicycle:id,name', 'assignee:id,name'])
            ->orderBy('expected_on')->orderBy('id')
            ->get(['id', 'bicycle_id', 'assigned_to', 'expected_on', 'status', 'decision'])
            ->groupBy(fn (ServiceOrder $order) => $order->expected_on->toDateString());

        $previousPickup = $nextPickup = null;
        if ($orders->isEmpty()) {
            $previousPickup = (clone $activeOrders)->where('expected_on', '<', $firstDate)
                ->latest('expected_on')->first(['expected_on'])?->expected_on;
            $nextPickup = (clone $activeOrders)->where('expected_on', '>=', $nextWeek)
                ->oldest('expected_on')->first(['expected_on'])?->expected_on;
        }

        return view('orders.calendar', [
            'monday' => $monday,
            'sunday' => $sunday,
            'days' => collect(range(0, 6))->map(fn (int $offset) => $monday->addDays($offset)->locale('sl')),
            'today' => $today,
            'ordersByDay' => $orders,
            'previousPickup' => $previousPickup,
            'nextPickup' => $nextPickup,
            'mechanic' => $mechanic,
            'mine' => $mine,
        ]);
    }
}
