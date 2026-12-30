<?php

namespace App\Services\Attendance;

use App\Models\AttendanceSession;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

class AttendanceSessionService
{
    public function __construct(private AttendanceScheduleService $schedule) {}

    /**
     * Ambil sesi lokasi+tanggal, buat jika belum ada. Aman untuk request bersamaan
     * karena unique (location_id, session_date) + createOrFirst.
     */
    public function findOrCreate(int $locationId, CarbonInterface|string $date): AttendanceSession
    {
        $date = AttendanceScheduleService::toDate($date);

        if (! $this->schedule->isScheduled($locationId, $date)) {
            throw ValidationException::withMessages(['date' => 'Tanggal tersebut bukan jadwal halaqoh.']);
        }

        return AttendanceSession::createOrFirst([
            'location_id' => $locationId,
            'session_date' => $date->format('Y-m-d'),
        ]);
    }

    public function find(int $locationId, CarbonInterface|string $date): ?AttendanceSession
    {
        return AttendanceSession::where('location_id', $locationId)
            ->whereDate('session_date', AttendanceScheduleService::toDate($date)->format('Y-m-d'))
            ->first();
    }
}
