<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Deal extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-D';

    protected $casts = [
        'sale_date' => 'date', 'registration_date' => 'date', 'start_date' => 'date', 'end_date' => 'date', 'first_due_date' => 'date',
        'submitted_at' => 'datetime', 'confirmed_at' => 'datetime', 'manage_rent' => 'boolean',
        'asking_price' => 'float', 'negotiated_price' => 'float', 'final_price' => 'float', 'token_amount' => 'float', 'monthly_rent' => 'float',
        'deposit' => 'float', 'maintenance' => 'float', 'fee_value' => 'float', 'deal_value' => 'float', 'client_brokerage' => 'float', 'owner_brokerage' => 'float',
        'client_brokerage_value' => 'float', 'owner_brokerage_value' => 'float', 'commission_percent' => 'float', 'commission_fixed' => 'float',
    ];

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function brokerages(): HasMany
    {
        return $this->hasMany(Brokerage::class);
    }

    public function commission(): HasOne
    {
        return $this->hasOne(Commission::class);
    }

    public function tenancy(): HasOne
    {
        return $this->hasOne(Tenancy::class)->whereNull('previous_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->allows('deals.all')) {
            $q->where(fn ($q) => $q->where('assigned_to', $user->id)->orWhere('created_by', $user->id));
        } elseif (! $user->allowsAny('deals.manage', 'deals.approve')) {
            $q->where('approval', 'confirmed'); // accounts staff work from confirmed deals only
        }
    }

    public function scopeConfirmed(Builder $q): void
    {
        $q->where('approval', 'confirmed');
    }

    public function isSale(): bool
    {
        return $this->type === 'sale';
    }

    public function isEditable(): bool
    {
        return in_array($this->approval, ['draft', 'pending', 'rejected'], true) && $this->stage !== 'lost';
    }

    public function totalBrokerage(): float
    {
        return round($this->client_brokerage + $this->owner_brokerage, 2);
    }

    public function clientLabel(): string
    {
        return $this->isSale() ? 'Buyer' : 'Tenant';
    }

    public function ownerLabel(): string
    {
        return $this->isSale() ? 'Seller' : 'Owner';
    }
}
