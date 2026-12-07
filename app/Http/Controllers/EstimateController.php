<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Http\Requests\SaveEstimateRequest;
use App\Models\ServiceOrder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class EstimateController extends Controller
{
    public function edit(ServiceOrder $order): View|RedirectResponse
    {
        if ($order->status !== OrderStatus::Received) {
            return redirect()->route('orders.show', $order);
        }

        $order->load(['bicycle', 'items']);
        $items = $order->items->map(fn ($item) => [
            'kind' => $item->kind,
            'description' => $item->description,
            'quantity' => $item->quantity,
            'price' => number_format($item->unit_cents / 100, 2, ',', ''),
        ])->all();

        return view('orders.estimate', [
            'order' => $order,
            'items' => $items ?: [['kind' => 'labor', 'description' => '', 'quantity' => 1, 'price' => '']],
        ]);
    }

    public function update(SaveEstimateRequest $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validated();

        $conflict = DB::transaction(function () use ($order, $data, $request): ?string {
            $locked = ServiceOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::Received) {
                return 'status';
            }

            // Različico preverimo po zaklepu, ko imamo dejansko zadnji zapis.
            if ($locked->estimate_revision !== (int) $data['estimate_revision']) {
                return 'estimate_revision';
            }

            $locked->diagnosis = $data['diagnosis'];
            // Prvi osnutek prevzame serviser, če nalog še nima dodelitve.
            $locked->assigned_to ??= $request->user()->id;
            $locked->estimate_revision++;
            $locked->save();
            $locked->items()->delete();

            foreach ($data['items'] as $item) {
                // Ceno razdelimo neposredno na evre in cente za natančen izračun.
                [$euros, $cents] = array_pad(explode('.', str_replace(',', '.', $item['price']), 2), 2, '');
                $locked->items()->create([
                    'kind' => $item['kind'],
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_cents' => (int) $euros * 100 + (int) str_pad($cents, 2, '0'),
                ]);
            }

            if ($data['intent'] === 'submit') {
                $locked->recordStatus(OrderStatus::AwaitingApproval, $request->user());
            }

            return null;
        });

        if ($conflict === 'status') {
            return redirect()->route('orders.show', $order)
                ->withErrors(['status' => 'Ocena je bila medtem predložena. Prikazan je trenutni nalog.']);
        }

        if ($conflict === 'estimate_revision') {
            return redirect()->route('orders.estimate', $order)
                ->withErrors(['estimate_revision' => 'Ocena je bila medtem spremenjena. Prikazana je zadnja shranjena različica.']);
        }

        $notice = $data['intent'] === 'submit' ? 'Ocena je pripravljena za soglasje.' : 'Osnutek ocene je shranjen.';

        return redirect()->route('orders.show', $order)->with('notice', $notice);
    }
}
