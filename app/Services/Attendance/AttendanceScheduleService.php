<?php

namespace App\Services\Attendance;

use App\Models\LocationSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Semua aturan waktu absensi. "Hari ini" dan batas absen selalu dihitung di
 * zona config('attendance.timezone'), terlepas dari APP_TIMEZONE server.
 */
class AttendanceScheduleService
{
    /** @var array<int, int[]> cache hari jadwal per lokasi dalam satu request */
    private array $daysCache = [];

    public static function timezone(): string
    {
        return config('attendance.timezone', 'Asia/Jakarta');
    }

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone());
    }

    public function today(): CarbonImmutable
    {
        return $this->now()->startOfDay();
    }

    /** Ubah tanggal apa pun (string/Carbon) menjadi awal hari di zona absensi. */
    public static function toDate(CarbonInterface|string $date): CarbonImmutable
    {
        if ($date instanceof CarbonInterface) {
            return CarbonImmutable::parse($date->format('Y-m-d'), self::timezone())->startOfDay();
        }

        return CarbonImmutable::parse($date, self::timezone())->startOfDay();
    }

    /** @return int[] ISO day of week (1 = Senin .. 7 = Minggu) */
    public function scheduledDays(int $locationId): array
    {
        return $this->daysCache[$locationId] ??= LocationSchedule::where('location_id', $locationId)
            ->orderBy('day_of_week')
            ->pluck('day_of_week')
            ->map(fn ($d) => (int) $d)
            ->all();
    }

    public function forgetCache(): void
    {
        $this->daysCache = [];
    }

    public function isScheduled(int $locationId, CarbonInterface|string $date): bool
    {
        return self::isScheduledDay($this->scheduledDays($locationId), $date);
    }

    /** @return CarbonImmutable[] tanggal jadwal dalam rentang inklusif, dipotong sampai hari ini */
    public function scheduledDatesBetween(int $locationId, CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        return self::datesBetween($this->scheduledDays($locationId), $from, $to, $this->today());
    }

    public static function closesAt(CarbonInterface|string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(
            self::toDate($date)->format('Y-m-d').' '.config('attendance.close_time', '23:59:59'),
            self::timezone()
        );
    }

    public function isOpen(int $locationId, CarbonInterface|string $date, ?CarbonInterface $now = null): bool
    {
        return self::isOpenFor($this->scheduledDays($locationId), $date, $now ?? $this->now());
    }

    public function nextScheduledDate(int $locationId, CarbonInterface|string $after): ?CarbonImmutable
    {
        $days = $this->scheduledDays($locationId);
        $date = self::toDate($after);

        for ($i = 1; $i <= 7; $i++) {
            $candidate = $date->addDays($i);
            if (in_array($candidate->isoWeekday(), $days, true)) {
                return $candidate;
            }
        }

        return null;
    }

    // ---- Aturan murni (tanpa DB), dipakai juga oleh test property ----

    public static function isScheduledDay(array $days, CarbonInterface|string $date): bool
    {
        return in_array(self::toDate($date)->isoWeekday(), $days, true);
    }

    /**
     * Jendela absen peserta: hari jadwal, tanggalnya hari ini (WIB), dan belum lewat batas.
     */
    public static function isOpenFor(array $days, CarbonInterface|string $date, CarbonInterface $now): bool
    {
        $date = self::toDate($date);
        $nowLocal = CarbonImmutable::instance($now)->setTimezone(self::timezone());

        return self::isScheduledDay($days, $date)
            && $nowLocal->format('Y-m-d') === $date->format('Y-m-d')
            && $nowLocal->lessThanOrEqualTo(self::closesAt($date));
    }

    /** @return CarbonImmutable[] */
    public static function datesBetween(array $days, CarbonInterface|string $from, CarbonInterface|string $to, ?CarbonInterface $cap = null): array
    {
        $from = self::toDate($from);
        $to = self::toDate($to);
        if ($cap !== null && $to->greaterThan(self::toDate($cap))) {
            $to = self::toDate($cap);
        }

        $dates = [];
        for ($d = $from; $d->lessThanOrEqualTo($to); $d = $d->addDay()) {
            if (in_array($d->isoWeekday(), $days, true)) {
                $dates[] = $d;
            }
        }

        return $dates;
    }
}
