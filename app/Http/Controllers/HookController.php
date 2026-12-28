<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Services\LeadService;
use App\Services\SiteCopy;
use App\Support\Options;
use Illuminate\Http\Request;

class HookController extends Controller
{
    /** Receives leads from outside tools (portals, ad platforms, automation services) as simple JSON. */
    public function lead(Request $request, string $token, LeadService $leads)
    {
        $expected = (string) setting('webhook_token');
        abort_unless($expected !== '' && hash_equals($expected, $token), 404);

        $data = $request->validate([
            'name' => 'required|string|max:120', 'phone' => ['required', ...self::phoneRule()], 'email' => 'nullable|email|max:190',
            'source' => ['required', self::in(Options::LEAD_SOURCES)], 'requirement' => ['nullable', self::in(Options::REQUIREMENTS)],
            'property_code' => 'nullable|string|exists:properties,code', 'budget' => 'nullable|numeric|min:0|max:99999999999', 'message' => 'nullable|string|max:2000',
        ]);
        $data['property_id'] = isset($data['property_code']) ? Property::where('code', $data['property_code'])->value('id') : null;
        $data['budget_max'] = $data['budget'] ?? null;
        $lead = $leads->capture(array_filter($data, fn ($v) => $v !== null));

        return response()->json(['lead_id' => $lead->code], 201);
    }

    /** Hands the data to the server this site is moving to. Closed unless COPY_KEY_HASH is set. */
    public function copy(Request $request, SiteCopy $copy)
    {
        $expected = (string) config('app.copy_key_hash');
        abort_unless($expected !== '' && hash_equals($expected, hash('sha256', (string) $request->bearerToken())), 404);
        set_time_limit(280);

        return response()->download($copy->pack(), 'copy.zip')->deleteFileAfterSend();
    }
}
