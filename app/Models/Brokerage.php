<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Brokerage extends Model
{
    use Audited;

    protected $casts = ['amount' => 'float', 'received' => 'float'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(BrokeragePayment::class);
    }

    public function scopeOutstanding(Builder $q): void
    {
        $q->whereIn('status', ['pending', 'partial']);
    }

    public function pending(): float
    {
        return in_array($this->status, ['waived', 'cancelled'], true) ? 0 : round($this->amount - $this->received, 2);
    }

    public function auditLabel(): string
    {
        return "{$this->party} brokerage of deal #{$this->deal_id}";
    }
}
