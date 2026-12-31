<?php

namespace App\Services;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Hands new tickets to available members in turn. The member after whoever got the last
 * automatic ticket goes next, in a fixed order, so the load spreads evenly even as people
 * step in and out.
 */
class RoundRobinAssigner
{
    /**
     * The member who should take the next ticket, or null when nobody is available.
     * Run inside the transaction that creates the ticket, so two tickets arriving together
     * never go to the same person by accident.
     */
    public function next(Workspace $workspace): ?User
    {
        return DB::transaction(function () use ($workspace) {
            $last = Workspace::whereKey($workspace->id)->lockForUpdate()->value('round_robin_last_user_id');

            $pool = $this->pool($workspace);

            if ($pool === []) {
                return null;
            }

            $nextId = collect($pool)->first(fn (int $id) => $last === null || $id > $last) ?? $pool[0];

            $workspace->forceFill(['round_robin_last_user_id' => $nextId])->saveQuietly();

            return User::find($nextId);
        });
    }

    /**
     * Ids of the members who take part, in the order they take turns.
     *
     * @return list<int>
     */
    public function pool(Workspace $workspace): array
    {
        return $workspace->members()
            ->wherePivot('available', true)
            ->orderBy('users.id')
            ->pluck('users.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
