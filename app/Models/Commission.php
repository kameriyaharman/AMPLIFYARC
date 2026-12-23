<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Commission extends Model
{
    use Audited;

    protected $casts = ['expected' => 'float', 'earned' => 'float', 'paid' => 'float', 'percent' => 'float', 'fixed' => 'float', 'is_cancelled' => 'boolean'];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CommissionPayment::class);
    }

    public function scopeLive(Builder $q): void
    {
        $q->where('is_cancelled', false);
    }

    public function pending(): float
    {
        return round($this->earned - $this->paid, 2);
    }

    public function ruleLabel(): string
    {
        return match ($this->type) {
            'fixed' => inr($this->fixed).' fixed',
            'custom' => inr($this->fixed).' + '.(float) $this->percent.'%',
            default => (float) $this->percent.'%',
        };
    }

    public function auditLabel(): string
    {
        return "commission of deal #{$this->deal_id}";
    }
}
