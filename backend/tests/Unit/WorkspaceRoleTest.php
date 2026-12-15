<?php

namespace Tests\Unit;

use App\Enums\WorkspaceRole;
use PHPUnit\Framework\TestCase;

class WorkspaceRoleTest extends TestCase
{
    public function test_only_owners_and_admins_manage_the_workspace(): void
    {
        $this->assertTrue(WorkspaceRole::Owner->canManageWorkspace());
        $this->assertTrue(WorkspaceRole::Admin->canManageWorkspace());
        $this->assertFalse(WorkspaceRole::Agent->canManageWorkspace());
    }

    public function test_owner_is_not_assignable(): void
    {
        $this->assertSame(['admin', 'agent'], WorkspaceRole::assignable());
    }
}
