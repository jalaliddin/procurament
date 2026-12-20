<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function login(Request $request): UserResource
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $user = User::query()->where('email', mb_strtolower($credentials['email']))->first();
        $valid = Auth::guard('web')->validate(['email' => mb_strtolower($credentials['email']), 'password' => $credentials['password']]);

        if (! $user || ! $valid) {
            $this->logger->log('auth.login_failed', $user, ['causer' => null, 'properties' => ['email' => $credentials['email']]]);
            throw ValidationException::withMessages(['email' => __('Email yoki parol noto‘g‘ri')]);
        }
        if (! $user->is_active) {
            $this->logger->log('auth.login_blocked', $user, ['causer' => $user]);
            throw ValidationException::withMessages(['email' => __('Hisobingiz bloklangan. Administratorga murojaat qiling.')]);
        }

        Auth::guard('web')->login($user, (bool) ($credentials['remember'] ?? false));
        if ($request->hasSession()) {
            $request->session()->regenerate();
        }
        $user->forceFill(['last_login_at' => now()])->saveQuietly();
        $this->logger->log('auth.login', $user, ['causer' => $user]);

        return $this->me($request->setUserResolver(fn () => $user));
    }

    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
        $this->logger->log('auth.logout', $user, ['causer' => $user]);

        return response()->json(['message' => __('Tizimdan chiqildi')]);
    }

    public function me(Request $request): UserResource
    {
        $user = $request->user()->load(['organization', 'department', 'roles', 'telegramAccount']);

        return (new UserResource($user))->withPermissions();
    }
}
