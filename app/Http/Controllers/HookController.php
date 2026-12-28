<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Services\Backup;
use App\Services\LeadService;
use App\Support\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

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

    /** Finishes an update sent by deploy/ftp.sh. The key works once: its hash arrives over FTP just before this call. */
    public function deploy(Request $request, Backup $backup)
    {
        $file = storage_path('app/deploy-key');
        $expected = is_file($file) && filemtime($file) > time() - 900 ? trim((string) file_get_contents($file)) : '';
        abort_unless($expected !== '' && is_string($request->input('key')) && hash_equals($expected, hash('sha256', $request->input('key'))), 404);
        unlink($file);

        set_time_limit(280);
        $migrator = app('migrator');
        if ($migrator->repositoryExists()) {
            $ran = $migrator->getRepository()->getRan();
            if (array_diff(array_keys($migrator->getMigrationFiles(database_path('migrations'))), $ran)) {
                $backup->run();
            }
        }
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--force' => true]);
        Artisan::call('view:clear');
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return response()->json(['updated' => true]);
    }
}
