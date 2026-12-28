<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\PropertyMedia;
use App\Services\FileService;
use App\Services\LeadService;
use App\Services\Notifier;
use App\Services\OtpService;
use App\Support\PropertyRules;
use App\Support\SafeInput;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Property submissions from owners, builders and agents. They follow progress through a private link. */
class SubmissionController extends Controller
{
    private function form(Property $property)
    {
        return view('site.submit', ['p' => $property, 'categories' => PropertyCategory::where('is_active', true)->orderBy('sort')->get(), 'localities' => Locality::options(), 'otp' => ! $property->exists && app(OtpService::class)->enabled()]);
    }

    public function create(Request $request)
    {
        return $this->form(new Property(['listing_type' => in_array($request->input('type'), ['sale', 'rent', 'lease'], true) ? $request->input('type') : 'sale', 'city' => setting('default_city'), 'amenities' => []]));
    }

    private function find(string $token): Property
    {
        return Property::where('submission_token', $token)->with('category', 'locality', 'media', 'owner')->firstOrFail();
    }

    public function store(Request $request, LeadService $leads, FileService $files, OtpService $otp)
    {
        $data = $request->validate(PropertyRules::public() + PropertyRules::files() + [
            'owner_name' => ['required', 'string', 'max:80', SafeInput::name()], 'owner_phone' => ['required', SafeInput::mobile()], 'owner_email' => SafeInput::email(), 'submitter_type' => 'required|in:owner,builder,agent', 'consent' => 'accepted', 'otp' => 'nullable|digits:6', 'company_site' => 'prohibited',
        ], PropertyRules::MESSAGES + ['consent.accepted' => 'Please confirm that you may list this property.']);
        if (! $otp->passed($data['owner_phone']) && ! (filled($data['otp'] ?? null) && $otp->verify($data['owner_phone'], $data['otp']))) {
            throw ValidationException::withMessages(['otp' => 'Enter the 6-digit code sent to your mobile number.']);
        }

        $property = DB::transaction(function () use ($data, $leads, $request, $files) {
            $type = $data['submitter_type'] === 'owner' ? ($data['listing_type'] === 'sale' ? 'seller' : 'owner') : $data['submitter_type'];
            $owner = $leads->customer($data['owner_name'], $data['owner_phone'], $data['owner_email'] ?? null, [$type], 'website');
            $property = Property::create(PropertyRules::values($data) + ['owner_id' => $owner->id, 'status' => 'pending', 'review_state' => 'pending', 'submitted_via' => 'website', 'submitter_type' => $data['submitter_type'], 'submission_token' => Str::random(48)]);
            $this->files($request, $property, $files);
            Activity::log('property', "Submitted {$property->title} ({$property->code}) through the website.", customerId: $owner->id, propertyId: $property->id);

            return $property;
        });
        Notifier::toHolders('approvals.manage', 'square-check-big', 'New property submitted', "{$property->title}, by {$property->owner->name}", route('admin.approvals.show', $property));

        return redirect()->route('submission', $property->submission_token)->with('success', 'Your property has been submitted. We will review it and publish it after approval.');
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
            $files->addDocument($property, $file, 'ownership');
        }
    }

    public function show(string $token)
    {
        return view('site.submission', ['p' => $this->find($token)]);
    }

    public function edit(string $token)
    {
        $property = $this->find($token);
        abort_unless($property->review_state === 'changes_requested', 404);

        return $this->form($property);
    }

    public function update(Request $request, string $token, FileService $files)
    {
        $property = $this->find($token);
        abort_unless($property->review_state === 'changes_requested', 404);
        $data = $request->validate(PropertyRules::public() + PropertyRules::files(), PropertyRules::MESSAGES);
        DB::transaction(function () use ($property, $data, $request, $files) {
            $property->update(PropertyRules::values($data) + ['review_state' => 'pending', 'status' => 'pending']);
            $this->files($request, $property, $files);
        });
        Notifier::toHolders('approvals.manage', 'square-check-big', 'Property corrected by owner', $property->title, route('admin.approvals.show', $property));

        return redirect()->route('submission', $token)->with('success', 'Your changes have been sent for review.');
    }

    public function deleteMedia(string $token, PropertyMedia $media, FileService $files)
    {
        $property = $this->find($token);
        abort_unless($property->review_state === 'changes_requested' && $media->property_id === $property->id, 404);
        $files->deleteMedia($media);

        return back()->with('success', 'Removed.');
    }
}
