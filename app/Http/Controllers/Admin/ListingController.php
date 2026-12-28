<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\PropertyMedia;
use App\Models\User;
use App\Services\Exporter;
use App\Services\FileService;
use App\Services\LeadService;
use App\Services\Ledger;
use App\Support\Options;
use App\Support\PropertyRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ListingController extends Controller
{
    private function query(Request $r)
    {
        $q = $r->boolean('archived') ? Property::whereNotNull('archived_at') : Property::inventory();
        $q->visibleTo($this->me());

        return $q->with('category', 'locality', 'owner', 'assignee', 'media')->withCount('leads')
            ->when($r->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('title', 'like', "%$t%")->orWhere('code', 'like', "%$t%")->orWhere('address', 'like', "%$t%")
                ->when($this->me()->allows('listings.owner'), fn ($w) => $w->orWhereHas('owner', fn ($o) => $o->search($t)))))
            ->when($r->input('status'), fn ($q, $v) => $q->where('status', $v))
            ->when($r->input('type'), fn ($q, $v) => $q->where('listing_type', $v))
            ->when($r->input('category'), fn ($q, $v) => $q->where('category_id', $v))
            ->when($r->input('locality'), fn ($q, $v) => $q->where('locality_id', $v))
            ->when($r->input('bhk'), fn ($q, $v) => $q->where('bhk', $v))
            ->when($r->boolean('published'), fn ($q) => $q->listed())
            ->when($r->boolean('featured'), fn ($q) => $q->where('is_featured', true));
    }

    public function index(Request $request)
    {
        return view('admin.listings.index', [
            'items' => $this->sorted($this->query($request), $request, ['id', 'title', 'price', 'monthly_rent', 'views', 'leads_count', 'created_at'])->paginate(20)->withQueryString(),
            'categories' => PropertyCategory::options(), 'localities' => Locality::options(),
        ]);
    }

    public function export(Request $request, Exporter $exporter)
    {
        $owner = $this->me()->allows('listings.owner');
        $columns = ['code' => ['Property ID'], 'title' => ['Title'], 'category' => ['Category'], 'type' => ['For'], 'status' => ['Status'], 'locality' => ['Locality'], 'address' => ['Address'], 'bhk' => ['BHK', 'number'], 'area' => ['Area sq ft', 'number'], 'price' => ['Price', 'money'], 'rent' => ['Monthly rent', 'money'], 'deposit' => ['Deposit', 'money'], 'views' => ['Views', 'number'], 'leads' => ['Enquiries', 'number'], 'added' => ['Added', 'date']]
            + ($owner ? ['owner' => ['Owner'], 'phone' => ['Owner mobile'], 'min' => ['Lowest price', 'money']] : []);
        $rows = $this->query($request)->orderBy('id')->get()->map(fn (Property $p) => [
            'code' => $p->code, 'title' => $p->title, 'category' => $p->category->name, 'type' => Options::LISTING_TYPES[$p->listing_type], 'status' => Options::PROPERTY_STATUSES[$p->status], 'locality' => $p->locality?->name, 'address' => $p->address,
            'bhk' => $p->bhk, 'area' => $p->area, 'price' => $p->price, 'rent' => $p->monthly_rent, 'deposit' => $p->deposit, 'views' => $p->views, 'leads' => $p->leads_count, 'added' => $p->created_at,
            'owner' => $p->owner?->name, 'phone' => $p->owner?->phone, 'min' => $p->min_price,
        ]);

        return $exporter->download($request->input('format', 'xlsx'), 'Properties', $columns, $rows);
    }

    private function form(Property $property)
    {
        return view('admin.listings.form', ['p' => $property, 'categories' => PropertyCategory::where('is_active', true)->orderBy('sort')->get(), 'localities' => Locality::options(), 'people' => User::active()->orderBy('name')->pluck('name', 'id')]);
    }

    public function create()
    {
        return $this->form(new Property(['listing_type' => 'sale', 'city' => setting('default_city'), 'amenities' => [], 'parking' => 0]));
    }

    public function edit(Property $property)
    {
        $this->guard($property);

        return $this->form($property->load('media', 'documents', 'owner'));
    }

    private function save(Request $request, Property $property, LeadService $leads, FileService $files): Property
    {
        $data = $request->validate(PropertyRules::property() + PropertyRules::files() + [
            'owner_name' => 'required|string|max:120', 'owner_phone' => ['required', ...self::phoneRule()], 'owner_email' => 'nullable|email|max:190',
            'min_price' => 'nullable|numeric|min:0|max:99999999999', 'internal_notes' => 'nullable|string|max:5000', 'expires_at' => 'nullable|date',
            'assigned_to' => 'nullable|exists:users,id', 'document_kind' => ['nullable', self::in(Options::DOCUMENT_KINDS)],
        ], PropertyRules::MESSAGES);

        return DB::transaction(function () use ($request, $property, $data, $leads, $files) {
            $values = PropertyRules::values($data) + collect($data)->only('min_price', 'internal_notes', 'expires_at', 'assigned_to')->all();
            // Without permission to see the lowest price, the hidden value must survive an edit.
            if (! $this->me()->allows('listings.owner')) {
                unset($values['min_price']);
            }
            if ($this->me()->allows('listings.owner') || ! $property->owner_id) {
                $values['owner_id'] = $leads->customer($data['owner_name'], $data['owner_phone'], $data['owner_email'] ?? null, [$data['listing_type'] === 'sale' ? 'seller' : 'owner'], 'manual')->id;
            }
            $property->fill($values);
            if (! $property->exists) {
                $property->fill(['created_by' => $this->me()->id, 'status' => 'draft']);
                // People who cannot publish send their properties through Listing Approvals.
                if ($request->input('save_as') !== 'draft') {
                    $property->fill($this->me()->allows('listings.publish')
                        ? ['status' => 'available', 'is_published' => true, 'published_at' => now(), 'expires_at' => $property->expires_at ?? today()->addDays((int) setting('listing_expiry_days'))]
                        : ['status' => 'pending', 'review_state' => 'pending', 'submitter_type' => 'employee']);
                }
            }
            $property->save();
            $this->files($request, $property, $files);

            return $property;
        });
    }

    private function files(Request $request, Property $property, FileService $files): void
    {
        foreach ($request->file('photos', []) as $file) {
            $files->addPhoto($property, $file);
        }
        foreach ($request->file('floor_plans', []) as $file) {
            $files->addPhoto($property, $file, 'floor_plan');
        }
        if ($request->hasFile('video')) {
            $files->addVideo($property, $request->file('video'));
        }
        foreach ($request->file('documents', []) as $file) {
            $files->addDocument($property, $file, $request->input('document_kind') ?: 'ownership');
        }
    }

    public function store(Request $request, LeadService $leads, FileService $files)
    {
        $property = $this->save($request, new Property, $leads, $files);
        Activity::log('property', "{$property->title} added ({$property->code}).", customerId: $property->owner_id, propertyId: $property->id);

        return redirect()->route('admin.listings.show', $property)->with('success', ['draft' => 'Saved as a draft.', 'pending' => 'Sent for approval.'][$property->status] ?? 'Property added and published.');
    }

    public function update(Request $request, Property $property, LeadService $leads, FileService $files)
    {
        $this->guard($property);
        $this->save($request, $property, $leads, $files);

        return redirect()->route($property->review_state && $property->review_state !== 'approved' ? 'admin.approvals.show' : 'admin.listings.show', $property)->with('success', 'Property saved.');
    }

    public function show(Property $property)
    {
        $this->guard($property);
        $me = $this->me();

        return view('admin.listings.show', [
            'p' => $property->load('category', 'locality', 'owner', 'media', 'documents', 'assignee'),
            'leads' => $me->allows('leads.view') ? $property->leads()->visibleTo($me)->with('customer', 'assignee', 'statusInfo')->latest()->limit(20)->get() : collect(),
            'leadCount' => $property->leads()->count(),
            'visits' => $me->allows('visits.view') ? $property->visits()->visibleTo($me)->with('customer', 'assignee')->latest('visit_at')->limit(10)->get() : collect(),
            'deals' => $me->allows('deals.view') ? $property->deals()->visibleTo($me)->with('client')->latest()->get() : collect(),
            'tenancies' => $me->allows('rentals.view') ? $property->tenancies()->with('tenant')->latest()->get() : collect(),
        ]);
    }

    public function status(Request $request, Property $property)
    {
        $this->guard($property);
        // Sold and rented are set only by confirming a deal, so the money side is never missed.
        $data = $request->validate(['status' => 'required|in:draft,available,negotiation,booked,expired,inactive']);
        if ($property->review_state && $property->review_state !== 'approved') {
            Ledger::fail('status', 'This property is still waiting for approval.');
        }
        if (in_array($property->status, ['sold', 'rented'], true) && $property->tenancies()->where('status', 'active')->exists()) {
            Ledger::fail('status', 'A tenant is living here. Close the tenancy first.');
        }
        $property->update($data + ($data['status'] === 'available' ? ['expires_at' => $property->expires_at?->isPast() ? today()->addDays((int) setting('listing_expiry_days')) : $property->expires_at] : []));

        return back()->with('success', 'Status changed to '.Options::PROPERTY_STATUSES[$data['status']].'.');
    }

    public function publish(Property $property)
    {
        $this->guard($property);
        if (! $property->is_published && ! in_array($property->status, Options::PUBLIC_STATUSES, true)) {
            Ledger::fail('status', 'Set the status to Available before publishing.');
        }
        if ($property->review_state && $property->review_state !== 'approved') {
            Ledger::fail('status', 'Approve this property from Listing Approvals first.');
        }
        $property->update(['is_published' => ! $property->is_published, 'published_at' => $property->published_at ?? now()]);

        return back()->with('success', $property->is_published ? 'Now live on the website.' : 'Removed from the website.');
    }

    public function feature(Property $property)
    {
        $this->guard($property);
        $property->update(['is_featured' => ! $property->is_featured]);

        return back()->with('success', $property->is_featured ? 'Marked as featured.' : 'No longer featured.');
    }

    public function archive(Property $property)
    {
        $this->guard($property);
        if (! $property->archived_at && ($property->openDeals()->exists() || $property->tenancies()->where('status', 'active')->exists())) {
            Ledger::fail('status', 'This property has an open deal or a current tenant and cannot be archived.');
        }
        $property->update($property->archived_at ? ['archived_at' => null] : ['archived_at' => now(), 'is_published' => false, 'is_featured' => false]);

        return back()->with('success', $property->archived_at ? 'Property archived.' : 'Property restored.');
    }

    public function duplicate(Property $property, FileService $files)
    {
        $this->guard($property);
        $copy = DB::transaction(function () use ($property, $files) {
            $copy = $property->replicate(['code', 'slug', 'submission_token', 'review_state', 'review_note', 'reviewed_by', 'reviewed_at', 'verification', 'views', 'published_at', 'archived_at', 'expires_at', 'leads_count']);
            $copy->fill(['title' => $property->title.' (copy)', 'status' => 'draft', 'is_published' => false, 'is_featured' => false, 'submitted_via' => 'admin', 'created_by' => $this->me()->id])->save();
            $files->copyMedia($property, $copy);

            return $copy;
        });

        return redirect()->route($this->me()->allows('listings.edit') ? 'admin.listings.edit' : 'admin.listings.show', $copy)->with('success', "Copied as {$copy->code}. It is saved as a draft.");
    }

    public function deleteMedia(Property $property, PropertyMedia $media, FileService $files)
    {
        $this->guard($property);
        abort_unless($media->property_id === $property->id, 404);
        $files->deleteMedia($media);

        return back()->with('success', 'Removed.');
    }

    public function cover(Property $property, PropertyMedia $media)
    {
        $this->guard($property);
        abort_unless($media->property_id === $property->id, 404);
        $property->media()->where('id', '!=', $media->id)->increment('sort');
        $media->update(['sort' => 0]);

        return back()->with('success', 'Cover photo changed.');
    }
}
