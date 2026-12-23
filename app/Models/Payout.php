<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payout extends Model
{
    use Audited;

    protected $casts = ['collected' => 'float', 'fee' => 'float', 'deductions' => 'float', 'net' => 'float', 'paid' => 'float'];

    public function due(): BelongsTo
    {
        return $this->belongsTo(RentDue::class, 'rent_due_id');
    }

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PayoutPayment::class);
    }

    public function pending(): float
    {
        return round($this->net - $this->paid, 2);
    }

    public function auditLabel(): string
    {
        return "owner payout #{$this->id}";
    }
}
