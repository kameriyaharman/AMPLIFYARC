<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Tenancy extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-A';

    protected $casts = [
        'start_date' => 'date', 'end_date' => 'date', 'first_due_date' => 'date', 'vacated_on' => 'date', 'manage_rent' => 'boolean', 'reminders_enabled' => 'boolean',
        'reminder_days' => 'array', 'settlement' => 'array', 'expiry_alerted_at' => 'datetime',
        'monthly_rent' => 'float', 'maintenance' => 'float', 'deposit' => 'float', 'fee_value' => 'float',
    ];

    public function deal(): BelongsTo
    {
        return $this->belongsTo(Deal::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id');
    }

    public function next(): HasOne
    {
        return $this->hasOne(self::class, 'previous_id');
    }

    public function dues(): HasMany
    {
        return $this->hasMany(RentDue::class)->orderBy('period_start');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(RentPayment::class);
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(DepositTransaction::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** "Expiring soon" and "expired" follow from the end date, so they are worked out here and never stored. */
    public function scopeState(Builder $q, ?string $state): void
    {
        $soon = today()->addDays((int) setting('expiry_alert_days'));
        match ($state) {
            'active' => $q->where('status', 'active')->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>', $soon)),
            'expiring' => $q->where('status', 'active')->whereDate('end_date', '>=', today())->whereDate('end_date', '<=', $soon),
            'expired' => $q->where('status', 'active')->whereDate('end_date', '<', today()),
            'current' => $q->where('status', 'active'),
            'renewed', 'vacated', 'cancelled' => $q->where('status', $state),
            default => null,
        };
    }

    public function state(): string
    {
        if ($this->status !== 'active' || ! $this->end_date) {
            return $this->status;
        }

        return match (true) {
            $this->end_date->lt(today()) => 'expired',
            $this->end_date->lte(today()->addDays((int) setting('expiry_alert_days'))) => 'expiring',
            default => 'active',
        };
    }

    public function depositHeld(): float
    {
        $sum = fn (array $types) => (float) $this->deposits()->valid()->whereIn('type', $types)->sum('amount');

        return round($sum(['received', 'transferred_in']) - $sum(['refund', 'damage', 'rent_adjusted', 'transferred_out']), 2);
    }

    public function depositReceived(): float
    {
        return (float) $this->deposits()->valid()->whereIn('type', ['received', 'transferred_in'])->sum('amount');
    }

    public function agreementValue(): ?float
    {
        return $this->duration_months ? round($this->monthly_rent * $this->duration_months, 2) : null;
    }

    public function reminderDays(): array
    {
        return array_map('intval', $this->reminder_days ?? setting('reminder_days', []));
    }
}
