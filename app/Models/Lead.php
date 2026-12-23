<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Lead extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-L';

    protected $casts = ['locality_ids' => 'array', 'needs_home_loan' => 'boolean', 'converted_at' => 'datetime', 'budget_min' => 'float', 'budget_max' => 'float'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function statusInfo(): BelongsTo
    {
        return $this->belongsTo(LeadStatus::class, 'status', 'key');
    }

    public function shortlist(): BelongsToMany
    {
        return $this->belongsToMany(Property::class)->withPivot('id', 'state', 'feedback', 'shared_at')->withTimestamps();
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest()->latest('id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function nextFollowUp(): HasOne
    {
        return $this->hasOne(FollowUp::class)->ofMany(['due_at' => 'min'], fn ($q) => $q->where('status', 'pending'));
    }

    public function visits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->allows('leads.all')) {
            $q->where('assigned_to', $user->id);
        }
    }

    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('status', LeadStatus::openKeys());
    }

    public function budgetLabel(): string
    {
        return match (true) {
            $this->budget_min && $this->budget_max => inr_short($this->budget_min).' to '.inr_short($this->budget_max),
            (bool) $this->budget_max => 'Up to '.inr_short($this->budget_max),
            (bool) $this->budget_min => 'From '.inr_short($this->budget_min),
            default => 'Not given',
        };
    }

    public function summary(): string
    {
        return collect([Options::REQUIREMENTS[$this->requirement] ?? null, $this->bhk ? $this->bhk.' BHK' : null, $this->category?->name])->filter()->implode(' · ');
    }
}
