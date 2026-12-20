<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\Audit\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function update(Request $request): UserResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);
        $request->user()->update($data);
        $this->logger->log('profile.updated', $request->user());

        return (new UserResource($request->user()->load(['organization', 'department', 'roles', 'telegramAccount'])))->withPermissions();
    }

    public function password(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults(), 'different:current_password'],
        ]);
        $request->user()->update(['password' => $data['password']]);
        $this->logger->log('profile.password_changed', $request->user());

        return response()->json(['message' => __('Parol o‘zgartirildi')]);
    }
}
