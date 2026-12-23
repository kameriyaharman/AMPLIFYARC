<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $casts = ['changes' => 'array'];

    public static function record(string $action, ?Eloquent $subject = null, ?array $changes = null, ?string $label = null): void
    {
        self::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'label' => Str::limit($label ?? ($subject && method_exists($subject, 'auditLabel') ? $subject->auditLabel() : ''), 250, ''),
            'changes' => $changes,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function sentence(): string
    {
        $what = trim(Str::headline((string) $this->subject_type).' '.$this->label);

        return ucfirst(str_replace('_', ' ', $this->action)).($what ? ' '.$what : '');
    }
}
