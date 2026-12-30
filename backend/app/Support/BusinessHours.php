<?php

namespace App\Support;

use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * The hours a workspace answers tickets, in its own time zone. SLA clocks only run inside them,
 * so an urgent ticket that arrives on Friday night is due a reply on Monday morning, not at
 * 3 AM on Saturday. Without a schedule the team works around the clock.
 *
 * A schedule has one window per day, keyed mon to sun: ['start' => '09:00', 'end' => '17:30'],
 * or null for a day off. An end of 24:00 runs to midnight.
 */
class BusinessHours
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    /** A schedule a new workspace can start from: weekdays 9 to 5. */
    public const WEEKDAYS_NINE_TO_FIVE = [
        'mon' => ['start' => '09:00', 'end' => '17:00'],
        'tue' => ['start' => '09:00', 'end' => '17:00'],
        'wed' => ['start' => '09:00', 'end' => '17:00'],
        'thu' => ['start' => '09:00', 'end' => '17:00'],
        'fri' => ['start' => '09:00', 'end' => '17:00'],
        'sat' => null,
        'sun' => null,
    ];

    /**
     * @param  array<string, array{start: string, end: string}|null>|null  $schedule
     */
    public function __construct(
        private readonly ?array $schedule,
        private readonly string $timezone = 'UTC',
    ) {
        if ($schedule !== null && array_filter($schedule) === []) {
            throw new InvalidArgumentException('A schedule needs at least one working day.');
        }
    }

    public static function forWorkspace(Workspace $workspace): self
    {
        return new self($workspace->business_hours, $workspace->timezone ?: 'UTC');
    }

    public function isAlwaysOpen(): bool
    {
        return $this->schedule === null;
    }

    /**
     * The moment that falls $seconds of working time after $from.
     */
    public function addSeconds(CarbonInterface $from, int $seconds): CarbonImmutable
    {
        $cursor = CarbonImmutable::instance($from);

        if ($this->isAlwaysOpen()) {
            return $cursor->addSeconds($seconds);
        }

        $cursor = $cursor->setTimezone($this->timezone);
        $left = $seconds;

        // Every schedule has at least one working day a week, so each pass gets closer to the end.
        while (true) {
            [$opens, $closes] = $this->windowOn($cursor) ?? [null, null];

            if ($opens !== null && $cursor < $closes) {
                $start = $cursor->max($opens);
                $available = (int) $start->diffInSeconds($closes);

                if ($left <= $available) {
                    return $start->addSeconds($left)->utc();
                }

                $left -= $available;
            }

            $cursor = $cursor->addDay()->startOfDay();
        }
    }

    public function addMinutes(CarbonInterface $from, int $minutes): CarbonImmutable
    {
        return $this->addSeconds($from, $minutes * 60);
    }

    /**
     * How much working time lies between two moments.
     */
    public function secondsBetween(CarbonInterface $from, CarbonInterface $to): int
    {
        if ($to <= $from) {
            return 0;
        }

        if ($this->isAlwaysOpen()) {
            return (int) $from->diffInSeconds($to, true);
        }

        $from = CarbonImmutable::instance($from)->setTimezone($this->timezone);
        $to = CarbonImmutable::instance($to)->setTimezone($this->timezone);
        $total = 0;

        for ($day = $from->startOfDay(); $day < $to; $day = $day->addDay()) {
            $window = $this->windowOn($day);

            if ($window === null) {
                continue;
            }

            $start = $from->max($window[0]);
            $end = $to->min($window[1]);

            if ($end > $start) {
                $total += (int) $start->diffInSeconds($end);
            }
        }

        return $total;
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function windowOn(CarbonImmutable $moment): ?array
    {
        $day = strtolower($moment->format('D'));
        $window = $this->schedule[$day] ?? null;

        if ($window === null) {
            return null;
        }

        return [$this->at($moment, $window['start']), $this->at($moment, $window['end'])];
    }

    private function at(CarbonImmutable $moment, string $time): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        // setTime(24, 0) rolls over to the next midnight, which is what an end of 24:00 means.
        return $moment->setTime($hour, $minute);
    }
}
