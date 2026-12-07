<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    protected $fillable = ['name', 'phone'];

    public function scopeMatchingContact(Builder $query, string $search, bool $includePhone = true): Builder
    {
        $name = '%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $digits = preg_replace('/\D/', '', $search);

        return $query->where(function (Builder $contact) use ($search, $name, $digits, $includePhone) {
            $contact->whereRaw("name like ? escape '!'", [$name]);

            if ($includePhone && $digits !== '' && preg_match('/^\+?[\d ().-]+$/D', $search)) {
                // Stored phone numbers may include spaces or separators.
                $contact->orWhereRaw(
                    "replace(replace(replace(replace(replace(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '.', '') like ?",
                    ['%' . $digits . '%'],
                );
            }
        });
    }

    public function bicycles(): HasMany
    {
        return $this->hasMany(Bicycle::class);
    }

    public function dialingNumber(): ?string
    {
        $digits = preg_replace('/\D/', '', $this->phone);

        return strlen($digits) < 3 ? null : (str_starts_with(ltrim($this->phone), '+') ? '+' : '') . $digits;
    }
}
