<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayoutPayment extends Payment
{
    public function payout(): BelongsTo
    {
        return $this->belongsTo(Payout::class);
    }
}
