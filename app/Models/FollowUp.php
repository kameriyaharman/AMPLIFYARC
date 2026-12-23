<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FollowUp extends Model
{
    use Audited;

    protected $casts = ['due_at' => 'datetime', 'completed_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if (! $user->allows('followups.all')) {
            $q->where('assigned_to', $user->id);
        }
    }

    public function scopeView(Builder $q, ?string $view): void
    {
        match ($view) {
            'pending' => $q->where('status', 'pending'),
            'today' => $q->where('status', 'pending')->whereDate('due_at', today()),
            'overdue' => $q->where('status', 'pending')->where('due_at', '<', now()),
            'upcoming' => $q->where('status', 'pending')->where('due_at', '>=', today()->addDay()),
            'completed' => $q->where('status', 'completed'),
            default => null,
        };
    }

    public function isOverdue(): bool
    {
        return $this->status === 'pending' && $this->due_at->isPast();
    }
}
