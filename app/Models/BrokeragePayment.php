<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BrokeragePayment extends Payment
{
    public function brokerage(): BelongsTo
    {
        return $this->belongsTo(Brokerage::class);
    }
}
