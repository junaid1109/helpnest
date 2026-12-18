<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdatePasswordRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\ProfileService;
use Illuminate\Http\JsonResponse;

class ProfileController extends Controller
{
    public function __construct(private readonly ProfileService $profiles) {}

    public function update(UpdateProfileRequest $request): UserResource
    {
        return UserResource::make($this->profiles->update($request->user(), $request->validated()));
    }

    public function password(UpdatePasswordRequest $request): JsonResponse
    {
        $revoked = $this->profiles->changePassword($request->user(), $request->string('password')->value());

        return response()->json([
            'message' => 'Password updated.',
            'other_sessions_revoked' => $revoked,
        ]);
    }
}
