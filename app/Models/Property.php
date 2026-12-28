<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCode;
use App\Support\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Property extends Model
{
    use Audited, HasCode;

    public const CODE_PREFIX = 'AAT-P';

    protected $casts = [
        'amenities' => 'array', 'verification' => 'array', 'is_published' => 'boolean', 'is_featured' => 'boolean',
        'available_from' => 'date', 'expires_at' => 'date', 'published_at' => 'datetime', 'archived_at' => 'datetime', 'reviewed_at' => 'datetime',
        'price' => 'float', 'min_price' => 'float', 'monthly_rent' => 'float', 'deposit' => 'float', 'maintenance' => 'float',
        'area' => 'float', 'carpet_area' => 'float', 'lat' => 'float', 'lng' => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (Property $p) {
            if ($p->isDirty('title') || ! $p->slug) {
                $p->slug = Str::slug(Str::limit($p->title, 80, '')) ?: 'property';
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PropertyCategory::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PropertyMedia::class)->orderBy('sort')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->media()->where('type', 'photo');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function visits(): HasMany
    {
        return $this->hasMany(SiteVisit::class);
    }

    public function deals(): HasMany
    {
        return $this->hasMany(Deal::class);
    }

    public function tenancies(): HasMany
    {
        return $this->hasMany(Tenancy::class);
    }

    public function viewCounts(): HasMany
    {
        return $this->hasMany(PropertyView::class);
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** Listings a website visitor can find. */
    public function scopeListed(Builder $q): void
    {
        $q->where('is_published', true)->whereNull('archived_at')->whereIn('status', Options::PUBLIC_STATUSES);
    }

    /** The working inventory: everything except archived records and submissions still under review. */
    public function scopeInventory(Builder $q): void
    {
        $q->whereNull('archived_at')->where(fn ($q) => $q->whereNull('review_state')->orWhere('review_state', 'approved'));
    }

    public function scopeAwaitingReview(Builder $q): void
    {
        $q->whereNull('archived_at')->where('review_state', 'pending');
    }

    /**
     * Without "see every property", an employee sees what they added or were given, what their leads, visits and
     * deals are about, and what is available in the localities they cover. In the localities their open leads ask
     * for they see published listings only, so writing a locality on a lead never opens anything private.
     */
    public function scopeVisibleTo(Builder $q, User $user): void
    {
        if ($user->allows('listings.all')) {
            return;
        }
        $wanted = Lead::open()->where('assigned_to', $user->id)->whereNotNull('locality_ids')->pluck('locality_ids')->flatten()->unique()->values()->all();
        $q->where(fn ($q) => $q
            ->where('assigned_to', $user->id)->orWhere('created_by', $user->id)
            ->orWhereIn('id', Lead::where('assigned_to', $user->id)->whereNotNull('property_id')->select('property_id'))
            ->orWhereIn('id', DB::table('lead_property')->join('leads', 'leads.id', '=', 'lead_property.lead_id')->where('leads.assigned_to', $user->id)->select('lead_property.property_id'))
            ->orWhereIn('id', SiteVisit::where('assigned_to', $user->id)->select('property_id'))
            ->orWhereIn('id', Deal::where(fn ($d) => $d->where('assigned_to', $user->id)->orWhere('created_by', $user->id))->whereNotNull('property_id')->select('property_id'))
            ->orWhere(fn ($q) => $q->whereIn('locality_id', $wanted)->listed())
            ->orWhere(fn ($q) => $q->whereIn('locality_id', $user->locality_ids ?? [])->whereIn('status', Options::PUBLIC_STATUSES)->inventory()));
    }

    public function isRental(): bool
    {
        return $this->listing_type !== 'sale';
    }

    public function amount(): ?float
    {
        return $this->isRental() ? $this->monthly_rent : $this->price;
    }

    public function priceLabel(): string
    {
        if (! $this->amount()) {
            return 'Price on request';
        }

        return $this->isRental() ? inr($this->monthly_rent).' / month' : inr_short($this->price);
    }

    public function placeLabel(): string
    {
        return collect([$this->locality?->name, $this->city])->filter()->implode(', ');
    }

    public function fullAddress(): string
    {
        return collect([$this->address, $this->placeLabel(), $this->pincode])->filter()->implode(', ');
    }

    public function publicUrl(): string
    {
        return route('property', [$this->slug, $this->code]);
    }

    public function coverUrl(bool $large = false): string
    {
        $photo = $this->media->firstWhere('type', 'photo');

        return $photo ? ($large ? $photo->url() : $photo->thumbUrl()) : asset('demo/placeholder.svg');
    }

    public function mapsLink(): string
    {
        return $this->maps_url ?: 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($this->lat && $this->lng ? "$this->lat,$this->lng" : $this->fullAddress());
    }

    public function openDeals(): HasMany
    {
        return $this->deals()->whereIn('approval', ['draft', 'pending', 'rejected'])->where('stage', '!=', 'lost');
    }
}
