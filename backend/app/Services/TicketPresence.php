<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Tracks which team members have a ticket open, so two people don't answer the same customer.
 *
 * The web app sends a heartbeat every few seconds while the ticket is open. Anyone not heard
 * from within TIMEOUT_SECONDS counts as gone, so a closed tab clears itself even without a
 * goodbye. Kept in the cache rather than the database because it is short-lived by nature.
 */
class TicketPresence
{
    public const TIMEOUT_SECONDS = 30;

    public function __construct(private readonly Repository $cache) {}

    /**
     * Record that the user is looking at (and maybe typing on) the ticket.
     *
     * @return list<array{id: int, name: string, composing: bool, since: string}>
     */
    public function heartbeat(Ticket $ticket, User $user, bool $composing): array
    {
        return $this->update($ticket, function (array $viewers) use ($user, $composing) {
            $viewers[$user->id] = [
                'id' => $user->id,
                'name' => $user->name,
                'composing' => $composing,
                'since' => $viewers[$user->id]['since'] ?? now()->toIso8601String(),
                'seen_at' => now()->getTimestamp(),
            ];

            return $viewers;
        }, exclude: $user->id);
    }

    public function leave(Ticket $ticket, User $user): void
    {
        $this->update($ticket, function (array $viewers) use ($user) {
            unset($viewers[$user->id]);

            return $viewers;
        });
    }

    /**
     * @return list<array{id: int, name: string, composing: bool, since: string}>
     */
    public function others(Ticket $ticket, User $user): array
    {
        return $this->present($this->cache->get($this->key($ticket), []), $user->id);
    }

    /**
     * @param  callable(array<int, array<string, mixed>>): array<int, array<string, mixed>>  $change
     * @return list<array{id: int, name: string, composing: bool, since: string}>
     */
    private function update(Ticket $ticket, callable $change, ?int $exclude = null): array
    {
        $key = $this->key($ticket);

        // Two agents' heartbeats can arrive together; the lock keeps one from undoing the other.
        return Cache::lock("{$key}:lock", 5)->block(3, function () use ($key, $change, $exclude) {
            $viewers = $change($this->withoutStale($this->cache->get($key, [])));
            $this->cache->put($key, $viewers, self::TIMEOUT_SECONDS * 2);

            return $this->present($viewers, $exclude);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $viewers
     * @return array<int, array<string, mixed>>
     */
    private function withoutStale(array $viewers): array
    {
        $cutoff = Carbon::now()->subSeconds(self::TIMEOUT_SECONDS)->getTimestamp();

        return array_filter($viewers, fn (array $viewer) => $viewer['seen_at'] >= $cutoff);
    }

    /**
     * @param  array<int, array<string, mixed>>  $viewers
     * @return list<array{id: int, name: string, composing: bool, since: string}>
     */
    private function present(array $viewers, ?int $exclude): array
    {
        return collect($this->withoutStale($viewers))
            ->reject(fn (array $viewer) => $viewer['id'] === $exclude)
            ->sortBy('since')
            ->map(fn (array $viewer) => [
                'id' => $viewer['id'],
                'name' => $viewer['name'],
                'composing' => $viewer['composing'],
                'since' => $viewer['since'],
            ])
            ->values()
            ->all();
    }

    private function key(Ticket $ticket): string
    {
        return "ticket-presence:{$ticket->id}";
    }
}
