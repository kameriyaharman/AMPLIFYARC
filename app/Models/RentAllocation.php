<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RentAllocation extends Model
{
    public $timestamps = false;

    protected $casts = ['amount' => 'float', 'fee' => 'float'];

    public function due(): BelongsTo
    {
        return $this->belongsTo(RentDue::class, 'rent_due_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(RentPayment::class, 'rent_payment_id');
    }
}
