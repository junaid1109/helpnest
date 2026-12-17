<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Invitation\RegisterFromInvitationRequest;
use App\Http\Resources\UserResource;
use App\Http\Resources\WorkspaceResource;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use App\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Endpoints the invitee uses after opening the emailed link.
 */
class InvitationAcceptanceController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    /**
     * Preview an invitation so the web app can show who invited them and which form to use.
     */
    public function show(string $token): JsonResponse
    {
        $invitation = $this->resolve($token)->load('workspace', 'inviter');

        return response()->json([
            'email' => $invitation->email,
            'role' => $invitation->role->value,
            'workspace' => ['name' => $invitation->workspace->name, 'slug' => $invitation->workspace->slug],
            'invited_by' => $invitation->inviter?->name,
            'expires_at' => $invitation->expires_at,
            'has_account' => User::where('email', $invitation->email)->exists(),
        ]);
    }

    /**
     * Accept as the signed-in user.
     */
    public function accept(Request $request, string $token): WorkspaceResource
    {
        $workspace = $this->invitations->accept($this->resolve($token), $request->user());

        return WorkspaceResource::make($workspace->loadCount('members'));
    }

    /**
     * Create an account for the invited address and accept in one step.
     */
    public function register(RegisterFromInvitationRequest $request, string $token): JsonResponse
    {
        $invitation = $this->resolve($token);
        $user = $this->invitations->registerAndAccept($invitation, $request->validated());

        return response()->json([
            'user' => UserResource::make($user),
            'workspace' => WorkspaceResource::make($invitation->workspace),
            'token' => $user->createToken($request->input('device_name') ?: 'web')->plainTextToken,
        ], Response::HTTP_CREATED);
    }

    private function resolve(string $token): WorkspaceInvitation
    {
        $invitation = WorkspaceInvitation::findByToken($token);

        abort_if($invitation === null || $invitation->workspace === null, Response::HTTP_NOT_FOUND);
        abort_unless($invitation->isPending(), Response::HTTP_GONE, 'This invitation has expired or was already used.');

        return $invitation;
    }
}
