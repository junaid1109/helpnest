<?php

namespace Tests\Unit;

use App\Models\WorkspaceInvitation;
use PHPUnit\Framework\TestCase;

class WorkspaceInvitationTest extends TestCase
{
    public function test_tokens_are_stored_as_sha256_hashes(): void
    {
        $hash = WorkspaceInvitation::hashToken('plain-token');

        $this->assertSame(64, strlen($hash));
        $this->assertNotSame('plain-token', $hash);
        $this->assertSame($hash, WorkspaceInvitation::hashToken('plain-token'));
    }
}
