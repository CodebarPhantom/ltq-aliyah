<?php

namespace Tests\Feature\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceSession;
use App\Services\Attendance\AttendanceReportService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Attendance\Concerns\AttendanceFixtures;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 5: Per bulan = jumlah per tanggal
 */
class AttendanceReportServiceTest extends TestCase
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

    private function service(): AttendanceReportService
    {
        return app(AttendanceReportService::class);
    }

    private function d(string $ymd): CarbonImmutable
    {
        return CarbonImmutable::parse($ymd, 'Asia/Jakarta');
    }

    public function test_scheduled_date_without_session_counts_as_alpa_and_creates_no_session(): void
    {
        $this->travelToWib('2026-12-10 08:00');
        $location = $this->makeLocation();
        $peserta = $this->makePeserta($location);

        $report = $this->service()->report($location->id, $this->d('2026-12-01'), $this->d('2026-12-31'));

        $this->assertSame('per_date', $report['mode']);
        // Jadwal s.d. hari ini: 2, 4, 7, 9 (10 Des = Kamis)
        $this->assertSame(['2026-12-02', '2026-12-04', '2026-12-07', '2026-12-09'], array_column($report['dates'], 'date'));
        $this->assertSame(4, $report['rows'][0]['totals']['A']);
        $this->assertSame($peserta->id, $report['rows'][0]['id']);
        $this->assertSame(0, AttendanceSession::count());
    }

    public function test_single_date_summary_shows_belum_absen_then_alpa(): void
    {
        $location = $this->makeLocation();
        $halaqoh = $this->makeHalaqoh($location, 'Tahsin Ustadz A');
        $a = $this->makePeserta($location, 'Ibu Hadir');
        $this->makePeserta($location, 'Bapak Belum');

        $this->travelToWib('2027-01-04 19:00');
        $this->actingAs($a)->postJson('/absen', ['location_id' => $location->id, 'status' => 'hadir', 'halaqoh_id' => $halaqoh->id])->assertOk();

        $summary = $this->service()->report($location->id, $this->d('2027-01-04'), $this->d('2027-01-04'))['summary'];
        $groups = collect($summary['groups'])->keyBy('label');
        $this->assertSame(['Ibu Hadir'], $groups['Tahsin Ustadz A']['names']);
        $this->assertSame(['Bapak Belum'], $groups['Belum absen']['names']);
        $this->assertFalse($summary['closed']);

        $this->travelToWib('2027-01-05 00:00:01');
        $summary = $this->service()->report($location->id, $this->d('2027-01-04'), $this->d('2027-01-04'))['summary'];
        $this->assertSame(['Bapak Belum'], collect($summary['groups'])->firstWhere('label', 'Alpa')['names']);

        $this->assertNull($this->service()->report($location->id, $this->d('2027-01-05'), $this->d('2027-01-05'))['summary']);
    }

    public function test_long_range_uses_per_month_mode(): void
    {
        $this->travelToWib('2026-12-30 08:00');
        $location = $this->makeLocation();
        $this->makePeserta($location);

        $report = $this->service()->report($location->id, $this->d('2026-01-01'), $this->d('2026-12-31'));
        $this->assertSame('per_month', $report['mode']);
        $this->assertCount(12, $report['months']);
        $this->assertCount(12, $report['rows'][0]['months']);
    }

    public function test_inactive_halaqoh_used_in_range_still_listed(): void
    {
        $this->travelToWib('2027-01-04 19:00');
        $location = $this->makeLocation();
        $old = $this->makeHalaqoh($location, 'Halaqoh lama');
        $peserta = $this->makePeserta($location);
        $this->actingAs($peserta)->postJson('/absen', ['location_id' => $location->id, 'status' => 'hadir', 'halaqoh_id' => $old->id])->assertOk();
        $old->update(['is_active' => false]);
        $this->makeHalaqoh($location, 'Halaqoh nonaktif tak terpakai', false);

        $names = array_column($this->service()->report($location->id, $this->d('2027-01-01'), $this->d('2027-01-31'))['halaqohs'], 'name');
        $this->assertContains('Halaqoh lama', $names);
        $this->assertNotContains('Halaqoh nonaktif tak terpakai', $names);
    }

    public function test_property_per_month_equals_sum_of_per_date(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $statuses = AttendanceStatus::cases();

        for ($run = 0; $run < 20; $run++) {
            Attendance::query()->delete();
            AttendanceSession::query()->delete();

            $this->travelToWib('2026-12-30 21:00');
            $location = $this->makeLocation("Lokasi {$run}", [1, 3, 5]);
            $halaqohs = [$this->makeHalaqoh($location, "H{$run}a"), $this->makeHalaqoh($location, "H{$run}b")];
            $peserta = [];
            for ($p = 0; $p < mt_rand(1, 4); $p++) {
                $peserta[] = $this->makeUser([$location->id], 'Peserta', true, [], "P{$run}-{$p}", '2026-0'.mt_rand(1, 9).'-15 10:00:00');
            }

            $start = $this->d('2026-01-01')->addDays(mt_rand(0, 200));
            $end = $start->addDays(mt_rand(63, 330));

            // Absensi acak langsung di DB (sesi sebagian, tidak semua tanggal punya sesi)
            for ($day = $start; $day->lessThanOrEqualTo($this->d('2026-12-30')) && $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
                if (! in_array($day->dayOfWeekIso, [1, 3, 5], true) || mt_rand(0, 3) === 0) {
                    continue;
                }
                $session = AttendanceSession::create(['location_id' => $location->id, 'session_date' => $day->format('Y-m-d')]);
                foreach ($peserta as $u) {
                    if (mt_rand(0, 2) === 0) {
                        continue;
                    }
                    $status = $statuses[mt_rand(0, 3)];
                    Attendance::create([
                        'attendance_session_id' => $session->id,
                        'user_id' => $u->id,
                        'status' => $status,
                        'halaqoh_id' => $status === AttendanceStatus::Hadir ? $halaqohs[mt_rand(0, 1)]->id : null,
                        'source' => Attendance::SOURCE_ADMIN,
                        'recorded_by' => $u->id,
                    ]);
                }
            }

            $perMonth = $this->service()->report($location->id, $start, $end);
            $this->assertSame('per_month', $perMonth['mode'], "seed={$seed} run={$run}");

            // Bandingkan dengan agregasi laporan per tanggal per bulan kalender
            $expected = [];
            $expectedTotals = [];
            foreach ($perMonth['months'] as $m) {
                $mStart = $this->d($m['key'].'-01');
                $mStart = $mStart->lessThan($start) ? $start : $mStart;
                $mEnd = $this->d($m['key'].'-01')->endOfMonth()->startOfDay();
                $mEnd = $mEnd->greaterThan($end) ? $end : $mEnd;
                $daily = $this->service()->report($location->id, $mStart, $mEnd);
                $this->assertSame('per_date', $daily['mode']);
                foreach ($daily['rows'] as $row) {
                    $expected[$row['id']][$m['key']] = $row['totals']['H'];
                    foreach (['H', 'S', 'IK', 'IL', 'A', 'counted'] as $k) {
                        $expectedTotals[$row['id']][$k] = ($expectedTotals[$row['id']][$k] ?? 0) + $row['totals'][$k];
                    }
                }
            }

            foreach ($perMonth['rows'] as $row) {
                $msg = "seed={$seed} run={$run} user={$row['id']}";
                $this->assertSame($expected[$row['id']], $row['months'], $msg);
                foreach (['H', 'S', 'IK', 'IL', 'A', 'counted'] as $k) {
                    $this->assertSame($expectedTotals[$row['id']][$k], $row['totals'][$k], "{$msg} k={$k}");
                }
            }
        }
    }
}
