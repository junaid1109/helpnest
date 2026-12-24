<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Finds tickets by words in the subject, the customer or any message, or by "#42".
 *
 * MySQL, MariaDB and Postgres use their full text index. Other databases (SQLite in tests and
 * local development) fall back to matching every word as a substring, which gives the same
 * results for the short queries people type into an inbox.
 */
class TicketSearch
{
    /**
     * @param  Builder<Ticket>|HasMany<Ticket, Workspace>  $query
     */
    public function apply(Builder|HasMany $query, string $term): void
    {
        $term = trim($term);
        $words = self::words($term);
        $number = ltrim($term, '#');

        if ($words === [] && ! ctype_digit($number)) {
            // Only punctuation: nothing can match, rather than everything.
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $query) use ($words, $number) {
            if ($words !== []) {
                $query->where(fn (Builder $query) => $this->matchWords($query, $words));
            }

            if (ctype_digit($number)) {
                $query->orWhere('number', (int) $number);
            }
        });
    }

    /**
     * The words of a query, lowercased, with punctuation and duplicates removed.
     *
     * @return list<string>
     */
    public static function words(string $term): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($term), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return array_values(array_unique($words));
    }

    /**
     * @param  Builder<Ticket>  $query
     * @param  list<string>  $words
     */
    private function matchWords(Builder $query, array $words): void
    {
        $driver = DB::connection($query->getModel()->getConnectionName())->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            // Every word must appear; a trailing * lets "refun" find "refund".
            $query->whereFullText('search_text', implode(' ', array_map(fn ($w) => "+{$w}*", $words)), ['mode' => 'boolean']);

            return;
        }

        if ($driver === 'pgsql') {
            $query->whereFullText('search_text', implode(' ', $words));

            return;
        }

        foreach ($words as $word) {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word);
            $query->whereRaw("search_text like ? escape '\\'", ['%'.$escaped.'%']);
        }
    }
}
