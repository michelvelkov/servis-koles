<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Models\Bicycle;
use App\Models\Customer;
use App\Models\OrderEvent;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workshop.demo_enabled' => true]);
        $this->seed();
    }

    public function test_employees_can_complete_a_service_from_intake_to_handover(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $bike = Bicycle::where('name', 'Mestno kolo')->firstOrFail();

        $this->post('/prijava', ['email' => $intake->email, 'password' => 'servis123'])
            ->assertRedirect('/nalogi');
        $this->assertAuthenticatedAs($intake);

        $response = $this->post('/nalogi', [
            'customer_id' => $bike->customer_id,
            'bicycle_id' => $bike->id,
            'reported_issue' => 'Zadnja zavora pri vrtenju drgne.',
            'expected_on' => '2026-12-04',
            'assigned_to' => $mechanic->id,
        ]);
        $order = ServiceOrder::latest('id')->firstOrFail();
        $response->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::Received, $order->status);
        $this->assertEquals($mechanic->id, $order->assigned_to);
        $this->get(route('orders.receipt', [$order, 'sprejem']))
            ->assertOk()->assertSee('Potrdilo o sprejemu')->assertSee('Zadnja zavora pri vrtenju drgne.');
        $this->get(route('orders.receipt', [$order, 'izrocitev']))->assertNotFound();

        $this->actingAs($mechanic)->put(route('orders.save-estimate', $order), $this->estimate('save'))
            ->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::Received, $order->fresh()->status);

        $this->put(route('orders.save-estimate', $order), $this->estimate('submit', 1))
            ->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::AwaitingApproval, $order->fresh()->status);
        $this->assertSame(2600, $order->fresh()->totalCents());

        $this->actingAs($intake)->post(route('orders.decide', $order), [
            'decision' => 'approved',
            'decision_channel' => 'phone',
        ])->assertRedirect(route('orders.show', $order));

        $this->actingAs($mechanic)->post(route('orders.wait', $order), ['note' => 'Čakamo na dobavo zavornih oblog.'])
            ->assertRedirect(route('orders.show', $order));
        $this->assertSame(OrderStatus::WaitingForPart, $order->fresh()->status);
        $this->post(route('orders.ready', $order))->assertSessionHasErrors('status');
        $this->post(route('orders.resume', $order))->assertRedirect();
        $this->post(route('orders.ready', $order))->assertRedirect();
        $this->actingAs($intake)->post(route('orders.handover', $order))->assertRedirect();

        $order->refresh();
        $this->assertSame(OrderStatus::HandedOver, $order->status);
        $this->assertSame('approved', $order->decision);
        $this->assertSame(
            [
                OrderStatus::Received, OrderStatus::AwaitingApproval, OrderStatus::InRepair,
                OrderStatus::WaitingForPart, OrderStatus::InRepair, OrderStatus::Ready, OrderStatus::HandedOver,
            ],
            $order->events->pluck('status')->all(),
        );
        $this->assertSame(
            [$intake->id, $mechanic->id, $intake->id, $mechanic->id, $mechanic->id, $mechanic->id, $intake->id],
            $order->events->pluck('user_id')->all(),
        );
        $this->get(route('orders.show', $order))
            ->assertOk()->assertSee('Izročeno')->assertSee('26,00 €')->assertSee('Servisna zgodovina kolesa')
            ->assertSee('Čakamo na dobavo zavornih oblog.');
        $this->get(route('orders.receipt', [$order, 'izrocitev']))
            ->assertOk()->assertSee('Izročeno po popravilu')->assertSee('26,00 €');
        $this->get(route('orders.index', ['q' => '#' . $order->id, 'status' => 'all']))
            ->assertOk()->assertSee('Mestno kolo');
    }

    public function test_a_declined_estimate_keeps_the_bike_available_for_handover(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::AwaitingApproval)->firstOrFail();
        $show = route('orders.show', $order);

        $this->actingAs($intake)->from($show)->post(route('orders.decide', $order), [
            'decision' => 'declined',
        ])->assertRedirect($show)->assertSessionHasErrors('decision_channel');
        $this->assertSame(OrderStatus::AwaitingApproval, $order->fresh()->status);
        $this->assertNull($order->fresh()->decision);
        $this->get($show)->assertSee('value="declined" checked', false);

        $this->post(route('orders.decide', $order), [
            'decision' => 'declined',
            'decision_channel' => 'in_person',
        ])->assertRedirect();
        $this->assertSame(OrderStatus::Ready, $order->fresh()->status);
        $this->get(route('orders.show', $order))->assertSee('Brez popravila')->assertSee('Zavrnjeno · osebno');
        $this->post(route('orders.handover', $order))->assertRedirect();
        $this->assertSame(OrderStatus::HandedOver, $order->fresh()->status);
        $this->assertFalse($order->events()->where('status', OrderStatus::InRepair)->exists());
        $this->get(route('orders.receipt', [$order, 'izrocitev']))
            ->assertOk()->assertSee('Izročeno brez popravila')->assertDontSee('Odobrena ocena stroška');
    }

    public function test_invalid_amounts_and_disallowed_status_changes_preserve_the_order(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::Received)->firstOrFail();

        $invalid = $this->estimate('submit');
        $invalid['items'][0]['price'] = '16,999';
        $this->actingAs($mechanic)->put(route('orders.save-estimate', $order), $invalid)
            ->assertSessionHasErrors('items.0.price');
        $this->post(route('orders.ready', $order))->assertSessionHasErrors('status');
        $this->post(route('orders.wait', $order), ['note' => 'Čakamo na verigo.'])->assertSessionHasErrors('status');
        $this->actingAs($intake)->post(route('orders.handover', $order))->assertSessionHasErrors('status');
        $this->assertSame(OrderStatus::Received, $order->fresh()->status);
        $this->assertSame(0, $order->items()->count());
        $this->assertSame(1, $order->events()->count());

        $this->actingAs($mechanic)->put(route('orders.save-estimate', $order), $this->estimate('submit'))
            ->assertRedirect();
        $modified = $this->estimate('submit');
        $modified['items'][0]['price'] = '40';
        $this->put(route('orders.save-estimate', $order), $modified)->assertSessionHasErrors('status');
        $this->actingAs($intake)->delete(route('orders.destroy', $order))->assertSessionHasErrors('status');
        $this->assertSame(2600, $order->fresh()->totalCents());
        $this->assertSame(2, $order->events()->count());
    }

    public function test_intake_rejects_a_bike_from_another_customer_and_can_correct_or_remove_a_new_order(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $bike = Bicycle::where('name', 'Treking kolo')->firstOrFail();
        $wrongCustomer = Customer::where('id', '!=', $bike->customer_id)->firstOrFail();

        $this->actingAs($intake)->post(route('orders.store'), [
            'customer_id' => $wrongCustomer->id,
            'bicycle_id' => $bike->id,
            'reported_issue' => 'Prazna pnevmatika.',
        ])->assertSessionHasErrors('bicycle_id');
        $this->assertDatabaseMissing('service_orders', ['reported_issue' => 'Prazna pnevmatika.']);

        $this->post(route('orders.store'), [
            'customer_name' => 'Stranka 6',
            'phone' => '000 000 006',
            'bicycle_name' => 'Modro mestno kolo',
            'reported_issue' => 'Prazna pnevmatika.',
        ])->assertRedirect();
        $order = ServiceOrder::latest('id')->firstOrFail();
        $this->patch(route('orders.update', $order), ['reported_issue' => 'Prednja pnevmatika je prazna.'])->assertRedirect();
        $this->assertSame('Prednja pnevmatika je prazna.', $order->fresh()->reported_issue);
        $this->delete(route('orders.destroy', $order))->assertRedirect(route('orders.index'));
        $this->assertDatabaseMissing('service_orders', ['id' => $order->id]);
        $this->assertDatabaseMissing('order_events', ['service_order_id' => $order->id]);
    }

    public function test_routes_require_login_and_enforce_employee_roles(): void
    {
        $order = ServiceOrder::firstOrFail();
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $mechanic = User::where('role', 'serviser')->firstOrFail();

        $this->get('/nalogi')->assertRedirect('/prijava');
        $this->post('/prijava', ['email' => $intake->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->actingAs($mechanic)->get(route('orders.create'))->assertForbidden();
        $this->get(route('orders.receipt', [$order, 'sprejem']))->assertForbidden();
        $this->patch(route('orders.assign', $order), ['assigned_to' => $mechanic->id])->assertForbidden();
        $this->post(route('orders.decide', $order))->assertForbidden();
        $this->actingAs($intake)->get(route('orders.estimate', $order))->assertForbidden();
        $this->post(route('orders.ready', $order))->assertForbidden();
        $this->post(route('logout'))->assertRedirect('/prijava');
        $this->assertGuest();
    }

    public function test_outdated_estimate_cannot_overwrite_the_saved_draft(): void
    {
        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::Received)->firstOrFail();
        $edit = route('orders.estimate', $order);
        $save = route('orders.save-estimate', $order);

        $this->actingAs($mechanic)->get($edit)->assertOk();
        $this->put($save, $this->estimate('save'))->assertRedirect(route('orders.show', $order));
        $stale = $this->estimate('submit');
        $stale['diagnosis'] = 'Zastarel opis.';
        $this->put($save, $stale)->assertRedirect($edit)->assertSessionHasErrors([
            'estimate_revision' => 'Ocena je bila medtem spremenjena. Prikazana je zadnja shranjena različica.',
        ]);
        $this->get($edit)->assertSee('Obrabljene zavorne obloge.')
            ->assertDontSee('Zastarel opis.');
        $this->assertSame(1, $order->fresh()->estimate_revision);
        $this->assertSame(OrderStatus::Received, $order->fresh()->status);
        $this->assertSame(2600, $order->fresh()->totalCents());
    }

    public function test_assignment_and_queue_filters_respect_role_deadline_and_status(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::Received)->firstOrFail();
        $assign = route('orders.assign', $order);

        $this->actingAs($intake)->patch($assign, ['assigned_to' => $intake->id])
            ->assertSessionHasErrors('assigned_to');
        $this->patch($assign, ['assigned_to' => $mechanic->id])->assertRedirect();
        $this->assertEquals($mechanic->id, $order->fresh()->assigned_to);
        $this->actingAs($mechanic)->get(route('orders.index', ['serviser' => 'moji', 'status' => 'received']))
            ->assertOk()->assertSee('Mestno kolo')->assertDontSee('Treking kolo');
        $this->get(route('orders.index', ['zamujeni' => 1, 'status' => 'waiting_for_part']))
            ->assertOk()->assertSee('Tovorno kolo')->assertDontSee('Mestno kolo');
        $this->get(route('orders.index', ['status' => 'ready']))
            ->assertOk()->assertSee('Pripravljeno za prevzem')->assertDontSee('Tovorno kolo');
        $this->actingAs($intake)->patch($assign, ['assigned_to' => null])->assertRedirect();
        $this->assertNull($order->fresh()->assigned_to);
        $ready = ServiceOrder::where('status', OrderStatus::Ready)->firstOrFail();
        $this->patch(route('orders.assign', $ready), ['assigned_to' => $mechanic->id])->assertSessionHasErrors('status');
    }

    public function test_demo_accounts_are_gated_and_new_accounts_have_no_workshop_role(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $this->get('/prijava')->assertSee('Predstavitveni računi')->assertSee('servis123')->assertSee('rok@servis.test');

        config(['workshop.demo_enabled' => false]);
        $this->get('/prijava')->assertDontSee('Predstavitveni računi')->assertDontSee('servis123');
        $this->post('/prijava', ['email' => $intake->email, 'password' => 'servis123'])->assertSessionHasErrors('email');
        $this->post('/prijava', ['email' => 'rok@servis.test', 'password' => 'servis123'])->assertSessionHasErrors('email');
        $this->actingAs($intake)->get('/nalogi')->assertForbidden();

        $new = User::factory()->create()->refresh();
        $this->assertSame('', $new->role);
        $this->actingAs($new)->get('/nalogi')->assertForbidden();
    }

    public function test_private_pages_and_receipts_send_security_headers(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeaderContains('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertCookie(config('session.cookie'));

        $intake = User::where('role', 'sprejem')->firstOrFail();
        $order = ServiceOrder::firstOrFail();
        $this->actingAs($intake)->get(route('orders.show', $order))
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
        $this->get(route('orders.receipt', [$order, 'sprejem']))
            ->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
    }

    public function test_login_attempts_are_limited_per_account_and_client(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login'), ['email' => 'neza@servis.test', 'password' => 'napačno'])
                ->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $this->postJson(route('login'), ['email' => 'NEZA@SERVIS.TEST', 'password' => 'napačno'])
            ->assertStatus(429)->assertHeader('Retry-After');
        $this->postJson(route('login'), ['email' => 'rok@servis.test', 'password' => 'napačno'])
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertGuest();
    }

    public function test_intake_can_reschedule_a_pickup_without_overwriting_the_repair_note(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::WaitingForPart)->firstOrFail();
        $originalDeadline = $order->expected_on->toDateString();
        $deadline = today()->addDays(3);
        $show = route('orders.show', $order);
        $change = route('orders.reschedule-pickup', $order);
        $data = [
            'previous_expected_on' => $originalDeadline,
            'expected_on' => $deadline->toDateString(),
            'pickup_reason' => 'Dobava obroča je prestavljena.',
        ];

        $this->actingAs($mechanic)->get($show)->assertDontSee('Spremeni rok prevzema');
        $this->patch($change, $data)->assertForbidden();
        $this->actingAs($intake)->get($show)->assertSee('Rok je potekel')->assertSee('Spremeni rok prevzema');
        $this->from($show)->patch($change, array_replace($data, ['expected_on' => today()->subDay()->toDateString()]))
            ->assertSessionHasErrors('expected_on');
        $this->patch($change, array_replace($data, ['pickup_reason' => '']))
            ->assertSessionHasErrors('pickup_reason');
        $this->patch($change, $data)->assertRedirect($show);

        $order->refresh();
        $this->assertSame(OrderStatus::WaitingForPart, $order->status);
        $this->assertSame($deadline->toDateString(), $order->expected_on->toDateString());
        $this->assertFalse($order->isOverdue());
        $this->assertDatabaseHas('order_events', [
            'service_order_id' => $order->id,
            'user_id' => $intake->id,
            'kind' => OrderEvent::PICKUP_DATE_CHANGE,
            'note' => today()->subDay()->format('d. m. Y') . ' → ' . $deadline->format('d. m. Y') . '. Dobava obroča je prestavljena.',
        ]);
        $this->get($show)->assertSeeInOrder([
            'Serviser nadaljuje po dobavi dela',
            'Čakamo na nov zadnji obroč ustrezne širine.',
            'Rok prevzema spremenjen',
            'Dobava obroča je prestavljena.',
        ])->assertDontSee('Rok je potekel');

        $this->patch($change, $data)->assertSessionHasErrors('expected_on');
        $this->assertSame(1, $order->events()->where('kind', OrderEvent::PICKUP_DATE_CHANGE)->count());
        $this->patch($change, [
            'previous_expected_on' => $deadline->toDateString(),
            'expected_on' => null,
            'pickup_reason' => 'Na potrditev dobave še čakamo.',
        ])->assertRedirect($show);
        $this->assertNull($order->fresh()->expected_on);
    }

    public function test_intake_lookup_reuses_a_customers_own_bikes_and_preserves_the_selection_on_error(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $bike = Bicycle::where('name', 'Mestno kolo')->firstOrFail();
        $url = route('orders.create', ['stranka' => $bike->customer_id]);

        $this->actingAs($intake)->get(route('orders.create'))->assertDontSee('Mestno kolo');
        $this->get(route('orders.create', ['iskanje' => '(000)000-001']))
            ->assertOk()->assertSee('Stranka 1')->assertDontSee('Stranka 2');
        $this->get($url)->assertOk()->assertSee('Mestno kolo')->assertDontSee('Treking kolo');
        $this->from($url)->post(route('orders.store'), ['customer_id' => $bike->customer_id, 'bicycle_id' => $bike->id])
            ->assertRedirect($url)->assertSessionHasErrors('reported_issue');
        $this->get($url)->assertSee('value="' . $bike->id . '" selected', false);
        $this->get(route('orders.index', ['q' => '(000)000-001']))->assertSee('Mestno kolo')->assertDontSee('Treking kolo');

        $mechanic = User::where('role', 'serviser')->firstOrFail();
        $order = $bike->orders()->where('status', OrderStatus::Received)->firstOrFail();
        $this->actingAs($mechanic)->get(route('orders.show', $order))
            ->assertOk()->assertSee('Stranka 1')->assertDontSee($bike->customer->phone);
        $this->get(route('orders.index', ['q' => '(000)000-001']))->assertDontSee('Mestno kolo');
        $this->get(route('orders.index', ['q' => 'Stranka 1']))->assertSee('Mestno kolo');
    }

    public function test_first_estimate_assigns_an_unassigned_order_and_keeps_an_existing_assignee(): void
    {
        $miha = User::where('email', 'miha@servis.test')->firstOrFail();
        $rok = User::where('email', 'rok@servis.test')->firstOrFail();
        $order = ServiceOrder::where('status', OrderStatus::Received)->firstOrFail();

        $this->get('/nalogi')->assertRedirect('/prijava');
        $this->post('/prijava', ['email' => $rok->email, 'password' => 'servis123'])
            ->assertRedirect(route('orders.index', ['serviser' => 'moji']));
        $this->assertAuthenticatedAs($rok);
        $this->put(route('orders.save-estimate', $order), $this->estimate('save'))->assertRedirect();
        $this->assertEquals($rok->id, $order->fresh()->assigned_to);
        $this->get(route('orders.index', ['serviser' => 'moji']))
            ->assertSee('Moji nalogi')->assertSee('Mestno kolo')->assertDontSee('Treking kolo');

        $this->actingAs($miha)->put(route('orders.save-estimate', $order), $this->estimate('submit', 1))->assertRedirect();
        $this->assertEquals($rok->id, $order->fresh()->assigned_to);
        $this->get(route('orders.show', $order))->assertSee('Sprejem zabeleži odločitev');
    }

    public function test_each_order_shows_the_same_bicycle_history_and_marks_the_open_order(): void
    {
        $intake = User::where('role', 'sprejem')->firstOrFail();
        $orders = Bicycle::where('name', 'Mestno kolo')->firstOrFail()->orders()->latest()->latest('id')->get();
        [$newer, $older] = $orders->all();
        $this->assertSame(OrderStatus::HandedOver, $older->status);
        $this->assertTrue($older->created_at->lt($newer->created_at));

        foreach ($orders as $order) {
            $other = $order->is($newer) ? $older : $newer;
            $this->actingAs($intake)->get(route('orders.show', $order))
                ->assertOk()
                ->assertViewHas('bikeOrders', fn ($history) => $history->modelKeys() === $orders->modelKeys())
                ->assertSee('aria-current="true"', false)
                ->assertSee('Ta nalog')
                ->assertSee($other->reported_issue)
                ->assertSee(route('orders.show', $other));
        }
    }

    public function test_calendar_shows_pickup_deadlines_for_the_selected_week(): void
    {
        $intake = User::where('email', 'neza@servis.test')->firstOrFail();
        $miha = User::where('email', 'miha@servis.test')->firstOrFail();
        $order = Bicycle::where('name', 'Gorsko kolo')->firstOrFail()->orders()->firstOrFail();
        $closed = ServiceOrder::where('status', OrderStatus::HandedOver)->firstOrFail();
        $closed->update(['expected_on' => $order->expected_on]);
        $week = ['teden' => $order->expected_on->toDateString()];
        $url = route('orders.calendar', $week);

        $this->get($url)->assertRedirect('/prijava');
        $this->actingAs($intake)->get($url)->assertOk()
            ->assertSee('Koledar rokov')->assertSee('Gorsko kolo')
            ->assertDontSee(route('orders.show', $closed))
            ->assertDontSee('Cestno kolo');
        $this->get(route('orders.calendar', [...$week, 'moji' => 1]))->assertSee('Gorsko kolo');
        $this->actingAs($miha)->get(route('orders.calendar', [...$week, 'moji' => 1]))
            ->assertDontSee('Gorsko kolo');

        $later = Bicycle::where('name', 'Cestno kolo')->firstOrFail()->orders()->firstOrFail();
        $this->get(route('orders.calendar', ['teden' => $later->expected_on->toDateString()]))
            ->assertSee('Cestno kolo')->assertDontSee('Gorsko kolo');
        $this->get(route('orders.calendar', ['teden' => '2026-02-31']))->assertOk();
    }

    public function test_empty_calendar_week_links_to_the_nearest_pickups_in_the_selected_scope(): void
    {
        $intake = User::where('email', 'neza@servis.test')->firstOrFail();
        $rok = User::where('email', 'rok@servis.test')->firstOrFail();
        $gap = today()->startOfWeek()->addWeeks(4);
        $previous = $gap->copy()->subDays(3)->toDateString();
        $nextForMiha = $gap->copy()->addDays(10)->toDateString();
        $nextForRok = $gap->copy()->addDays(17)->toDateString();
        $closedDate = $gap->copy()->addDays(8)->toDateString();

        Bicycle::where('name', 'Gorsko kolo')->firstOrFail()->orders()->update(['expected_on' => $previous]);
        Bicycle::where('name', 'Treking kolo')->firstOrFail()->orders()->update(['expected_on' => $nextForMiha]);
        Bicycle::where('name', 'Cestno kolo')->firstOrFail()->orders()->update(['expected_on' => $nextForRok]);
        ServiceOrder::where('status', OrderStatus::HandedOver)->update(['expected_on' => $closedDate]);

        $view = ['teden' => $gap->toDateString()];
        $this->actingAs($intake)->get(route('orders.calendar', $view))->assertOk()
            ->assertSee('V tem tednu ni dogovorjenih prevzemov.')
            ->assertSee(route('orders.calendar', ['teden' => $previous]))
            ->assertSee(route('orders.calendar', ['teden' => $nextForMiha]))
            ->assertDontSee(route('orders.calendar', ['teden' => $closedDate]));

        $this->actingAs($rok)->get(route('orders.calendar', [...$view, 'moji' => 1]))->assertOk()
            ->assertSee(route('orders.calendar', ['moji' => 1, 'teden' => $previous]))
            ->assertSee(route('orders.calendar', ['moji' => 1, 'teden' => $nextForRok]))
            ->assertDontSee(route('orders.calendar', ['moji' => 1, 'teden' => $nextForMiha]));

        $this->get(route('orders.calendar', ['moji' => 1, 'teden' => $nextForRok]))->assertOk()
            ->assertSee('Cestno kolo')
            ->assertDontSee('Najbližji roki');
    }

    public function test_existing_demo_email_is_renamed_without_changing_the_employee_id(): void
    {
        $miha = User::where('email', 'miha@servis.test')->firstOrFail();
        $miha->forceFill(['email' => 'serviser@servis.test'])->save();
        $this->assertFalse($miha->canAccessWorkshop());

        $this->seed(\Database\Seeders\DemoEmployeesSeeder::class);

        $this->assertSame('miha@servis.test', $miha->fresh()->email);
        $this->assertDatabaseMissing('users', ['email' => 'serviser@servis.test']);
    }

    private function estimate(string $intent, int $revision = 0): array
    {
        return [
            'intent' => $intent,
            'estimate_revision' => $revision,
            'diagnosis' => 'Obrabljene zavorne obloge.',
            'items' => [
                ['kind' => 'material', 'description' => 'Zavorne obloge', 'quantity' => 1, 'price' => '16,00'],
                ['kind' => 'labor', 'description' => 'Menjava in nastavitev', 'quantity' => 1, 'price' => '10.00'],
            ],
        ];
    }
}
