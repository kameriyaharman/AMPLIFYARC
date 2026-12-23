<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RentPayment extends Payment
{
    protected static function booted(): void
    {
        static::created(fn ($p) => $p->forceFill(['receipt_no' => 'AAT-R-'.(1000 + $p->id)])->saveQuietly());
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RentAllocation::class);
    }
}
