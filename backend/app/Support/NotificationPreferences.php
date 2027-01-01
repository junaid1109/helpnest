<?php

namespace App\Support;

use App\Models\User;

/**
 * Which notifications a member also wants by email. The bell always shows everything; email is
 * on by default and each kind can be turned off on its own.
 */
final class NotificationPreferences
{
    public const ASSIGNED = 'ticket.assigned';

    public const CUSTOMER_REPLIED = 'ticket.customer_replied';

    /** @var array<string, string> What each kind is called in settings. */
    public const KINDS = [
        self::ASSIGNED => 'A ticket is assigned to me',
        self::CUSTOMER_REPLIED => 'A customer replies on my ticket',
    ];

    /**
     * Every kind with the member's choice, defaults filled in.
     *
     * @return array<string, array{label: string, email: bool}>
     */
    public static function for(User $user): array
    {
        $stored = $user->notification_preferences ?? [];

        return collect(self::KINDS)
            ->map(fn (string $label, string $kind) => [
                'label' => $label,
                'email' => (bool) ($stored[$kind]['email'] ?? true),
            ])
            ->all();
    }

    public static function wantsEmail(User $user, string $kind): bool
    {
        return self::for($user)[$kind]['email'] ?? false;
    }
}
