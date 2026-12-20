<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Nofaol (bloklangan) foydalanuvchi sessiyasini darhol yopadi. */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ! $user->is_active) {
            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
            }

            return response()->json(['message' => __('Hisobingiz bloklangan. Administratorga murojaat qiling.'), 'code' => 'account_disabled'], 403);
        }

        return $next($request);
    }
}
