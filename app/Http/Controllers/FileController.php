<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\Document;
use App\Models\FollowUp;
use App\Models\Property;
use App\Models\SiteVisit;
use App\Models\Tenancy;
use App\Models\User;
use App\Services\FileService;
use App\Support\Options;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class FileController extends Controller
{
    private const TYPES = ['property' => Property::class, 'customer' => Customer::class, 'deal' => Deal::class, 'tenancy' => Tenancy::class];

    /** Website photos and videos. No symlink is needed, which some shared hosts do not allow. */
    public function media(string $path)
    {
        abort_if(str_contains($path, '..'), 404);
        $disk = Storage::disk('public_files');
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function authorizeOwner(Model $owner, bool $write = false): void
    {
        $me = $this->me();
        $ok = match (true) {
            $owner instanceof Property => $me->allows($write ? 'approvals.manage' : 'approvals.view') || ($me->allows('listings.edit') && Property::visibleTo($me)->whereKey($owner->id)->exists()),
            $owner instanceof Customer => $me->allows($write ? 'customers.manage' : 'customers.view') && Customer::visibleTo($me)->whereKey($owner->id)->exists(),
            $owner instanceof Deal => $me->allowsAny(...($write ? ['deals.manage', 'deals.approve'] : ['deals.view'])) && Deal::visibleTo($me)->whereKey($owner->id)->exists(),
            $owner instanceof Tenancy => $me->allows($write ? 'rentals.manage' : 'rentals.view'),
            default => false,
        };
        abort_unless($ok, 403);
    }

    public function upload(Request $request, string $type, int $id, FileService $files)
    {
        abort_unless(isset(self::TYPES[$type]), 404);
        $owner = self::TYPES[$type]::findOrFail($id);
        $this->authorizeOwner($owner, true);
        $request->validate(['documents' => 'required|array|max:10', 'documents.*' => FileService::DOCUMENT_RULES, 'kind' => ['required', self::in(Options::DOCUMENT_KINDS)]]);
        foreach ($request->file('documents') as $file) {
            $files->addDocument($owner, $file, $request->input('kind'));
        }

        return back()->with('success', 'Documents uploaded.');
    }

    public function document(Document $document)
    {
        $this->authorizeOwner($document->documentable);
        abort_unless(Storage::disk('private_files')->exists($document->path), 404);
        $inline = in_array($document->mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true);

        return Storage::disk('private_files')->response($document->path, $document->name, ['Content-Type' => $document->mime, 'Cache-Control' => 'private, no-store'], $inline ? 'inline' : 'attachment');
    }

    public function destroy(Document $document)
    {
        $this->authorizeOwner($document->documentable, true);
        abort_if($document->documentable instanceof Deal && $document->documentable->approval === 'confirmed' && ! $this->me()->isSuperAdmin(), 403, 'Documents of a confirmed deal are kept on record.');
        Storage::disk('private_files')->delete($document->path);
        $document->delete();

        return back()->with('success', 'Document removed.');
    }

    /** A private feed each executive can subscribe to from Google Calendar. */
    public function calendar(string $token)
    {
        $user = User::active()->where('calendar_token', $token)->firstOrFail();
        $escape = fn (?string $s) => str_replace(['\\', ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], (string) $s);
        $stamp = fn ($d) => $d->copy()->utc()->format('Ymd\THis\Z');
        $events = collect();
        foreach (SiteVisit::where('assigned_to', $user->id)->open()->where('visit_at', '>', now()->subMonth())->with('customer', 'property')->get() as $v) {
            $events->push(["visit-{$v->id}", $v->visit_at, 60, "Site visit: {$v->customer->name}", "{$v->property->title} ({$v->property->code}). Phone {$v->customer->phone}", $v->property->fullAddress()]);
        }
        foreach (FollowUp::where('assigned_to', $user->id)->where('status', 'pending')->where('due_at', '>', now()->subMonth())->with('customer')->get() as $f) {
            $events->push(["followup-{$f->id}", $f->due_at, 15, "Follow-up: {$f->customer->name}", trim("Phone {$f->customer->phone}. {$f->notes}"), '']);
        }
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Amplifyarc//CRM//EN', 'X-WR-CALNAME:'.$escape(setting('company_name'))];
        foreach ($events as [$id, $at, $minutes, $title, $body, $place]) {
            array_push($lines, 'BEGIN:VEVENT', "UID:$id@amplifyarc", 'DTSTAMP:'.$stamp(now()), 'DTSTART:'.$stamp($at), 'DTEND:'.$stamp($at->copy()->addMinutes($minutes)), 'SUMMARY:'.$escape($title), 'DESCRIPTION:'.$escape($body), 'LOCATION:'.$escape($place), 'END:VEVENT');
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines)."\r\n", 200, ['Content-Type' => 'text/calendar; charset=utf-8']);
    }
}
