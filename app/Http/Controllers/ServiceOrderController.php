<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\ServiceOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ServiceOrderController extends Controller
{
    public function index(Request $request): View
    {
        $query = $request->query('q');
        $search = is_string($query) ? Str::limit(trim($query), 100, '') : '';
        $requestedStatus = $request->query('status', 'open');
        $filter = is_string($requestedStatus) ? $requestedStatus : 'open';
        $status = OrderStatus::tryFrom($filter);
        $mechanics = $this->mechanics();
        $assignment = $request->query('serviser');
        $overdue = $request->boolean('zamujeni');
        $canSeePhone = $request->user()->can('intake', ServiceOrder::class);
        $orders = ServiceOrder::query()->with(['bicycle:id,customer_id,name', 'bicycle.customer:id,name', 'assignee:id,name']);

        if ($status !== null) {
            $orders->where('status', $status);
        } elseif ($filter !== 'all') {
            $filter = 'open';
            $orders->where('status', '!=', OrderStatus::HandedOver);
        }

        if ($assignment === 'nedodeljeni') {
            $orders->whereNull('assigned_to');
        } elseif ($assignment === 'moji' && $request->user()->role === 'serviser') {
            $orders->where('assigned_to', $request->user()->id);
        } elseif (is_string($assignment) && $mechanics->contains(fn (User $mechanic) => (string) $mechanic->id === $assignment)) {
            $orders->where('assigned_to', $assignment);
        } else {
            $assignment = null;
        }

        if ($overdue) {
            $orders->where('status', '!=', OrderStatus::HandedOver)
                ->where('expected_on', '<', today()->toDateString());
        }

        if ($search !== '') {
            $pattern = '%' . $search . '%';
            $orders->where(function (Builder $query) use ($search, $pattern, $canSeePhone) {
                $query->whereHas('bicycle', function (Builder $bike) use ($search, $pattern, $canSeePhone) {
                    $bike->whereLike('name', $pattern)
                        ->orWhereHas('customer', fn (Builder $customer) => $customer->matchingContact($search, $canSeePhone));
                });

                if (preg_match('/^#?([0-9]{1,15})$/D', $search, $id)) {
                    $query->orWhere('id', (int) $id[1]);
                }
            });
        }

        return view('orders.index', [
            'orders' => $orders->orderByRaw('expected_on is null')->orderBy('expected_on')->latest('id')
                ->paginate(12, ['id', 'bicycle_id', 'status', 'expected_on', 'decision', 'assigned_to'])->withQueryString(),
            'search' => $search,
            'filter' => $filter,
            'statuses' => OrderStatus::cases(),
            'mechanics' => $mechanics,
            'assignment' => $assignment,
            'overdue' => $overdue,
            'canSeePhone' => $canSeePhone,
        ]);
    }

    public function create(Request $request): View
    {
        $id = filter_var($request->old('customer_id', $request->query('stranka')), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $customer = $id === false ? null : Customer::find($id);
        $query = $request->query('iskanje');
        $search = is_string($query) ? Str::limit(trim($query), 100, '') : '';
        $matches = $customer === null && Str::length($search) >= 2
            ? Customer::query()->matchingContact($search)->orderBy('name')->orderBy('id')->limit(9)->get(['id', 'name', 'phone'])
            : collect();

        return view('orders.intake', [
            'order' => new ServiceOrder,
            'customer' => $customer,
            'bicycles' => $customer?->bicycles()->orderBy('name')->get(['id', 'name']) ?? collect(),
            'customerSearch' => $search,
            'customerMatches' => $matches->take(8),
            'moreCustomers' => $matches->count() > 8,
            'mechanics' => $this->mechanics(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...$this->intakeRules(),
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['required_without:customer_id', 'nullable', 'string', 'max:120'],
            'phone' => ['required_without:customer_id', 'nullable', 'string', 'max:40'],
            'bicycle_id' => ['nullable', 'integer', 'exists:bicycles,id'],
            'bicycle_name' => ['required_without:bicycle_id', 'nullable', 'string', 'max:120'],
            'assigned_to' => ['nullable', 'integer', Rule::in($this->mechanics()->modelKeys())],
        ]);

        $order = DB::transaction(function () use ($data, $request) {
            $customer = isset($data['customer_id'])
                ? Customer::findOrFail($data['customer_id'])
                : Customer::create(['name' => $data['customer_name'], 'phone' => $data['phone']]);

            if (isset($data['bicycle_id'])) {
                $bicycle = $customer->bicycles()->find($data['bicycle_id']);

                if ($bicycle === null) {
                    throw ValidationException::withMessages(['bicycle_id' => 'Izbrano kolo ne pripada tej stranki.']);
                }
            } else {
                $bicycle = $customer->bicycles()->create(['name' => $data['bicycle_name']]);
            }

            $order = $bicycle->orders()->create([
                'status' => OrderStatus::Received,
                'reported_issue' => $data['reported_issue'],
                'expected_on' => $data['expected_on'] ?? null,
                'assigned_to' => $data['assigned_to'] ?? null,
            ]);

            $order->events()->create(['status' => OrderStatus::Received, 'user_id' => $request->user()->id]);

            return $order;
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Servisni nalog je odprt.');
    }

    public function show(Request $request, ServiceOrder $order): View
    {
        $intake = $request->user()->can('intake', ServiceOrder::class);
        $customerRelation = $intake ? 'bicycle.customer' : 'bicycle.customer:id,name';
        $order->load([$customerRelation, 'assignee', 'items', 'events.employee']);

        return view('orders.show', [
            'order' => $order,
            'bikeOrders' => $order->bicycle->orders()->latest()->latest('id')
                ->get(['id', 'created_at', 'reported_issue', 'status', 'decision']),
            'mechanics' => $intake && in_array($order->status, OrderStatus::assignable(), true) ? $this->mechanics() : [],
            'canSeePhone' => $intake,
        ]);
    }

    public function edit(ServiceOrder $order): View|RedirectResponse
    {
        if ($order->status !== OrderStatus::Received) {
            return redirect()->route('orders.show', $order);
        }

        return view('orders.intake', ['order' => $order->load('bicycle.customer')]);
    }

    public function update(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate($this->intakeRules());

        DB::transaction(function () use ($order, $data) {
            $locked = ServiceOrder::lockInStatus($order->id, OrderStatus::Received);
            $locked->update(['reported_issue' => $data['reported_issue'], 'expected_on' => $data['expected_on'] ?? null]);
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Nalog je posodobljen.');
    }

    public function destroy(ServiceOrder $order): RedirectResponse
    {
        DB::transaction(function () use ($order) {
            ServiceOrder::lockInStatus($order->id, OrderStatus::Received)->delete();
        });

        return redirect()->route('orders.index')->with('notice', 'Nalog je izbrisan.');
    }

    public function assign(Request $request, ServiceOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'assigned_to' => ['present', 'nullable', 'integer', Rule::in($this->mechanics()->modelKeys())],
        ]);

        DB::transaction(function () use ($order, $data) {
            $locked = ServiceOrder::lockInStatus($order->id, ...OrderStatus::assignable());
            $locked->update($data);
        });

        return redirect()->route('orders.show', $order)->with('notice', 'Dodelitev serviserja je shranjena.');
    }

    private function mechanics(): Collection
    {
        return User::query()->where('role', 'serviser')
            ->whereNotIn('email', config('workshop.legacy_demo_emails'))
            ->when(! config('workshop.demo_enabled'), function (Builder $query) {
                $query->whereNotIn('email', array_keys(config('workshop.demo_accounts')));
            })
            ->orderBy('name')->get(['id', 'name']);
    }

    private function intakeRules(): array
    {
        return [
            'reported_issue' => ['required', 'string', 'max:2000'],
            'expected_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
