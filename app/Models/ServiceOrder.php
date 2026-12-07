<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class ServiceOrder extends Model
{
    protected $fillable = [
        'status', 'reported_issue', 'expected_on', 'diagnosis', 'decision', 'decision_channel', 'assigned_to',
    ];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'expected_on' => 'date', 'estimate_revision' => 'integer'];
    }

    public function bicycle(): BelongsTo
    {
        return $this->belongsTo(Bicycle::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class)->orderBy('id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function isOverdue(): bool
    {
        return $this->status !== OrderStatus::HandedOver && $this->expected_on?->lt(today()) === true;
    }

    public function nextActionFor(User $employee): string
    {
        if ($employee->role === 'sprejem' && $this->status === OrderStatus::Received && $this->assigned_to === null) {
            return 'Dodeli serviserja';
        }

        return $this->status->nextAction($employee->role);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public function totalCents(): int
    {
        return $this->items->sum(fn (EstimateItem $item) => $item->lineTotalCents());
    }

    public static function euros(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.') . ' €';
    }

    public function recordStatus(OrderStatus $status, User $employee, ?string $note = null): void
    {
        $this->update(['status' => $status]);
        $this->events()->create(['status' => $status, 'user_id' => $employee->id, 'note' => $note]);
    }

    public static function lockInStatus(int $id, OrderStatus ...$statuses): self
    {
        $order = self::query()->lockForUpdate()->findOrFail($id);

        if (! in_array($order->status, $statuses, true)) {
            throw ValidationException::withMessages([
                'status' => 'Stanje naloga se je spremenilo. Preverite trenutno stanje in poskusite znova.',
            ]);
        }

        return $order;
    }
}
