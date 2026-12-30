<?php

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\Halaqoh;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function __construct(
        private AttendanceScheduleService $schedule,
        private AttendanceSessionService $sessions,
        private AttendanceRosterService $roster,
    ) {}

    /**
     * Absen oleh peserta untuk sesi hari ini. Menyimpan atau mengganti satu-satunya
     * absensi peserta di sesi itu.
     */
    public function submit(User $peserta, int $locationId, AttendanceStatus $status, ?int $halaqohId): Attendance
    {
        if (! $this->roster->isParticipant($peserta, $locationId)) {
            abort(403, 'Anda tidak terdaftar sebagai peserta di lokasi ini.');
        }

        $today = $this->schedule->today();

        if (! $this->schedule->isScheduled($locationId, $today)) {
            throw ValidationException::withMessages(['date' => 'Hari ini tidak ada halaqoh.']);
        }

        if (! $this->schedule->isOpen($locationId, $today)) {
            throw ValidationException::withMessages(['date' => 'Absen hari ini sudah ditutup.']);
        }

        $halaqohId = $this->validateChoice($locationId, $status, $halaqohId, allowInactive: false);
        $session = $this->sessions->findOrCreate($locationId, $today);

        return Attendance::updateOrCreate(
            ['attendance_session_id' => $session->id, 'user_id' => $peserta->id],
            [
                'status' => $status,
                'halaqoh_id' => $halaqohId,
                'recorded_by' => $peserta->id,
                'source' => Attendance::SOURCE_SELF,
            ]
        );
    }

    /**
     * Isi/ubah/hapus absensi oleh admin untuk tanggal jadwal mana pun yang sudah lewat atau hari ini.
     * status null = hapus absensi (kembali dihitung Alpa/Belum absen). Halaqoh nonaktif boleh.
     */
    public function adminUpsert(User $admin, int $locationId, User $peserta, CarbonImmutable $date, ?AttendanceStatus $status, ?int $halaqohId): ?Attendance
    {
        $date = AttendanceScheduleService::toDate($date);

        if ($date->greaterThan($this->schedule->today())) {
            throw ValidationException::withMessages(['date' => 'Tanggal belum terjadi.']);
        }

        if (! $this->schedule->isScheduled($locationId, $date)) {
            throw ValidationException::withMessages(['date' => 'Tanggal tersebut bukan jadwal halaqoh.']);
        }

        if (! $this->roster->isParticipant($peserta, $locationId)) {
            throw ValidationException::withMessages(['user_id' => 'User tersebut bukan peserta di lokasi ini.']);
        }

        if ($status === null) {
            $session = $this->sessions->find($locationId, $date);
            if ($session) {
                Attendance::where('attendance_session_id', $session->id)->where('user_id', $peserta->id)->delete();
            }

            return null;
        }

        $halaqohId = $this->validateChoice($locationId, $status, $halaqohId, allowInactive: true);
        $session = $this->sessions->findOrCreate($locationId, $date);

        return Attendance::updateOrCreate(
            ['attendance_session_id' => $session->id, 'user_id' => $peserta->id],
            [
                'status' => $status,
                'halaqoh_id' => $halaqohId,
                'recorded_by' => $admin->id,
                'source' => Attendance::SOURCE_ADMIN,
            ]
        );
    }

    /**
     * hadir ⇔ halaqoh_id terisi dan milik lokasi; selain hadir halaqoh_id harus kosong.
     */
    public function validateChoice(int $locationId, AttendanceStatus $status, ?int $halaqohId, bool $allowInactive): ?int
    {
        $invalid = fn () => ValidationException::withMessages(['status' => 'Pilihan absen tidak valid.']);

        if ($status !== AttendanceStatus::Hadir) {
            if ($halaqohId !== null) {
                throw $invalid();
            }

            return null;
        }

        if ($halaqohId === null) {
            throw $invalid();
        }

        $halaqoh = Halaqoh::where('id', $halaqohId)->where('location_id', $locationId)->first();

        if (! $halaqoh || (! $allowInactive && ! $halaqoh->is_active)) {
            throw $invalid();
        }

        return $halaqoh->id;
    }

    public function currentFor(User $peserta, int $locationId): ?Attendance
    {
        $session = $this->sessions->find($locationId, $this->schedule->today());

        return $session
            ? Attendance::with('halaqoh')->where('attendance_session_id', $session->id)->where('user_id', $peserta->id)->first()
            : null;
    }

    public static function choiceLabel(Attendance $attendance): string
    {
        return $attendance->status === AttendanceStatus::Hadir
            ? ($attendance->halaqoh?->name ?? 'Hadir')
            : $attendance->status->label();
    }
}
