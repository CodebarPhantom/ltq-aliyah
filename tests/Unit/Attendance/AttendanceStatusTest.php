<?php

namespace Tests\Unit\Attendance;

use App\Enums\AttendanceStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceStatusTest extends TestCase
{
    public static function statuses(): array
    {
        return [
            'hadir' => [AttendanceStatus::Hadir, 'hadir', 'Hadir', 'H'],
            'sakit' => [AttendanceStatus::Sakit, 'sakit', 'Sakit', 'S'],
            'izin kerja' => [AttendanceStatus::IzinKerja, 'izin_kerja', 'Izin kerja', 'IK'],
            'izin lain' => [AttendanceStatus::IzinLain, 'izin_lain', 'Izin urusan lain', 'IL'],
        ];
    }

    #[DataProvider('statuses')]
    public function test_value_label_and_code(AttendanceStatus $status, string $value, string $label, string $code): void
    {
        $this->assertSame($value, $status->value);
        $this->assertSame($label, $status->label());
        $this->assertSame($code, $status->code());
        $this->assertSame($status, AttendanceStatus::from($value));
    }

    public function test_absences_follow_poll_order(): void
    {
        $this->assertSame(
            [AttendanceStatus::Sakit, AttendanceStatus::IzinKerja, AttendanceStatus::IzinLain],
            AttendanceStatus::absences()
        );
    }
}
