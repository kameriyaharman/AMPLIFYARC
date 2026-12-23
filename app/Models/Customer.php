<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Customer extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-C';

    protected $casts = ['types' => 'array', 'date_of_birth' => 'date'];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class, 'owner_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    public function brokerages(): HasMany
    {
        return $this->hasMany(Brokerage::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    public function savedProperties(): HasMany
    {
        return $this->hasMany(SavedProperty::class);
    }

    public function deals(): Builder
    {
        return Deal::where(fn ($q) => $q->where('owner_id', $this->id)->orWhere('client_id', $this->id));
    }

    public function tenancies(): Builder
    {
        return Tenancy::where(fn ($q) => $q->where('owner_id', $this->id)->orWhere('tenant_id', $this->id));
    }

    public function addTypes(string ...$types): void
    {
        $merged = array_values(array_unique([...($this->types ?? []), ...$types]));
        if ($merged !== $this->types) {
            $this->update(['types' => $merged]);
        }
    }

    /** Without "see every customer", an employee sees the people tied to their own leads, visits, deals and follow-ups. */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->allows('customers.all')) {
            return;
        }
        $q->where(fn ($q) => $q
            ->where('created_by', $user->id)
            ->orWhereHas('leads', fn ($l) => $l->where('assigned_to', $user->id))
            ->orWhereHas('followUps', fn ($f) => $f->where('assigned_to', $user->id))
            ->orWhereHas('visits', fn ($v) => $v->where('assigned_to', $user->id))
            ->orWhereIn('id', Deal::where('assigned_to', $user->id)->select('client_id'))
            ->orWhereIn('id', Deal::where('assigned_to', $user->id)->select('owner_id')));
    }

    public function scopeSearch(Builder $q, ?string $term): void
    {
        if (! filled($term)) {
            return;
        }
        $digits = normalise_phone($term);
        $q->where(fn ($q) => $q->where('name', 'like', "%$term%")->orWhere('code', 'like', "%$term%")->orWhere('email', 'like', "%$term%")
            ->when(strlen($digits) >= 3, fn ($q) => $q->orWhere('phone', 'like', "%$digits%")->orWhere('alt_phone', 'like', "%$digits%")));
    }
}
