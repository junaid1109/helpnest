<?php

namespace App\Enums;

enum WorkspaceRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Agent = 'agent';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Admin => 'Admin',
            self::Agent => 'Agent',
        };
    }

    /**
     * Whether this role may manage workspace settings and members.
     */
    public function canManageWorkspace(): bool
    {
        return in_array($this, [self::Owner, self::Admin], true);
    }

    /**
     * Roles that can be assigned through the members API (ownership is transferred separately).
     *
     * @return list<string>
     */
    public static function assignable(): array
    {
        return [self::Admin->value, self::Agent->value];
    }
}
