<?php

namespace App\Http\Controllers;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\PropertyView;
use App\Models\SavedProperty;
use App\Models\SavedSearch;
use App\Services\LeadService;
use App\Services\OtpService;
use App\Support\Options;
use App\Support\SafeInput;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SiteController extends Controller
{
    /** Saved properties and searches belong to the browser, through a long-lived cookie. No login is needed. */
    private function visitor(): string
    {
        $id = request()->cookie('visitor');
        if (! is_string($id) || ! Str::isUuid($id)) {
            $id = (string) Str::uuid();
        }
        Cookie::queue(cookie('visitor', $id, 60 * 24 * 365, httpOnly: true, sameSite: 'lax'));

        return $id;
    }

    public static function savedCodes(): array
    {
        $id = request()->cookie('visitor');

        return is_string($id) ? once(fn () => SavedProperty::where('visitor', $id)->join('properties', 'properties.id', '=', 'saved_properties.property_id')->pluck('properties.code')->all()) : [];
    }

    public function home()
    {
        $listed = fn () => Property::listed()->whereIn('status', ['available', 'negotiation'])->with('category', 'locality', 'media');

        return view('site.home', [
            'featured' => $listed()->where('is_featured', true)->latest('published_at')->limit(6)->get(), 'latest' => $listed()->latest('published_at')->latest('id')->limit(6)->get(),
            'categories' => PropertyCategory::where('is_active', true)->withCount(['properties' => fn ($q) => $q->listed()])->orderBy('sort')->get(),
            'localities' => Locality::where('is_active', true)->withCount(['properties' => fn ($q) => $q->listed()])->orderByDesc('properties_count')->limit(8)->get()->where('properties_count', '>', 0),
            'options' => Locality::options(),
        ]);
    }

    private function filters(Request $r): array
    {
        $r->validate([
            'type' => ['nullable', self::in(Options::LISTING_TYPES)], 'segment' => ['nullable', self::in(Options::SEGMENTS)], 'category' => 'nullable|integer', 'locality' => 'nullable|integer', 'q' => 'nullable|string|max:120',
            'min' => 'nullable|numeric|min:0', 'max' => 'nullable|numeric|min:0', 'bhk' => 'nullable|integer|between:1,20', 'area_min' => 'nullable|numeric|min:0', 'area_max' => 'nullable|numeric|min:0', 'furnishing' => ['nullable', self::in(Options::FURNISHING)],
            'construction' => ['nullable', self::in(Options::CONSTRUCTION)], 'possession' => ['nullable', self::in(Options::POSSESSION)], 'availability' => 'nullable|in:available,negotiation,booked', 'parking' => 'nullable|integer|between:0,20', 'amenities' => 'nullable|array', 'amenities.*' => 'string|max:40', 'sort' => 'nullable|in:new,low,high,area',
        ]);

        return array_filter($r->only('type', 'segment', 'category', 'locality', 'q', 'min', 'max', 'bhk', 'area_min', 'area_max', 'furnishing', 'construction', 'possession', 'availability', 'parking', 'amenities', 'sort'), fn ($v) => filled($v));
    }

    public function listings(Request $request)
    {
        $f = $this->filters($request);
        $amount = 'coalesce(price, monthly_rent)';
        $q = Property::listed()->with('category', 'locality', 'media')
            ->when($f['type'] ?? null, fn ($q, $v) => $q->where('listing_type', $v))->when($f['category'] ?? null, fn ($q, $v) => $q->where('category_id', $v))->when($f['locality'] ?? null, fn ($q, $v) => $q->where('locality_id', $v))
            ->when($f['segment'] ?? null, fn ($q, $v) => $q->whereHas('category', fn ($c) => $c->where('segment', $v)))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('title', 'like', "%$v%")->orWhere('address', 'like', "%$v%")->orWhere('city', 'like', "%$v%")->orWhere('code', $v)->orWhereHas('locality', fn ($l) => $l->where('name', 'like', "%$v%"))))
            ->when($f['min'] ?? null, fn ($q, $v) => $q->whereRaw("$amount >= ?", [$v]))->when($f['max'] ?? null, fn ($q, $v) => $q->whereRaw("$amount <= ?", [$v]))
            ->when($f['bhk'] ?? null, fn ($q, $v) => $v >= 5 ? $q->where('bhk', '>=', 5) : $q->where('bhk', $v))->when($f['area_min'] ?? null, fn ($q, $v) => $q->where('area', '>=', $v))->when($f['area_max'] ?? null, fn ($q, $v) => $q->where('area', '<=', $v))
            ->when($f['furnishing'] ?? null, fn ($q, $v) => $q->where('furnishing', $v))->when($f['construction'] ?? null, fn ($q, $v) => $q->where('construction_status', $v))->when($f['possession'] ?? null, fn ($q, $v) => $q->where('possession', $v))
            ->when($f['availability'] ?? null, fn ($q, $v) => $q->where('status', $v), fn ($q) => $q->whereIn('status', ['available', 'negotiation']))
            ->when($f['parking'] ?? null, fn ($q, $v) => $q->where('parking', '>=', $v));
        foreach ($f['amenities'] ?? [] as $amenity) {
            $q->whereJsonContains('amenities', $amenity);
        }

        $pins = $request->input('view') === 'map' ? (clone $q)->whereNotNull('lat')->whereNotNull('lng')->limit(500)->get()->map(fn (Property $p) => ['lat' => $p->lat, 'lng' => $p->lng, 'title' => $p->title, 'price' => $p->priceLabel(), 'place' => $p->placeLabel(), 'url' => $p->publicUrl(), 'image' => $p->coverUrl()]) : null;
        match ($f['sort'] ?? 'new') {
            'low' => $q->orderByRaw("$amount is null, $amount asc"), 'high' => $q->orderByRaw("$amount desc"), 'area' => $q->orderByDesc('area'), default => $q->orderByDesc('is_featured')->latest('published_at')
        };

        return view('site.listings', ['items' => $q->orderByDesc('id')->paginate(12)->withQueryString(), 'pins' => $pins, 'f' => $f, 'categories' => PropertyCategory::where('is_active', true)->orderBy('sort')->get(), 'localities' => Locality::options(), 'heading' => $this->heading($f)]);
    }

    private function heading(array $f): string
    {
        $what = isset($f['category']) ? Str::plural(PropertyCategory::find($f['category'])?->name ?? 'Property') : (isset($f['segment']) ? Options::SEGMENTS[$f['segment']].($f['segment'] === 'land' ? '' : ' properties') : 'Properties');

        return trim((isset($f['bhk']) ? $f['bhk'].' BHK ' : '').$what.(isset($f['type']) ? ' for '.strtolower(Options::LISTING_TYPES[$f['type']]) : '').' in '.(isset($f['locality']) ? Locality::find($f['locality'])?->name : setting('default_city')));
    }

    public function property(Request $request, string $slug, string $code)
    {
        $p = Property::where('code', $code)->whereNull('archived_at')->with('category', 'locality', 'media')->firstOrFail();
        // Sold and rented pages stay up with a notice, so shared links and search results do not break.
        abort_unless(($p->is_published && in_array($p->status, [...Options::PUBLIC_STATUSES, 'sold', 'rented'], true)) || auth()->user()?->allows('listings.view'), 404);
        if ($slug !== $p->slug) {
            return redirect($p->publicUrl(), 301);
        }
        $seen = $request->session()->get('seen', []);
        if (! in_array($p->id, $seen, true) && ! auth()->check() && ! preg_match('/bot|crawl|spider|slurp|preview/i', (string) $request->userAgent())) {
            Property::whereKey($p->id)->toBase()->increment('views');
            PropertyView::upsert([['property_id' => $p->id, 'viewed_on' => today()->toDateString(), 'count' => 1]], ['property_id', 'viewed_on'], ['count' => DB::raw('`count` + 1')]);
            $request->session()->put('seen', array_slice([...$seen, $p->id], -200));
        }

        return view('site.property', [
            'p' => $p, 'open' => in_array($p->status, Options::PUBLIC_STATUSES, true), 'otp' => app(OtpService::class)->enabled(),
            'similar' => Property::listed()->whereIn('status', ['available', 'negotiation'])->whereKeyNot($p->id)->where('listing_type', $p->listing_type)->with('category', 'locality', 'media')
                ->orderByRaw('(category_id = ?) + (locality_id <=> ?) desc', [$p->category_id, $p->locality_id])->limit(3)->get(),
        ]);
    }

    public function saved()
    {
        $id = $this->visitor();

        return view('site.saved', [
            'items' => Property::whereIn('id', SavedProperty::where('visitor', $id)->select('property_id'))->where('is_published', true)->whereNull('archived_at')->with('category', 'locality', 'media')->get(),
            'searches' => SavedSearch::where('visitor', $id)->latest()->get(),
        ]);
    }

    public function toggleSaved(Property $property)
    {
        $id = $this->visitor();
        $gone = SavedProperty::where('visitor', $id)->where('property_id', $property->id)->delete();
        if (! $gone) {
            SavedProperty::firstOrCreate(['visitor' => $id, 'property_id' => $property->id]);
        }

        return response()->json(['saved' => ! $gone, 'count' => SavedProperty::where('visitor', $id)->count()]);
    }

    public function saveSearch(Request $request)
    {
        $filters = $this->filters($request);
        $id = $this->visitor();
        abort_if(SavedSearch::where('visitor', $id)->count() >= 30, 422);
        SavedSearch::create(['visitor' => $id, 'name' => Str::limit($this->heading($filters), 115), 'filters' => $filters]);

        return back()->with('success', 'Search saved. You can find it under Saved.');
    }

    public function deleteSearch(int $id)
    {
        SavedSearch::where('visitor', $this->visitor())->whereKey($id)->delete();

        return back();
    }

    private function contactRules(): array
    {
        return ['name' => ['required', 'string', 'max:80', SafeInput::name()], 'phone' => ['required', SafeInput::mobile()], 'email' => SafeInput::email(), 'property_id' => 'nullable|integer|exists:properties,id', 'otp' => 'nullable|digits:6', 'company_site' => 'prohibited'];
    }

    /** Checks the one-time code when verification is switched on. */
    private function verifyPhone(Request $request): void
    {
        $otp = app(OtpService::class);
        if (! $otp->passed($request->input('phone')) && ! ($request->filled('otp') && $otp->verify($request->input('phone'), $request->input('otp')))) {
            throw ValidationException::withMessages(['otp' => 'Enter the 6-digit code sent to your mobile number.']);
        }
    }

    private function listedProperty(?int $id): ?Property
    {
        return $id ? Property::listed()->findOrFail($id) : null;
    }

    private function linkSaved(int $customerId): void
    {
        SavedProperty::where('visitor', $this->visitor())->whereNull('customer_id')->update(['customer_id' => $customerId]);
    }

    public function enquire(Request $request, LeadService $leads)
    {
        $data = $request->validate($this->contactRules() + ['requirement' => ['nullable', self::in(Options::REQUIREMENTS)], 'budget_max' => 'nullable|numeric|min:0|max:99999999999', 'message' => ['nullable', 'string', 'max:2000', SafeInput::text()], 'category_id' => 'nullable|integer|exists:property_categories,id']);
        $this->listedProperty($data['property_id'] ?? null);
        $this->verifyPhone($request);
        $lead = $leads->capture(collect($data)->except('otp', 'company_site')->filter(fn ($v) => $v !== null)->all() + ['source' => 'website']);
        $this->linkSaved($lead->customer_id);

        return back()->with('success', "Thank you, {$data['name']}. Your enquiry has reached us (reference {$lead->code}). Our team will call you shortly.")->with('done', 'enquiry');
    }

    public function visit(Request $request, LeadService $leads)
    {
        $data = $request->validate($this->contactRules() + [
            'date' => 'required|date|after_or_equal:today|before:+61 days', 'time' => ['required', self::in(Options::VISIT_SLOTS)], 'visit_type' => ['required', self::in(Options::VISIT_TYPES)],
            'needs_pickup' => 'nullable|boolean', 'pickup_address' => ['required_if:needs_pickup,1', 'nullable', 'string', 'max:400', SafeInput::text()], 'needs_home_loan' => 'nullable|boolean',
        ], ['pickup_address.required_if' => 'Tell us where to pick you up from.']);
        $property = $this->listedProperty($data['property_id'] ?? null) ?? abort(422);
        $at = Carbon::parse("{$data['date']} {$data['time']}");
        if ($at->isPast()) {
            throw ValidationException::withMessages(['time' => 'That time has already passed. Please choose a later slot.']);
        }
        $this->verifyPhone($request);
        $visit = DB::transaction(function () use ($data, $property, $at, $leads) {
            $lead = $leads->capture(['name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'] ?? null, 'property_id' => $property->id, 'source' => 'website', 'needs_home_loan' => (bool) ($data['needs_home_loan'] ?? false)]);
            $same = $lead->visits()->open()->where('property_id', $property->id)->where('visit_at', $at)->first();

            return $same ?? $leads->scheduleVisit($lead, $property, $at, [
                'visit_type' => $data['visit_type'], 'needs_pickup' => (bool) ($data['needs_pickup'] ?? false), 'pickup_address' => $data['pickup_address'] ?? null, 'needs_home_loan' => (bool) ($data['needs_home_loan'] ?? false), 'source' => 'website',
            ]);
        });
        $this->linkSaved($visit->customer_id);

        return back()->with('success', "Your visit is booked for {$at->format('D, d M')} at {$at->format('g:i A')} (reference {$visit->code}). We will call you to confirm.")->with('done', 'visit');
    }

    public function otp(Request $request, OtpService $otp)
    {
        $data = $request->validate(['phone' => ['required', SafeInput::mobile()]]);
        abort_unless($otp->enabled(), 404);

        return response()->json(['sent' => $otp->send($data['phone'])]);
    }

    public function about()
    {
        return view('site.about', ['counts' => ['listed' => Property::listed()->count(), 'localities' => Property::listed()->distinct()->count('locality_id'), 'closed' => Property::whereIn('status', ['sold', 'rented'])->count()]]);
    }

    public function services()
    {
        return view('site.services');
    }

    public function contact()
    {
        return view('site.contact', ['otp' => app(OtpService::class)->enabled()]);
    }

    public function privacy()
    {
        return view('site.policy', ['page' => 'privacy']);
    }

    public function terms()
    {
        return view('site.policy', ['page' => 'terms']);
    }

    public function sitemap()
    {
        $items = Property::listed()->latest('updated_at')->limit(20000)->get(['id', 'slug', 'code', 'updated_at']);
        // The XML line stays out of the template: servers with short_open_tag on read it as PHP.
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".view('site.sitemap', compact('items'))->render();

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }

    public function robots()
    {
        return response("User-agent: *\nDisallow: /admin\nDisallow: /login\nDisallow: /my-property\nDisallow: /saved\n\nSitemap: ".route('sitemap')."\n", 200, ['Content-Type' => 'text/plain']);
    }
}
