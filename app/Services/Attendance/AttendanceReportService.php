<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Halaqoh;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Satu rekap untuk rentang tanggal bebas: per tanggal (≤ 62 hari) atau per bulan.
 * Selalu dihitung per tanggal dulu, lalu diagregasi, sehingga angka per bulan
 * selalu sama dengan jumlah per tanggal.
 */
class AttendanceReportService
{
    public const MODE_PER_DATE = 'per_date';

    public const MODE_PER_MONTH = 'per_month';

    public function __construct(
        private AttendanceScheduleService $schedule,
        private AttendanceRosterService $roster,
        private AttendanceMatrixBuilder $builder,
    ) {}

    public function report(int $locationId, CarbonImmutable $start, CarbonImmutable $end, string $view = 'status'): array
    {
        $start = AttendanceScheduleService::toDate($start);
        $end = AttendanceScheduleService::toDate($end);
        $today = $this->schedule->today();
        $cappedEnd = $end->greaterThan($today) ? $today : $end;
        $rangeDays = (int) $start->diffInDays($end) + 1;

        $dates = $this->schedule->scheduledDatesBetween($locationId, $start, $end);
        $participants = $this->roster->participants($locationId)
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'joined' => $u->created_at
                    ? $u->created_at->copy()->setTimezone(AttendanceScheduleService::timezone())->format('Y-m-d')
                    : '1970-01-01',
            ])
            ->all();

        $records = $this->records($locationId, $start, $cappedEnd);
        $matrix = $this->builder->build(
            $dates,
            $participants,
            $records,
            $this->schedule->now(),
            fn (CarbonImmutable $d) => AttendanceScheduleService::closesAt($d)
        );

        $usedHalaqohIds = collect($records)->pluck('halaqoh_id')->filter()->unique()->all();
        $halaqohs = Halaqoh::where('location_id', $locationId)
            ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $usedHalaqohIds))
            ->ordered()
            ->get()
            ->map(fn (Halaqoh $h) => ['id' => $h->id, 'name' => $h->name, 'code' => $h->short_code, 'is_active' => $h->is_active])
            ->values()
            ->all();

        $mode = $rangeDays <= (int) config('attendance.per_date_max_days', 62) ? self::MODE_PER_DATE : self::MODE_PER_MONTH;

        return [
            'mode' => $mode,
            'view' => $view === 'halaqoh' ? 'halaqoh' : 'status',
            'start' => $start->format('Y-m-d'),
            'end' => $end->format('Y-m-d'),
            'dates' => array_map(fn (CarbonImmutable $d) => [
                'date' => $d->format('Y-m-d'),
                'day' => $d->format('j'),
                'weekday' => $d->locale('id')->translatedFormat('D'),
                'month' => $d->locale('id')->translatedFormat('M'),
            ], $dates),
            'months' => $mode === self::MODE_PER_MONTH ? $this->months($start, $cappedEnd) : [],
            'rows' => $mode === self::MODE_PER_MONTH ? $this->aggregateMonths($matrix['rows'], $this->months($start, $cappedEnd)) : $matrix['rows'],
            'halaqohs' => $halaqohs,
            'summary' => $start->equalTo($end) && $this->schedule->isScheduled($locationId, $start)
                ? $this->summary($start, $participants, $records, $halaqohs, $matrix['rows'])
                : null,
        ];
    }

    /** @return array<int, array{user_id:int, date:string, status:string, halaqoh_id:?int}> */
    private function records(int $locationId, CarbonImmutable $start, CarbonImmutable $end): array
    {
        if ($start->greaterThan($end)) {
            return [];
        }

        return Attendance::query()
            ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendances.attendance_session_id')
            ->where('attendance_sessions.location_id', $locationId)
            ->whereBetween('attendance_sessions.session_date', [$start->format('Y-m-d'), $end->format('Y-m-d')])
            ->get(['attendances.user_id', 'attendance_sessions.session_date', 'attendances.status', 'attendances.halaqoh_id'])
            ->map(fn ($r) => [
                'user_id' => (int) $r->user_id,
                'date' => substr((string) $r->getRawOriginal('session_date'), 0, 10),
                'status' => $r->status instanceof AttendanceStatus ? $r->status->value : (string) $r->status,
                'halaqoh_id' => $r->halaqoh_id !== null ? (int) $r->halaqoh_id : null,
            ])
            ->all();
    }

    /** @return array<int, array{key:string, label:string}> */
    private function months(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $months = [];
        for ($m = $start->startOfMonth(); $m->lessThanOrEqualTo($end); $m = $m->addMonth()) {
            $months[] = ['key' => $m->format('Y-m'), 'label' => $m->locale('id')->translatedFormat('M Y')];
        }

        return $months;
    }

    private function aggregateMonths(array $rows, array $months): array
    {
        return array_map(function (array $row) use ($months) {
            $perMonth = array_fill_keys(array_column($months, 'key'), 0);
            foreach ($row['cells'] as $date => $code) {
                $key = substr($date, 0, 7);
                if ($code === 'H' && array_key_exists($key, $perMonth)) {
                    $perMonth[$key]++;
                }
            }

            return [
                'id' => $row['id'],
                'name' => $row['name'],
                'months' => $perMonth,
                'per_halaqoh' => $row['per_halaqoh'],
                'totals' => $row['totals'],
            ];
        }, $rows);
    }

    /** Ringkasan satu tanggal seperti hasil polling WA. */
    private function summary(CarbonImmutable $date, array $participants, array $records, array $halaqohs, array $rows): array
    {
        $key = $date->format('Y-m-d');
        $names = array_column($participants, 'name', 'id');
        $groups = [];

        foreach ($halaqohs as $h) {
            $groups[] = ['label' => $h['name'], 'kind' => 'hadir', 'names' => []];
        }
        $halaqohIndex = array_flip(array_column($halaqohs, 'id'));
        foreach (AttendanceStatus::absences() as $status) {
            $groups[] = ['label' => $status->label(), 'kind' => $status->value, 'names' => []];
        }
        $absenceIndex = array_flip(array_map(fn ($s) => $s->value, AttendanceStatus::absences()));

        foreach ($records as $r) {
            if ($r['date'] !== $key || ! isset($names[$r['user_id']])) {
                continue;
            }
            if ($r['status'] === AttendanceStatus::Hadir->value && isset($halaqohIndex[$r['halaqoh_id']])) {
                $groups[$halaqohIndex[$r['halaqoh_id']]]['names'][] = $names[$r['user_id']];
            } elseif (isset($absenceIndex[$r['status']])) {
                $groups[count($halaqohs) + $absenceIndex[$r['status']]]['names'][] = $names[$r['user_id']];
            }
        }

        $closed = $this->schedule->now()->greaterThan(AttendanceScheduleService::closesAt($date));
        $missing = [];
        foreach ($rows as $row) {
            if (in_array($row['cells'][$key] ?? null, [AttendanceMatrixBuilder::ALPA, AttendanceMatrixBuilder::PENDING], true)) {
                $missing[] = $row['name'];
            }
        }
        $groups[] = ['label' => $closed ? 'Alpa' : 'Belum absen', 'kind' => $closed ? 'alpa' : 'belum', 'names' => $missing];

        foreach ($groups as &$g) {
            sort($g['names'], SORT_NATURAL | SORT_FLAG_CASE);
            $g['count'] = count($g['names']);
        }

        return ['date' => $key, 'closed' => $closed, 'groups' => $groups];
    }
}
