<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Commission;
use App\Models\Lead;
use App\Models\Locality;
use App\Models\PropertyCategory;
use App\Models\Role;
use App\Models\User;
use App\Services\LeadService;
use App\Services\Ledger;
use App\Services\Reports;
use App\Support\Options;
use App\Support\Permissions;
use App\Support\ReportFilters;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class TeamController extends Controller
{
    public function index(Request $request)
    {
        if ($request->input('tab') === 'roles') {
            return view('admin.team.roles', ['roles' => Role::withCount('users')->orderBy('id')->get()]);
        }

        return view('admin.team.index', ['items' => User::with('role')->withCount(['leads as open_leads' => fn ($q) => $q->open()])->orderByDesc('is_active')->orderBy('name')->get()]);
    }

    private function form(User $user)
    {
        return view('admin.team.form', ['u' => $user, 'roles' => Role::orderBy('id')->get(), 'localities' => Locality::options(), 'categories' => PropertyCategory::options()]);
    }

    public function create(Request $request)
    {
        $role = $request->filled('role') ? Role::where('slug', $request->input('role'))->value('id') : null;

        return $this->form(new User(['is_available' => true, 'role_id' => $role, 'designation' => $role && $request->input('role') === 'agent' ? 'Agent' : null]));
    }

    public function edit(User $user)
    {
        $this->protectAdmin($user);

        return $this->form($user);
    }

    /** Only a super admin can touch super admin accounts or hand out that role. */
    private function protectAdmin(User $user, ?int $roleId = null): void
    {
        $grantsAdmin = $roleId && Role::find($roleId)?->slug === 'super_admin';
        abort_if(! $this->me()->isSuperAdmin() && (($user->exists && $user->isSuperAdmin()) || $grantsAdmin), 403, 'Only a super admin can do this.');
    }

    private function protectLastAdmin(User $user): void
    {
        if ($user->isSuperAdmin() && User::active()->whereKeyNot($user->id)->where('role_id', $user->role_id)->doesntExist()) {
            Ledger::fail('role_id', 'This is the only active super admin. Create another one first.');
        }
    }

    private function validated(Request $request, User $user): array
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:190', Rule::unique('users')->ignore($user->id)], 'phone' => ['nullable', ...self::phoneRule()], 'designation' => 'nullable|string|max:80', 'role_id' => 'required|exists:roles,id',
            'commission_type' => ['nullable', self::in(Options::COMMISSION_TYPES)], 'commission_percent' => 'required_if:commission_type,percent,custom|nullable|numeric|between:0,100', 'commission_fixed' => 'required_if:commission_type,fixed,custom|nullable|numeric|min:0|max:9999999999',
            'locality_ids' => 'nullable|array', 'locality_ids.*' => 'exists:localities,id', 'category_ids' => 'nullable|array', 'category_ids.*' => 'exists:property_categories,id',
            'overrides' => 'nullable|array', 'overrides.*' => 'nullable|in:allow,deny',
        ]);
        $this->protectAdmin($user, (int) $data['role_id']);
        $overrides = collect($data['overrides'] ?? [])->only(Permissions::keys())->filter()->map(fn ($v) => $v === 'allow')->all();
        // Nobody can hand out access they do not have themselves.
        foreach ($overrides as $permission => $allowed) {
            abort_if($allowed && ! $this->me()->allows($permission), 403, 'You cannot grant access that you do not have.');
        }
        unset($data['overrides']);

        return $data + ['permission_overrides' => $overrides ?: null, 'is_available' => $request->boolean('is_available'), 'locality_ids' => null, 'category_ids' => null];
    }

    public function store(Request $request)
    {
        $user = new User;
        $data = $this->validated($request, $user) + $request->validate(['password' => ['required', Password::min(8)->letters()->numbers()]]);
        $user->fill($data + ['must_change_password' => true])->save();

        return redirect()->route('admin.team.show', $user)->with('success', 'Employee added. Give them the email and first password you typed, and the address '.route('login').'. They choose their own password at first sign-in.');
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        if ((int) $data['role_id'] !== $user->role_id) {
            $this->protectLastAdmin($user);
        }
        $user->update($data);

        return redirect()->route('admin.team.show', $user)->with('success', 'Employee saved.');
    }

    public function show(User $user, Reports $reports)
    {
        $f = new ReportFilters('all', employee: $user->id);

        return view('admin.team.show', [
            'u' => $user->load('role'), 'numbers' => $reports->performance($f)['rows']->first(), 'commission' => Commission::live()->where('user_id', $user->id)->selectRaw('coalesce(sum(earned),0) earned, coalesce(sum(paid),0) paid')->first(),
            'openLeads' => Lead::open()->where('assigned_to', $user->id)->count(), 'people' => User::executives()->where('id', '!=', $user->id)->pluck('name', 'id'),
            'logs' => AuditLog::where('user_id', $user->id)->latest('created_at')->latest('id')->paginate(25),
        ]);
    }

    public function active(User $user)
    {
        $this->protectAdmin($user);
        abort_if($user->id === $this->me()->id, 422, 'You cannot deactivate your own account.');
        if ($user->is_active) {
            $this->protectLastAdmin($user);
        }
        $user->update(['is_active' => ! $user->is_active]);
        if (! $user->is_active) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        return back()->with('success', $user->is_active ? "{$user->name} can sign in again." : "{$user->name} has been deactivated and signed out.");
    }

    public function password(Request $request, User $user)
    {
        $this->protectAdmin($user);
        $data = $request->validate(['password' => ['required', Password::min(8)->letters()->numbers()]]);
        $user->forceFill(['password' => $data['password'], 'must_change_password' => true, 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        AuditLog::record('reset_password', $user);

        return back()->with('success', 'Password reset. They must choose a new one at the next login.');
    }

    public function reassign(Request $request, User $user, LeadService $leads)
    {
        $data = $request->validate(['to' => ['required', Rule::exists('users', 'id')->where('is_active', true), Rule::notIn([$user->id])]]);
        $to = User::findOrFail($data['to']);
        $items = Lead::open()->where('assigned_to', $user->id)->get();
        DB::transaction(fn () => $items->each(fn ($l) => $leads->assign($l, $to)));

        return back()->with('success', "{$items->count()} open leads moved to {$to->name}.");
    }

    public function storeRole(Request $request)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        $data = $request->validate(['name' => 'required|string|max:80|unique:roles,name', 'copy' => 'nullable|exists:roles,id']);
        $slug = Str::slug($data['name'], '_') ?: 'role';
        $role = Role::create(['name' => $data['name'], 'slug' => Role::where('slug', $slug)->exists() ? $slug.'_'.Str::lower(Str::random(4)) : $slug, 'permissions' => Role::find($data['copy'] ?? 0)?->permissions ?? ['dashboard.view']]);

        return redirect()->route('admin.team', ['tab' => 'roles', 'role' => $role->id])->with('success', 'Role added. Choose its permissions below.');
    }

    public function updateRole(Request $request, Role $role)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        abort_if($role->slug === 'super_admin', 422, 'The super admin role always has full access.');
        $data = $request->validate(['name' => ['required', 'string', 'max:80', Rule::unique('roles')->ignore($role->id)], 'permissions' => 'nullable|array', 'permissions.*' => [Rule::in(Permissions::keys())]]);
        $role->update(['name' => $data['name'], 'permissions' => array_values($data['permissions'] ?? [])]);

        return back()->with('success', "Permissions of {$role->name} saved.");
    }

    public function destroyRole(Role $role)
    {
        abort_unless($this->me()->isSuperAdmin(), 403);
        if ($role->is_system || $role->users()->exists()) {
            Ledger::fail('role', 'Built-in roles, and roles given to employees, cannot be deleted.');
        }
        $role->delete();

        return redirect()->route('admin.team', ['tab' => 'roles'])->with('success', 'Role deleted.');
    }
}
