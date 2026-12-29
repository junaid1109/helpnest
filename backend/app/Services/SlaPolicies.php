<?php

namespace App\Services;

use App\Enums\TicketPriority;
use App\Models\SlaPolicy;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * The SLA targets of a workspace, one per priority. A priority the workspace has not set
 * falls back to SlaPolicy::DEFAULTS, so every workspace has sensible targets from day one.
 */
class SlaPolicies
{
    /**
     * @return list<array{priority: string, first_response_minutes: int|null, resolution_minutes: int|null, is_default: bool}>
     */
    public function all(Workspace $workspace): array
    {
        $stored = $workspace->slaPolicies()->get()->keyBy(fn (SlaPolicy $policy) => $policy->priority->value);

        // Most pressing first, the order people read targets in.
        $priorities = collect(TicketPriority::cases())->sortByDesc(fn (TicketPriority $p) => $p->weight());

        return $priorities->map(function (TicketPriority $priority) use ($stored) {
            $policy = $stored->get($priority->value);
            [$response, $resolution] = SlaPolicy::DEFAULTS[$priority->value];

            return [
                'priority' => $priority->value,
                'first_response_minutes' => $policy ? $policy->first_response_minutes : $response,
                'resolution_minutes' => $policy ? $policy->resolution_minutes : $resolution,
                'is_default' => $policy === null,
            ];
        })->values()->all();
    }

    /**
     * @return array{first_response_minutes: int|null, resolution_minutes: int|null}
     */
    public function for(Workspace $workspace, TicketPriority $priority): array
    {
        $target = collect($this->all($workspace))->firstWhere('priority', $priority->value);

        return [
            'first_response_minutes' => $target['first_response_minutes'],
            'resolution_minutes' => $target['resolution_minutes'],
        ];
    }

    /**
     * @param  list<array{priority: string, first_response_minutes: int|null, resolution_minutes: int|null}>  $policies
     */
    public function save(Workspace $workspace, array $policies): void
    {
        DB::transaction(function () use ($workspace, $policies) {
            foreach ($policies as $policy) {
                $workspace->slaPolicies()->updateOrCreate(
                    ['priority' => $policy['priority']],
                    [
                        'first_response_minutes' => $policy['first_response_minutes'],
                        'resolution_minutes' => $policy['resolution_minutes'],
                    ],
                );
            }
        });
    }

    /**
     * Go back to the defaults for every priority.
     */
    public function reset(Workspace $workspace): void
    {
        $workspace->slaPolicies()->delete();
    }
}
