<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureUserIsActive
{
    private const ADMIN_TYPE_ID = 1;   // IWMS_UserTypes: 1 = Admin (always active)

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && (int) $user->usertype_id !== self::ADMIN_TYPE_ID && ! (bool) $user->is_active) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors(['email' => 'Your account has been deactivated. Contact an administrator.']);
        }

        return $next($request);
    }
}