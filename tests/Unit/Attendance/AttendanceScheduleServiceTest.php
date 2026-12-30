<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\AttendanceScheduleService as Schedule;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 2: Jendela absen
 */
class AttendanceScheduleServiceTest extends TestCase
{
    private const MON_WED_FRI = [1, 3, 5];

    private function wib(string $datetime): CarbonImmutable
    {
        return CarbonImmutable::parse($datetime, 'Asia/Jakarta');
    }

    public function test_monday_open_until_235959_wib(): void
    {
        // 4 Januari 2027 = Senin
        $this->assertTrue(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', $this->wib('2027-01-04 00:00:00')));
        $this->assertTrue(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', $this->wib('2027-01-04 23:59:59')));
        $this->assertFalse(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', $this->wib('2027-01-05 00:00:00')));
        $this->assertFalse(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', $this->wib('2027-01-03 23:59:59')));
    }

    public function test_day_without_schedule_is_closed(): void
    {
        // 5 Januari 2027 = Selasa
        $this->assertFalse(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-05', $this->wib('2027-01-05 10:00:00')));
    }

    public function test_server_timezone_does_not_matter(): void
    {
        // 23:30 WIB Senin = 16:30 UTC Senin; 00:30 WIB Selasa = 17:30 UTC Senin
        $this->assertTrue(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', CarbonImmutable::parse('2027-01-04 16:30:00', 'UTC')));
        $this->assertFalse(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', CarbonImmutable::parse('2027-01-04 17:30:00', 'UTC')));
        // Server di zona CST (UTC+8): 00:30 Selasa CST = 23:30 Senin WIB, masih terbuka
        $this->assertTrue(Schedule::isOpenFor(self::MON_WED_FRI, '2027-01-04', CarbonImmutable::parse('2027-01-05 00:30:00', 'Asia/Shanghai')));
    }

    public function test_dates_between_returns_scheduled_dates_capped(): void
    {
        $dates = Schedule::datesBetween(self::MON_WED_FRI, '2026-12-01', '2026-12-31', $this->wib('2026-12-16 08:00'));

        $this->assertSame(
            ['2026-12-02', '2026-12-04', '2026-12-07', '2026-12-09', '2026-12-11', '2026-12-14', '2026-12-16'],
            array_map(fn ($d) => $d->format('Y-m-d'), $dates)
        );
        // Desember 2026 penuh = 13 sesi
        $this->assertCount(13, Schedule::datesBetween(self::MON_WED_FRI, '2026-12-01', '2026-12-31'));
    }

    public function test_property_open_window_random(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);

        for ($i = 0; $i < 200; $i++) {
            $days = array_values(array_filter(range(1, 7), fn () => mt_rand(0, 1) === 1));
            $date = $this->wib('2026-01-01')->addDays(mt_rand(0, 730));

            // Waktu acak ±3 hari di sekitar tanggal, termasuk tepat di batas
            $boundaries = [
                $date->setTime(0, 0, 0),
                $date->setTime(23, 59, 59),
                $date->addDay()->setTime(0, 0, 0),
                $date->subSecond(),
            ];
            $now = mt_rand(0, 3) === 0
                ? $boundaries[array_rand($boundaries)]
                : $date->addSeconds(mt_rand(-3 * 86400, 4 * 86400));
            // Kadang dinyatakan dalam zona lain
            $zones = ['UTC', 'Asia/Shanghai', 'America/Chicago', 'Asia/Jakarta'];
            $now = $now->setTimezone($zones[mt_rand(0, 3)]);

            // Oracle independen: bandingkan timestamp dengan [awal hari, 23:59:59] WIB
            $start = $date->setTime(0, 0, 0)->getTimestamp();
            $end = $date->setTime(23, 59, 59)->getTimestamp();
            $expected = in_array((int) $date->format('N'), $days, true)
                && $now->getTimestamp() >= $start
                && $now->getTimestamp() <= $end;

            $this->assertSame(
                $expected,
                Schedule::isOpenFor($days, $date, $now),
                "seed={$seed} i={$i} days=".json_encode($days)." date={$date->format('Y-m-d')} now={$now->toIso8601String()}"
            );
        }
    }
}
