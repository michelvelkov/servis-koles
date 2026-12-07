<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstimateItem extends Model
{
    protected $fillable = ['kind', 'description', 'quantity', 'unit_cents'];

    public function kindLabel(): string
    {
        return $this->kind === 'labor' ? 'Delo' : 'Material';
    }

    public function lineTotalCents(): int
    {
        return $this->quantity * $this->unit_cents;
    }
}
