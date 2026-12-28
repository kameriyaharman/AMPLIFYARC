<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendMail;
use App\Models\AuditLog;
use App\Models\LeadStatus;
use App\Models\Locality;
use App\Models\PropertyCategory;
use App\Services\Backup;
use App\Services\FileService;
use App\Services\SampleCleanup;
use App\Support\Options;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SettingController extends Controller
{
    public const TABS = ['company' => 'Company', 'business' => 'Business rules', 'categories' => 'Categories', 'statuses' => 'Lead statuses', 'localities' => 'Localities', 'integrations' => 'Integrations', 'backups' => 'Backups', 'audit' => 'Audit log'];

    public const COLORS = ['emerald', 'teal', 'sky', 'violet', 'amber', 'red', 'slate'];

    public function index(Request $request, Backup $backup)
    {
        $tab = isset(self::TABS[$request->input('tab')]) ? $request->input('tab') : 'company';

        return view('admin.settings', ['tab' => $tab, 's' => app(Settings::class)->all()] + match ($tab) {
            'categories' => ['items' => PropertyCategory::withCount('properties')->orderBy('sort')->get()],
            'statuses' => ['items' => LeadStatus::orderBy('sort')->get()],
            'localities' => ['items' => Locality::withCount('properties')->when($request->input('q'), fn ($q, $t) => $q->where('name', 'like', "%$t%"))->orderBy('name')->paginate(30)->withQueryString()],
            'backups' => ['items' => $backup->list()],
            'audit' => ['items' => AuditLog::with('user')->when($request->input('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('label', 'like', "%$t%")->orWhere('subject_type', 'like', "%$t%")->orWhere('action', 'like', "%$t%")->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%$t%"))))->latest('created_at')->latest('id')->paginate(30)->withQueryString()],
            default => [],
        });
    }

    public function update(Request $request, string $section, Settings $settings)
    {
        $percent = 'required|numeric|between:0,100';
        $rules = match ($section) {
            'company' => [
                'company_name' => 'required|string|max:120', 'company_tagline' => 'nullable|string|max:160', 'company_about' => 'nullable|string|max:3000', 'company_address' => 'nullable|string|max:400', 'company_phone' => ['nullable', ...self::phoneRule()], 'company_email' => 'nullable|email',
                'company_gstin' => ['nullable', 'regex:/^[0-9]{2}[A-Z0-9]{13}$/'], 'company_rera' => 'nullable|string|max:120', 'company_website' => 'nullable|url', 'facebook_url' => 'nullable|url:https', 'instagram_url' => 'nullable|url:https', 'linkedin_url' => 'nullable|url:https', 'footer_credit' => 'nullable|string|max:120', 'footer_credit_url' => 'nullable|url',
                'whatsapp_number' => ['nullable', ...self::phoneRule()], 'default_city' => 'required|string|max:80', 'logo' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:2048', 'hero' => 'nullable|image|mimes:png,jpg,jpeg,webp|max:12288', 'hero_title' => 'nullable|string|max:90',
            ],
            'business' => [
                'buyer_brokerage_percent' => $percent, 'seller_brokerage_percent' => $percent, 'tenant_brokerage_type' => 'required|in:days15,month1,month2,waived', 'owner_brokerage_type' => 'required|in:days15,month1,month2,waived',
                'commission_type' => ['required', self::in(Options::COMMISSION_TYPES)], 'commission_percent' => $percent, 'commission_fixed' => 'required|numeric|min:0', 'management_fee_type' => ['required', self::in(Options::FEE_TYPES)], 'management_fee_value' => 'required|numeric|min:0',
                'expiry_alert_days' => 'required|integer|between:1,180', 'grace_days' => 'required|integer|between:0,60', 'listing_expiry_days' => 'required|integer|between:1,730', 'lead_assignment' => ['required', self::in(Options::ASSIGNMENT)],
                'reminder_days' => 'nullable|array', 'reminder_days.*' => [self::in(Options::REMINDER_DAYS)], 'reminder_template' => 'required|string|max:900',
            ],
            'integrations' => [
                'mail_host' => 'nullable|string|max:190', 'mail_port' => 'nullable|integer|between:1,65535', 'mail_username' => 'nullable|string|max:190', 'mail_password' => 'nullable|string|max:190', 'mail_from' => 'nullable|email',
                'whatsapp_phone_id' => 'nullable|string|max:60', 'whatsapp_token' => 'nullable|string|max:1000', 'whatsapp_reminder_template' => 'nullable|string|max:120', 'whatsapp_template_language' => 'nullable|string|max:10',
                'sms_auth_key' => 'nullable|string|max:190', 'sms_template_id' => 'nullable|string|max:120', 'google_maps_key' => 'nullable|string|max:190',
            ],
        };
        if ($section === 'company') {
            $request->merge(['company_gstin' => strtoupper((string) $request->input('company_gstin')) ?: null]);
        }
        $data = $request->validate($rules, ['company_gstin.regex' => 'Enter a valid 15-character GSTIN.']);

        if ($section === 'company') {
            unset($data['logo'], $data['hero']);
            $data['logo_with_name'] = $request->boolean('logo_with_name');
            if ($request->hasFile('logo')) {
                $data['company_logo'] = $request->file('logo')->storeAs('company', Str::random(20).'.'.$request->file('logo')->guessExtension(), 'public_files');
            } elseif ($request->boolean('remove_logo')) {
                $data['company_logo'] = null;
            }
            if ($request->hasFile('hero')) {
                $data['hero_image'] = app(FileService::class)->addBanner($request->file('hero'));
            } elseif ($request->boolean('remove_hero')) {
                $data['hero_image'] = null;
            }
        }
        if ($section === 'business') {
            $data['reminder_days'] = array_map('intval', $data['reminder_days'] ?? []);
            $data['management_fee_enabled'] = $request->boolean('management_fee_enabled');
        }
        if ($section === 'integrations') {
            foreach (['email_notifications', 'whatsapp_enabled', 'otp_enabled'] as $switch) {
                $data[$switch] = $request->boolean($switch);
            }
            // Saved keys are never shown again. A blank box means "keep the saved one".
            foreach (['mail_password', 'whatsapp_token', 'sms_auth_key'] as $secret) {
                if (blank($data[$secret] ?? null)) {
                    unset($data[$secret]);
                }
            }
            if ($request->boolean('new_webhook')) {
                $data['webhook_token'] = Str::random(40);
            }
        }
        $before = $settings->all();
        $settings->set($data);
        $changes = collect($data)->filter(fn ($v, $k) => ($before[$k] ?? null) != $v)->map(fn ($v, $k) => in_array($k, Settings::SECRET, true) ? ['(hidden)', '(hidden)'] : [$before[$k] ?? null, $v])->all();
        if ($changes) {
            AuditLog::record('updated', changes: $changes, label: ucfirst($section).' settings');
        }

        return back()->with('success', 'Settings saved.'.($section === 'business' ? ' Confirmed deals keep the rates they were confirmed with.' : ''));
    }

    private function item(Request $request, string $list, $record = null): array
    {
        return match ($list) {
            'categories' => $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('property_categories')->ignore($record?->id)], 'segment' => ['required', self::in(Options::SEGMENTS)]]) + ['has_bhk' => $request->boolean('has_bhk')],
            'localities' => $request->validate(['name' => ['required', 'string', 'max:120', Rule::unique('localities')->where('city', $request->input('city'))->ignore($record?->id)], 'city' => 'required|string|max:80', 'lat' => 'nullable|numeric|between:-90,90', 'lng' => 'nullable|numeric|between:-180,180']),
            'statuses' => $request->validate(['label' => 'required|string|max:60', 'color' => ['required', Rule::in(self::COLORS)], 'sort' => 'required|integer|between:0,999']) + ($record?->is_system ? [] : ['is_closed' => $request->boolean('is_closed')]),
            default => abort(404),
        };
    }

    private const MODELS = ['categories' => PropertyCategory::class, 'localities' => Locality::class, 'statuses' => LeadStatus::class];

    public function storeItem(Request $request, string $list)
    {
        $data = $this->item($request, $list);
        if ($list === 'statuses') {
            $key = Str::slug($data['label'], '_') ?: 'status';
            $data['key'] = LeadStatus::where('key', $key)->exists() ? $key.'_'.Str::lower(Str::random(4)) : $key;
        }
        if ($list === 'categories') {
            $data['sort'] = (int) PropertyCategory::max('sort') + 1;
        }
        self::MODELS[$list]::create($data);

        return back()->with('success', 'Added.');
    }

    public function updateItem(Request $request, string $list, int $id)
    {
        $record = (self::MODELS[$list] ?? abort(404))::findOrFail($id);
        if ($request->has('toggle')) {
            abort_if($list === 'statuses' && $record->is_system, 422, 'Built-in statuses drive the automatic steps and cannot be hidden.');
            $record->update(['is_active' => ! $record->is_active]);
        } else {
            $record->update($this->item($request, $list, $record));
        }

        return back()->with('success', 'Saved.');
    }

    public function testEmail()
    {
        if (! setting('mail_host')) {
            return back()->with('warning', 'Save the mail server details first.');
        }
        try {
            SendMail::dispatchSync($this->me()->email, 'Test email', 'Email from the CRM is working.');
        } catch (\Throwable $e) {
            return back()->with('warning', 'The mail server refused the test: '.Str::limit($e->getMessage(), 200));
        }

        return back()->with('success', 'Test email sent to '.$this->me()->email.'.');
    }

    public function backup(Backup $backup)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        $name = $backup->run();
        AuditLog::record('backup_created', label: $name);

        return back()->with('success', 'Backup created.');
    }

    public function downloadBackup(string $name)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        abort_unless(preg_match('/^amplifyarc-[\d-]+\.sql\.gz$/', $name) && Storage::disk('backups')->exists($name), 404);
        AuditLog::record('backup_downloaded', label: $name);

        return Storage::disk('backups')->download($name);
    }

    public function cleanup(SampleCleanup $cleanup)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);

        return view('admin.cleanup', ['groups' => $cleanup->review()]);
    }

    public function runCleanup(Request $request, SampleCleanup $cleanup, Backup $backup)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        $data = $request->validate(['confirm' => 'required|in:DELETE', 'remove' => 'nullable|array', 'remove.*' => 'array', 'remove.*.*' => 'integer'], ['confirm.in' => 'Type DELETE to confirm.']);
        $backup->run();
        $counts = $cleanup->remove($data['remove'] ?? []);

        return redirect()->route('admin.dashboard', ['period' => 'all'])->with('success', 'Removed '.collect($counts)->filter()->map(fn ($n, $what) => "$n $what")->implode(', ').'. A backup was taken first.');
    }
}
