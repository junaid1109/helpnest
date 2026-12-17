<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationService
{
    /**
     * Invite someone to a workspace by email.
     *
     * Inviting an address that already has an invitation issues a fresh link (the old one stops
     * working) and resets the expiry, so this also covers "resend".
     */
    public function invite(Workspace $workspace, User $inviter, string $email, WorkspaceRole $role): WorkspaceInvitation
    {
        $email = Str::lower(trim($email));

        if ($workspace->members()->where('email', $email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'This person is already a member of the workspace.',
            ]);
        }

        $token = Str::random(64);

        $invitation = DB::transaction(fn () => WorkspaceInvitation::updateOrCreate(
            ['workspace_id' => $workspace->id, 'email' => $email],
            [
                'invited_by' => $inviter->id,
                'role' => $role,
                'token_hash' => WorkspaceInvitation::hashToken($token),
                'expires_at' => now()->addDays(WorkspaceInvitation::EXPIRES_AFTER_DAYS),
                'accepted_at' => null,
            ],
        ));

        $invitation->setRelation('workspace', $workspace)->setRelation('inviter', $inviter);

        Notification::route('mail', $email)
            ->notify(new WorkspaceInvitationNotification($invitation, $token));

        return $invitation;
    }

    public function revoke(WorkspaceInvitation $invitation): void
    {
        $invitation->delete();
    }
}
