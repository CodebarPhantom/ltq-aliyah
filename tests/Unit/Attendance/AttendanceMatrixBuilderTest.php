<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\AttendanceMatrixBuilder;
use App\Services\Attendance\AttendanceScheduleService as Schedule;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * Feature: 20261230-absen-halaqoh, Property 4: Total baris lengkap
 */
class AttendanceMatrixBuilderTest extends TestCase
{
    private function closesAt(): callable
    {
        return fn (CarbonImmutable $d) => $d->setTime(23, 59, 59);
    }

    private function dates(array $ymd): array
    {
        return array_map(fn ($s) => CarbonImmutable::parse($s, 'Asia/Jakarta'), $ymd);
    }

    public function test_cells_and_totals_for_concrete_case(): void
    {
        $dates = $this->dates(['2026-12-02', '2026-12-04', '2026-12-07', '2026-12-09']);
        $participants = [
            ['id' => 1, 'name' => 'Lama', 'joined' => '2020-01-01'],
            ['id' => 2, 'name' => 'Baru tengah bulan', 'joined' => '2026-12-05'],
        ];
        $records = [
            ['user_id' => 1, 'date' => '2026-12-02', 'status' => 'hadir', 'halaqoh_id' => 7],
            ['user_id' => 1, 'date' => '2026-12-04', 'status' => 'izin_kerja', 'halaqoh_id' => null],
            ['user_id' => 2, 'date' => '2026-12-07', 'status' => 'hadir', 'halaqoh_id' => 8],
        ];
        $now = CarbonImmutable::parse('2026-12-09 20:00', 'Asia/Jakarta'); // sesi 9 Des belum tutup

        $rows = (new AttendanceMatrixBuilder)->build($dates, $participants, $records, $now, $this->closesAt())['rows'];

        $this->assertSame(['2026-12-02' => 'H', '2026-12-04' => 'IK', '2026-12-07' => 'A', '2026-12-09' => 'belum'], $rows[0]['cells']);
        $this->assertSame(['H' => 1, 'S' => 0, 'IK' => 1, 'IL' => 0, 'A' => 1, 'counted' => 3, 'percent' => 33], $rows[0]['totals']);
        $this->assertSame([7 => 1], $rows[0]['per_halaqoh']);

        $this->assertSame(['2026-12-02' => '-', '2026-12-04' => '-', '2026-12-07' => 'H', '2026-12-09' => 'belum'], $rows[1]['cells']);
        $this->assertSame(1, $rows[1]['totals']['counted']);
        $this->assertSame(100, $rows[1]['totals']['percent']);
    }

    public function test_percent_zero_when_nothing_counted(): void
    {
        $rows = (new AttendanceMatrixBuilder)->build(
            $this->dates(['2027-01-04']),
            [['id' => 1, 'name' => 'X', 'joined' => '2020-01-01']],
            [],
            CarbonImmutable::parse('2027-01-04 10:00', 'Asia/Jakarta'),
            $this->closesAt()
        )['rows'];

        $this->assertSame(0, $rows[0]['totals']['counted']);
        $this->assertSame(0, $rows[0]['totals']['percent']);
    }

    public function test_property_row_totals_complete_random(): void
    {
        $seed = random_int(1, PHP_INT_MAX);
        mt_srand($seed);
        $statuses = ['hadir', 'sakit', 'izin_kerja', 'izin_lain'];
        $codeOf = ['hadir' => 'H', 'sakit' => 'S', 'izin_kerja' => 'IK', 'izin_lain' => 'IL'];

        for ($i = 0; $i < 200; $i++) {
            $days = array_values(array_filter(range(1, 7), fn () => mt_rand(0, 1) === 1)) ?: [1];
            $from = CarbonImmutable::parse('2026-01-01', 'Asia/Jakarta')->addDays(mt_rand(0, 400));
            $dates = Schedule::datesBetween($days, $from, $from->addDays(mt_rand(0, 70)));
            $now = $from->addDays(mt_rand(-5, 80))->addSeconds(mt_rand(0, 86399));

            $participants = [];
            $records = [];
            for ($p = 1; $p <= mt_rand(1, 6); $p++) {
                $joined = $from->addDays(mt_rand(-30, 60))->format('Y-m-d');
                $participants[] = ['id' => $p, 'name' => "P{$p}", 'joined' => $joined];
                foreach ($dates as $d) {
                    if (mt_rand(0, 2) > 0) {
                        $status = $statuses[mt_rand(0, 3)];
                        $records[] = ['user_id' => $p, 'date' => $d->format('Y-m-d'), 'status' => $status, 'halaqoh_id' => $status === 'hadir' ? mt_rand(1, 3) : null];
                    }
                }
            }

            $rows = (new AttendanceMatrixBuilder)->build($dates, $participants, $records, $now, $this->closesAt())['rows'];

            foreach ($rows as $idx => $row) {
                $p = $participants[$idx];
                $mine = array_filter($records, fn ($r) => $r['user_id'] === $p['id']);
                $expected = ['H' => 0, 'S' => 0, 'IK' => 0, 'IL' => 0, 'A' => 0];
                $countedDates = 0;
                foreach ($dates as $d) {
                    $key = $d->format('Y-m-d');
                    if ($key < $p['joined']) {
                        continue;
                    }
                    $rec = current(array_filter($mine, fn ($r) => $r['date'] === $key)) ?: null;
                    $closed = $now->greaterThan($d->setTime(23, 59, 59));
                    if ($rec) {
                        $expected[$codeOf[$rec['status']]]++;
                        $countedDates++;
                    } elseif ($closed) {
                        $expected['A']++;
                        $countedDates++;
                    }
                }

                $msg = "seed={$seed} i={$i} p={$p['id']}";
                $t = $row['totals'];
                $this->assertSame($expected, array_intersect_key($t, $expected), $msg);
                $this->assertSame($countedDates, $t['H'] + $t['S'] + $t['IK'] + $t['IL'] + $t['A'], $msg);
                $this->assertSame($countedDates, $t['counted'], $msg);
                $this->assertGreaterThanOrEqual(0, $t['percent'], $msg);
                $this->assertLessThanOrEqual(100, $t['percent'], $msg);
                $this->assertSame(array_sum($row['per_halaqoh']), $t['H'], $msg);
                $this->assertCount(count($dates), $row['cells'], $msg);
            }
        }
    }
}
