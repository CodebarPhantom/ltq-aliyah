<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceSession;
use App\Models\LocationSchedule;
use App\Services\Attendance\AttendanceSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 6: Sesi hanya di hari jadwal
 */
class AttendanceSessionServiceTest extends TestCase
{
    use AttendanceFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAttendance();
    }

    protected function tearDown(): void
    {
        $this->tearDownAttendance();
        parent::tearDown();
    }

    public function test_creates_once_on_scheduled_day_and_rejects_other_days(): void
    {
        $location = $this->makeLocation();
        $service = app(AttendanceSessionService::class);

        $first = $service->findOrCreate($location->id, '2027-01-04'); // Senin
        $again = $service->findOrCreate($location->id, CarbonImmutable::parse('2027-01-04 21:00', 'Asia/Jakarta'));

        $this->assertSame($first->id, $again->id);
        $this->assertSame(1, AttendanceSession::count());

        $this->expectException(ValidationException::class);
        $service->findOrCreate($location->id, '2027-01-05'); // Selasa
    }

    public function test_property_sessions_only_on_scheduled_days(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);

        for ($i = 0; $i < 100; $i++) {
            $days = array_values(array_filter(range(1, 7), fn () => mt_rand(0, 1) === 1));
            $location = $this->makeLocation('Lokasi '.$i, $days);
            $service = app(AttendanceSessionService::class);
            $date = CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta')->addDays(mt_rand(0, 730));
            $scheduled = in_array((int) $date->format('N'), $days, true);
            $calls = mt_rand(1, 3);

            for ($c = 0; $c < $calls; $c++) {
                try {
                    $service->findOrCreate($location->id, $date);
                    $this->assertTrue($scheduled, "seed={$seed} i={$i} dibuat di hari non-jadwal");
                } catch (ValidationException) {
                    $this->assertFalse($scheduled, "seed={$seed} i={$i} ditolak di hari jadwal");
                }
            }

            $this->assertSame(
                $scheduled ? 1 : 0,
                AttendanceSession::where('location_id', $location->id)->count(),
                "seed={$seed} i={$i}"
            );
        }

        $this->assertGreaterThan(0, LocationSchedule::count());
    }
}
