<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('workshop.demo_enabled')) {
            return;
        }

        DB::transaction(function () {
            $this->call(DemoEmployeesSeeder::class);
            $employees = User::query()->whereIn('email', array_keys(config('workshop.demo_accounts')))
                ->get()->keyBy('email');
            $intake = $employees['neza@servis.test'];
            $examples = [
                [1, 'Mestno kolo', 'Zadnja zavora drgne.', OrderStatus::Received, null, 2],
                [1, 'Mestno kolo', 'Menjava predrte zračnice.', OrderStatus::HandedOver, 'approved', null],
                [2, 'Treking kolo', 'Pri prestavljanju veriga preskakuje.', OrderStatus::AwaitingApproval, null, 4],
                [3, 'Gravel kolo', 'Zavorna ročica ima predolg hod.', OrderStatus::InRepair, 'approved', 1],
                [4, 'Otroško kolo', 'Prednje kolo se ne vrti prosto.', OrderStatus::Ready, 'approved', 0],
                [5, 'Zložljivo kolo', 'Nosilec blatnika je zlomljen.', OrderStatus::Ready, 'declined', null],
                [7, 'Tovorno kolo', 'Zadnje kolo ima razpoko na obroču.', OrderStatus::WaitingForPart, 'approved', -1],
                [8, 'Gorsko kolo', 'Zadnja pnevmatika izgublja tlak.', OrderStatus::Ready, 'approved', 2],
                [9, 'Cestno kolo', 'Zadnji menjalnik se po padcu ne poravna.', OrderStatus::InRepair, 'approved', 9],
            ];

            foreach ($examples as [$number, $bikeName, $issue, $status, $decision, $daysToPickup]) {
                $mechanic = $employees[$number >= 4 ? 'rok@servis.test' : 'miha@servis.test'];
                $customer = Customer::firstOrCreate(
                    ['phone' => '000 000 00' . $number],
                    ['name' => 'Stranka ' . $number],
                );
                $bike = $customer->bicycles()->firstOrCreate(['name' => $bikeName]);
                $order = $bike->orders()->firstOrCreate(['reported_issue' => $issue], [
                    'status' => OrderStatus::Received,
                    'expected_on' => $daysToPickup === null ? null : today()->addDays($daysToPickup)->toDateString(),
                    'assigned_to' => $status === OrderStatus::Received ? null : $mechanic->id,
                ]);

                if (! $order->wasRecentlyCreated) {
                    continue;
                }

                $order->events()->create(['status' => OrderStatus::Received, 'user_id' => $intake->id]);

                if ($status === OrderStatus::Received) {
                    continue;
                }

                [$diagnosis, $task, $price] = match ($number) {
                    1 => ['Predrta zračnica. Preverjen je tudi plašč.', 'Menjava zračnice', 1200],
                    2 => ['Prestavna pletenica je raztegnjena.', 'Nastavitev prestav', 1800],
                    3 => ['Sprednja zavora potrebuje odzračevanje.', 'Odzračevanje zavore', 2400],
                    4 => ['Sprednji blatnik se dotika pnevmatike.', 'Poravnava blatnika', 1000],
                    5 => ['Počen je nosilec zadnjega blatnika.', 'Zamenjava nosilca', 1600],
                    7 => ['Zadnji obroč je počil ob naperi.', 'Menjava zadnjega obroča', 5800],
                    8 => ['Ventil zadnje pnevmatike pušča.', 'Menjava ventila', 1400],
                    9 => ['Nosilec zadnjega menjalnika je zvit.', 'Poravnava nosilca menjalnika', 2600],
                };
                $order->update(['diagnosis' => $diagnosis]);
                $order->items()->create([
                    'kind' => 'labor',
                    'description' => $task,
                    'quantity' => 1,
                    'unit_cents' => $price,
                ]);
                $order->recordStatus(OrderStatus::AwaitingApproval, $mechanic);

                if ($decision === null) {
                    continue;
                }

                $order->update(['decision' => $decision, 'decision_channel' => 'phone']);

                if ($decision === 'approved') {
                    $order->recordStatus(OrderStatus::InRepair, $intake);
                }

                if ($status === OrderStatus::WaitingForPart) {
                    $order->recordStatus($status, $mechanic, 'Čakamo na nov zadnji obroč ustrezne širine.');
                }

                if ($status === OrderStatus::Ready || $status === OrderStatus::HandedOver) {
                    $order->recordStatus(OrderStatus::Ready, $decision === 'approved' ? $mechanic : $intake);
                }

                if ($status === OrderStatus::HandedOver) {
                    $order->recordStatus(OrderStatus::HandedOver, $intake);
                    $finishedAt = today()->subMonths(2)->setTime(14, 0);
                    $timestamps = ['created_at' => $finishedAt, 'updated_at' => $finishedAt];
                    $order->forceFill($timestamps)->save();
                    $order->items()->update($timestamps);
                    $order->events()->update($timestamps);
                }
            }
        });
    }
}
