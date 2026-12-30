<?php

namespace App\Exports;

use App\Models\Location;
use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class AttendanceReportExport implements FromView, ShouldAutoSize, WithTitle
{
    public function __construct(private Location $location, private array $report) {}

    public function view(): View
    {
        return view('exports.attendance-report', ['location' => $this->location, 'report' => $this->report]);
    }

    public function title(): string
    {
        return mb_substr('Absen '.$this->report['start'].' '.$this->report['end'], 0, 31);
    }
}
