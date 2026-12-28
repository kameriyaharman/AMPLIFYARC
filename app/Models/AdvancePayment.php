<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Token or booking money taken before a deal is final. It is held for the customer and is not company income. */
class AdvancePayment extends Payment
{
    public const STATES = ['held' => 'Held', 'adjusted' => 'Adjusted in deal', 'refunded' => 'Refunded'];

    protected $casts = ['amount' => 'float', 'paid_on' => 'date', 'settled_on' => 'date', 'voided_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }
}
