<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show()
    {
        return view('admin.profile', ['user' => $this->me()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate(['name' => 'required|string|max:120', 'phone' => ['nullable', ...self::phoneRule()]]);
        $this->me()->update($data + ['is_available' => $request->boolean('is_available')]);

        return back()->with('success', 'Profile saved.');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::min(8)->letters()->numbers()]]);
        Auth::logoutOtherDevices($data['current_password']);
        $this->me()->update(['password' => $data['password'], 'must_change_password' => false]);
        $request->session()->regenerate();
        AuditLog::record('changed_password', $this->me());

        return back()->with('success', 'Password changed.');
    }

    public function resetCalendar()
    {
        $this->me()->forceFill(['calendar_token' => Str::random(48)])->save();

        return back()->with('success', 'New calendar link created. The old link no longer works.');
    }

    public function notifications()
    {
        return view('admin.notifications', ['items' => $this->me()->notifications()->paginate(25)]);
    }

    public function open(string $id)
    {
        $item = $this->me()->notifications()->findOrFail($id);
        $item->markAsRead();

        return redirect($item->data['url']);
    }

    public function readAll()
    {
        $this->me()->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
