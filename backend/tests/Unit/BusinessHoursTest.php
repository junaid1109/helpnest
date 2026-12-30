<?php

namespace Tests\Unit;

use App\Support\BusinessHours;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BusinessHoursTest extends TestCase
{
    /** Weekdays 9 to 5 in Karachi (UTC+5). 2027-01-01 is a Friday. */
    private function karachi(): BusinessHours
    {
        return new BusinessHours(BusinessHours::WEEKDAYS_NINE_TO_FIVE, 'Asia/Karachi');
    }

    private function utc(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse($time, 'UTC');
    }

    public function test_without_a_schedule_the_clock_runs_around_the_clock(): void
    {
        $hours = new BusinessHours(null);

        $this->assertTrue($hours->isAlwaysOpen());
        $this->assertEquals($this->utc('2027-01-02 03:00'), $hours->addMinutes($this->utc('2027-01-01 23:00'), 240));
        $this->assertSame(4 * 3600, $hours->secondsBetween($this->utc('2027-01-01 23:00'), $this->utc('2027-01-02 03:00')));
    }

    public function test_time_inside_a_working_day_is_counted_as_it_is(): void
    {
        // 10:00 Karachi on Friday, plus 2 hours.
        $due = $this->karachi()->addMinutes($this->utc('2027-01-01 05:00'), 120);

        $this->assertEquals($this->utc('2027-01-01 07:00'), $due);
    }

    public function test_work_left_at_closing_time_carries_over_the_weekend(): void
    {
        // 16:00 Karachi on Friday with 4 hours of work: 1 hour Friday, 3 hours Monday from 09:00.
        $due = $this->karachi()->addMinutes($this->utc('2027-01-01 11:00'), 240);

        $this->assertEquals($this->utc('2027-01-04 07:00'), $due);
        $this->assertSame('Monday 12:00', $due->setTimezone('Asia/Karachi')->format('l H:i'));
    }

    public function test_a_ticket_opened_out_of_hours_starts_counting_when_the_team_starts(): void
    {
        // Saturday night in Karachi, 1 hour of work: Monday 10:00.
        $due = $this->karachi()->addMinutes($this->utc('2027-01-02 18:00'), 60);

        $this->assertSame('2027-01-04 10:00', $due->setTimezone('Asia/Karachi')->format('Y-m-d H:i'));
    }

    public function test_working_time_between_two_moments_skips_nights_and_days_off(): void
    {
        // Friday 15:00 to Monday 11:00 Karachi: 2 hours Friday and 2 hours Monday.
        $seconds = $this->karachi()->secondsBetween($this->utc('2027-01-01 10:00'), $this->utc('2027-01-04 06:00'));

        $this->assertSame(4 * 3600, $seconds);
        $this->assertSame(0, $this->karachi()->secondsBetween($this->utc('2027-01-02 06:00'), $this->utc('2027-01-03 12:00')));
        $this->assertSame(0, $this->karachi()->secondsBetween($this->utc('2027-01-04 06:00'), $this->utc('2027-01-01 06:00')));
    }

    public function test_a_day_can_run_to_midnight(): void
    {
        $hours = new BusinessHours(['fri' => ['start' => '20:00', 'end' => '24:00']], 'UTC');

        $this->assertEquals($this->utc('2027-01-08 21:00'), $hours->addMinutes($this->utc('2027-01-01 23:00'), 120));
    }

    public function test_a_schedule_needs_a_working_day(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BusinessHours(['mon' => null, 'tue' => null]);
    }
}
