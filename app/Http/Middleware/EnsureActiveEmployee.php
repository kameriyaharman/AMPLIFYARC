<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureActiveEmployee
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if (! $user->is_active) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['email' => 'This account has been deactivated. Please contact the administrator.']);
        }
        if ($user->must_change_password && ! $request->routeIs('admin.profile', 'admin.profile.*')) {
            return redirect()->route('admin.profile')->with('warning', 'Please choose your own password to continue.');
        }

        return $next($request);
    }
}
