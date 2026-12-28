<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\Property;
use App\Support\Options;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    public function index(Request $request)
    {
        $state = $request->input('state', 'pending');
        $q = Property::whereNull('archived_at')->whereNotNull('review_state')->with('category', 'locality', 'owner', 'media')
            ->when($state !== 'all', fn ($q) => $q->where('review_state', $state))
            ->when($request->input('q'), fn ($q, $term) => $q->where(fn ($w) => $w->where('title', 'like', "%$term%")->orWhere('code', 'like', "%$term%")->orWhereHas('owner', fn ($o) => $o->search($term))));

        return view('admin.approvals.index', [
            'items' => $q->latest()->paginate(15)->withQueryString(), 'state' => $state,
            'counts' => Property::whereNull('archived_at')->whereNotNull('review_state')->selectRaw('review_state, count(*) c')->groupBy('review_state')->pluck('c', 'review_state'),
        ]);
    }

    public function show(Property $property)
    {
        abort_unless($property->review_state, 404);

        return view('admin.approvals.show', ['p' => $property->load('category', 'locality', 'owner', 'media', 'documents', 'reviewer')]);
    }

    public function decide(Request $request, Property $property)
    {
        abort_unless($property->review_state, 404);
        $data = $request->validate([
            'action' => 'required|in:save,approve,reject,changes', 'note' => 'required_if:action,reject,changes|nullable|string|max:1000',
            'verification' => 'nullable|array', 'verification.*' => [self::in(Options::VERIFICATION)],
        ], ['note.required_if' => 'Please write what the owner should know.']);
        abort_if($property->review_state === 'approved' && $data['action'] !== 'save', 422, 'This property is already approved.');

        $values = ['verification' => $data['verification'] ?? []];
        if ($data['action'] !== 'save') {
            $values += ['reviewed_by' => $this->me()->id, 'reviewed_at' => now(), 'review_note' => $data['note'] ?? null];
        }
        $values += match ($data['action']) {
            'approve' => ['review_state' => 'approved', 'status' => 'available', 'is_published' => true, 'published_at' => now(), 'expires_at' => today()->addDays((int) setting('listing_expiry_days'))],
            'reject' => ['review_state' => 'rejected', 'status' => 'inactive', 'is_published' => false],
            'changes' => ['review_state' => 'changes_requested'],
            default => [],
        };
        $property->update($values);
        $message = ['save' => 'Verification checklist saved.', 'approve' => 'Approved. The property is now live on the website.', 'reject' => 'Property rejected.', 'changes' => 'Changes requested.'][$data['action']];
        if ($data['action'] !== 'save') {
            Activity::log('property', "{$property->title}: ".['approve' => 'approved and published.', 'reject' => "rejected. {$data['note']}", 'changes' => "changes requested. {$data['note']}"][$data['action']], customerId: $property->owner_id, propertyId: $property->id);
        }

        return $data['action'] === 'approve' && $this->me()->allows('listings.view')
            ? redirect()->route('admin.listings.show', $property)->with('success', $message)
            : redirect()->route('admin.approvals.show', $property)->with('success', $message);
    }
}
