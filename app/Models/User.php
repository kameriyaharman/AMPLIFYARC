<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    use Audited, Notifiable;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'calendar_token'];

    protected $casts = [
        'password' => 'hashed',
        'must_change_password' => 'boolean',
        'is_active' => 'boolean',
        'is_available' => 'boolean',
        'permission_overrides' => 'array',
        'locality_ids' => 'array',
        'category_ids' => 'array',
        'last_lead_at' => 'datetime',
        'last_login_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(fn (User $u) => $u->calendar_token ??= Str::random(48));
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'assigned_to');
    }

    public function isSuperAdmin(): bool
    {
        return $this->role->slug === 'super_admin';
    }

    public function allows(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->permission_overrides[$permission] ?? in_array($permission, $this->role->permissions, true);
    }

    public function allowsAny(string ...$permissions): bool
    {
        return collect($permissions)->contains(fn ($p) => $this->allows($p));
    }

    public function scopeActive(Builder $q): void
    {
        $q->where('is_active', true);
    }

    /** Active employees holding a permission, including through personal overrides. */
    public static function withPermission(string $permission)
    {
        return self::active()->with('role')->orderBy('name')->get()->filter(fn (User $u) => $u->allows($permission))->values();
    }

    /** People who can be put in charge of leads, visits and deals. */
    public static function executives()
    {
        return self::withPermission('leads.view');
    }

    public function effectivePermissions(): array
    {
        return array_values(array_filter(Permissions::keys(), fn ($p) => $this->allows($p)));
    }

    public function initials(): string
    {
        return Str::upper(collect(explode(' ', $this->name))->filter()->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode(''));
    }
}
