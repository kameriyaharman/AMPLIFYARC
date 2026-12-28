<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AuthController extends Controller
{
    public function show()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            return back()->withInput($request->only('email'))->withErrors(['email' => 'The email or password is not correct.']);
        }
        $request->session()->regenerate();
        $user = $request->user();
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        AuditLog::record('signed_in', label: '');

        return redirect($this->destination($request));
    }

    /** The page that asked for a sign-in, when this person may open it. Otherwise their own start page. */
    private function destination(Request $request): string
    {
        $user = $request->user();
        $url = $request->session()->pull('url.intended');
        if (! $url || parse_url($url, PHP_URL_PATH) === '/admin') {
            return $user->home();
        }
        try {
            $needs = Route::getRoutes()->match(Request::create($url))->gatherMiddleware();
        } catch (HttpExceptionInterface) {
            return $user->home();
        }
        foreach ($needs as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:') && ! $user->allows(substr($middleware, 4))) {
                return $user->home();
            }
        }

        return $url;
    }

    public function logout(Request $request)
    {
        AuditLog::record('signed_out', label: '');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
