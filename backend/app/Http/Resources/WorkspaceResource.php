<?php

namespace App\Http\Resources;

use App\Models\Workspace;
use App\Services\InboundEmailService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Workspace
 */
class WorkspaceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'plan' => $this->plan,
            'timezone' => $this->timezone,
            'settings' => $this->settings ?? (object) [],
            'auto_assign' => (bool) $this->auto_assign,
            'auto_close_after_days' => $this->auto_close_after_days,
            // Where customers can email to open tickets in this workspace.
            'portal_enabled' => (bool) $this->portal_enabled,
            'inbound_email' => InboundEmailService::addressFor($this->resource),
            'role' => $this->whenPivotLoaded('workspace_user', fn () => $this->pivot->role),
            'members_count' => $this->whenCounted('members'),
            'owner' => UserResource::make($this->whenLoaded('owner')),
            'created_at' => $this->created_at,
        ];
    }
}
