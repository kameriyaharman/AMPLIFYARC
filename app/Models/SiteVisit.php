<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteVisit extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-V';

    protected $casts = ['visit_at' => 'datetime', 'next_follow_up_at' => 'datetime', 'completed_at' => 'datetime', 'needs_pickup' => 'boolean', 'needs_home_loan' => 'boolean'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->allows('visits.all')) {
            $q->where('assigned_to', $user->id);
        }
    }

    public function scopeOpen(Builder $q): void
    {
        $q->whereIn('status', Options::VISIT_OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, Options::VISIT_OPEN, true);
    }
}
