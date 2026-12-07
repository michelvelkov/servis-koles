<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    public const STATUS_CHANGE = 'status';
    public const PICKUP_DATE_CHANGE = 'pickup_date';

    protected $fillable = ['kind', 'status', 'user_id', 'note'];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function label(): string
    {
        return $this->kind === self::PICKUP_DATE_CHANGE ? 'Rok prevzema spremenjen' : $this->status->label();
    }
}
