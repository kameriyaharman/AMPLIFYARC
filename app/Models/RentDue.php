<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class RentDue extends Model
{
    protected $casts = ['period_start' => 'date', 'due_date' => 'date', 'paid_on' => 'date', 'rent' => 'float', 'maintenance' => 'float', 'amount' => 'float', 'paid' => 'float'];

    public function tenancy(): BelongsTo
    {
        return $this->belongsTo(Tenancy::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(RentAllocation::class);
    }

    public function payout(): HasOne
    {
        return $this->hasOne(Payout::class);
    }

    public static function overdueBefore()
    {
        return today()->subDays((int) setting('grace_days'));
    }

    /** Dues that still carry a balance. Balances of vacated and renewed tenancies stay visible. */
    public function scopeUnpaid(Builder $q): void
    {
        $q->whereIn('rent_dues.status', ['pending', 'partial']);
    }

    public function scopeOverdue(Builder $q): void
    {
        $q->unpaid()->whereDate('due_date', '<', self::overdueBefore());
    }

    public function scopeState(Builder $q, ?string $state): void
    {
        match ($state) {
            'pending' => $q->where('rent_dues.status', 'pending')->whereDate('due_date', '>=', self::overdueBefore()),
            'partial' => $q->where('rent_dues.status', 'partial'),
            'overdue' => $q->overdue(),
            'paid' => $q->where('rent_dues.status', 'paid')->where(fn ($q) => $q->whereColumn('paid_on', '>=', 'due_date')->orWhereDate('period_start', '<=', today())),
            'advance' => $q->where('rent_dues.status', 'paid')->whereColumn('paid_on', '<', 'due_date')->whereDate('period_start', '>', today()),
            'unpaid' => $q->unpaid(),
            'prior', 'cancelled' => $q->where('rent_dues.status', $state),
            default => null,
        };
    }

    public function state(): string
    {
        return match (true) {
            in_array($this->status, ['pending', 'partial'], true) && $this->due_date->lt(self::overdueBefore()) => 'overdue',
            $this->status === 'paid' && $this->paid_on?->lt($this->due_date) && $this->period_start->isFuture() => 'advance',
            default => $this->status,
        };
    }

    public function balance(): float
    {
        return in_array($this->status, ['pending', 'partial'], true) ? round($this->amount - $this->paid, 2) : 0;
    }

    public function monthLabel(): string
    {
        return $this->period_start->format('M Y');
    }
}
