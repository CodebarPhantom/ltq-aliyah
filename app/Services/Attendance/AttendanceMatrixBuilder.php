<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use Carbon\CarbonImmutable;

/**
 * Kalkulasi murni rekap peserta × tanggal. Tanpa DB, supaya mudah diuji.
 *
 * Aturan sel:
 * - tanggal sebelum peserta terdaftar (joined) → '-' (tidak dihitung)
 * - ada absensi → kode status (H/S/IK/IL)
 * - tidak ada absensi dan sesi sudah lewat batas → 'A' (alpa)
 * - tidak ada absensi dan sesi belum lewat batas → 'belum' (tidak dihitung)
 */
class AttendanceMatrixBuilder
{
    public const NOT_JOINED = '-';

    public const ALPA = 'A';

    public const PENDING = 'belum';

    /**
     * @param  CarbonImmutable[]  $dates  tanggal jadwal terurut
     * @param  array<int, array{id:int, name:string, joined:string}>  $participants
     * @param  array<int, array{user_id:int, date:string, status:string, halaqoh_id:?int}>  $records
     * @param  callable(CarbonImmutable):CarbonImmutable  $closesAt
     * @return array{rows: array<int, array>}
     */
    public function build(array $dates, array $participants, array $records, CarbonImmutable $now, callable $closesAt): array
    {
        $byUserDate = [];
        foreach ($records as $r) {
            $byUserDate[$r['user_id']][$r['date']] = $r;
        }

        $closed = [];
        foreach ($dates as $date) {
            $closed[$date->format('Y-m-d')] = $now->greaterThan($closesAt($date));
        }

        $rows = [];
        foreach ($participants as $p) {
            $totals = ['H' => 0, 'S' => 0, 'IK' => 0, 'IL' => 0, 'A' => 0];
            $cells = [];
            $halaqohCells = [];
            $perHalaqoh = [];

            foreach ($dates as $date) {
                $key = $date->format('Y-m-d');
                $halaqohCells[$key] = null;

                if ($key < $p['joined']) {
                    $cells[$key] = self::NOT_JOINED;

                    continue;
                }

                $record = $byUserDate[$p['id']][$key] ?? null;

                if ($record) {
                    $code = AttendanceStatus::from($record['status'])->code();
                    $cells[$key] = $code;
                    $totals[$code]++;
                    if ($code === 'H' && $record['halaqoh_id'] !== null) {
                        $halaqohCells[$key] = $record['halaqoh_id'];
                        $perHalaqoh[$record['halaqoh_id']] = ($perHalaqoh[$record['halaqoh_id']] ?? 0) + 1;
                    }
                } elseif ($closed[$key]) {
                    $cells[$key] = self::ALPA;
                    $totals['A']++;
                } else {
                    $cells[$key] = self::PENDING;
                }
            }

            $counted = array_sum($totals);
            $rows[] = [
                'id' => $p['id'],
                'name' => $p['name'],
                'cells' => $cells,
                'halaqoh' => $halaqohCells,
                'per_halaqoh' => $perHalaqoh,
                'totals' => $totals + [
                    'counted' => $counted,
                    'percent' => self::percent($totals['H'], $counted),
                ],
            ];
        }

        return ['rows' => $rows];
    }

    public static function percent(int $hadir, int $counted): int
    {
        return $counted > 0 ? (int) round($hadir / $counted * 100) : 0;
    }
}
