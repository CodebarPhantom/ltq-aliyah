<?php

namespace App\Enums;

enum AttendanceStatus: string
{
    case Hadir = 'hadir';
    case Sakit = 'sakit';
    case IzinKerja = 'izin_kerja';
    case IzinLain = 'izin_lain';

    public function label(): string
    {
        return match ($this) {
            self::Hadir => 'Hadir',
            self::Sakit => 'Sakit',
            self::IzinKerja => 'Izin kerja',
            self::IzinLain => 'Izin urusan lain',
        };
    }

    /** Kode singkat di sel rekap. */
    public function code(): string
    {
        return match ($this) {
            self::Hadir => 'H',
            self::Sakit => 'S',
            self::IzinKerja => 'IK',
            self::IzinLain => 'IL',
        };
    }

    /** Status selain hadir, dengan urutan tampil seperti polling WA. */
    public static function absences(): array
    {
        return [self::Sakit, self::IzinKerja, self::IzinLain];
    }
}
