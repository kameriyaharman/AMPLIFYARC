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

        // Filters in the address are single values. A list in their place only comes from a tampered link.
        if ($request->isMethod('GET')) {
            $request->query->replace(array_filter($request->query->all(), fn ($value, $key) => ! is_array($value) || $key === 'locality_ids', ARRAY_FILTER_USE_BOTH));
        }

        return $next($request);
    }
}
