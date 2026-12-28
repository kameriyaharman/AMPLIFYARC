<?php

namespace App\Models\Concerns;

use App\Models\AuditLog;

trait Audited
{
    protected static array $auditIgnore = ['updated_at', 'created_at', 'views', 'password', 'remember_token', 'last_login_at', 'last_lead_at', 'calendar_token', 'submission_token', 'reminded_at', 'idem_key'];

    protected static function bootAudited(): void
    {
        static::created(fn ($m) => AuditLog::record('created', $m));
        static::updated(function ($m) {
            $changes = [];
            foreach (array_diff_key($m->getChanges(), array_flip(self::$auditIgnore)) as $key => $new) {
                $changes[$key] = [$m->getRawOriginal($key), $new];
            }
            if ($changes) {
                AuditLog::record('updated', $m, $changes);
            }
        });
        static::deleted(fn ($m) => AuditLog::record('deleted', $m));
    }

    public function auditLabel(): string
    {
        return (string) ($this->code ?? $this->name ?? $this->title ?? $this->receipt_no ?? '#'.$this->id);
    }
}
