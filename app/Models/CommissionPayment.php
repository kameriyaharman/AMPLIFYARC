<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommissionPayment extends Payment
{
    public function commission(): BelongsTo
    {
        return $this->belongsTo(Commission::class);
    }
}
