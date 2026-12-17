<?php

namespace App\Services;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Notifications\WorkspaceInvitationNotification;
use Illuminate\Auth\Access\AuthorizationException;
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

    /**
     * Add an existing account to the invited workspace.
     *
     * @throws AuthorizationException when the invitation was sent to another address
     */
    public function accept(WorkspaceInvitation $invitation, User $user): Workspace
    {
        if (Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw new AuthorizationException('This invitation was sent to a different email address.');
        }

        return DB::transaction(function () use ($invitation, $user) {
            $workspace = $invitation->workspace;

            if (! $workspace->hasMember($user)) {
                $workspace->members()->attach($user->id, ['role' => $invitation->role->value]);
                $workspace->rememberRole($user, $invitation->role);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();

            return $workspace;
        });
    }

    /**
     * Create an account for the invited email address and join the workspace.
     *
     * The address is treated as verified, because the invitee proved access to it by opening
     * the emailed link.
     *
     * @param  array{name: string, password: string}  $data
     */
    public function registerAndAccept(WorkspaceInvitation $invitation, array $data): User
    {
        if (User::where('email', $invitation->email)->exists()) {
            throw ValidationException::withMessages([
                'email' => 'An account with this email already exists. Sign in to accept the invitation.',
            ]);
        }

        return DB::transaction(function () use ($invitation, $data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $invitation->email,
                'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $this->accept($invitation, $user);

            return $user;
        });
    }

    public function revoke(WorkspaceInvitation $invitation): void
    {
        $invitation->delete();
    }
}
