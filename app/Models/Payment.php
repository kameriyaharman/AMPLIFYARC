<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Base of every payment record. Payments are never deleted: a mistake is reversed with a reason and stays on file. */
abstract class Payment extends Model
{
    use Audited;

    protected $casts = ['amount' => 'float', 'paid_on' => 'date', 'voided_at' => 'datetime'];

    public function scopeValid(Builder $q): void
    {
        $q->whereNull($this->getTable().'.voided_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function methodLabel(): string
    {
        return Options::PAYMENT_METHODS[$this->method] ?? $this->method;
    }

    public function auditLabel(): string
    {
        return ($this->receipt_no ?? '#'.$this->id).' of '.inr($this->amount);
    }
}
