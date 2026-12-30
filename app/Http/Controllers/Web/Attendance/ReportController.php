<?php

namespace App\Http\Controllers\Web\Attendance;

use App\Enums\AttendanceStatus;
use App\Exports\AttendanceReportExport;
use App\Http\Controllers\MasterController;
use App\Http\Requests\Attendance\AttendanceReportRequest;
use App\Models\Location;
use App\Services\Attendance\AttendanceReportService;
use App\Support\LocationScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Satu halaman rekap untuk rentang tanggal bebas, plus export Excel dengan isi yang sama.
 */
class ReportController extends MasterController
{
    public function __construct(private AttendanceReportService $reports)
    {
        parent::__construct();
    }

    public function index(AttendanceReportRequest $request)
    {
        $func = function () use ($request) {
            [$locations, $location] = $this->resolveLocation($request);

            $this->data = [
                'pageTitle' => 'Rekap Absen',
                'breadcrumbs' => ['Absensi', 'Rekap Absen'],
                'locations' => $locations,
                'location' => $location,
                'filters' => $request->only(['start_date', 'end_date', 'view']),
                'report' => $location ? $this->reports->report($location->id, $request->startDate(), $request->endDate(), $request->input('view')) : null,
                'canEdit' => Auth::user()->can('attendance-manage'),
                'statusOptions' => collect(AttendanceStatus::absences())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label(), 'code' => $s->code()])->values(),
            ];
        };

        return $this->callFunction($func, view('attendance.report.index'));
    }

    public function export(AttendanceReportRequest $request)
    {
        [, $location] = $this->resolveLocation($request);
        abort_unless($location, 404);

        $report = $this->reports->report($location->id, $request->startDate(), $request->endDate(), $request->input('view'));
        $filename = sprintf('absen-%s-%s_%s.xlsx', Str::slug($location->name), $report['start'], $report['end']);

        return Excel::download(new AttendanceReportExport($location, $report), $filename);
    }

    /** @return array{0: Collection, 1: ?Location} */
    private function resolveLocation(AttendanceReportRequest $request): array
    {
        $locations = Location::whereIn('id', LocationScope::allowedIds(Auth::user()))->orderBy('name')->get(['id', 'name']);

        if ($request->filled('location_id')) {
            LocationScope::assert(Auth::user(), $request->integer('location_id'));

            return [$locations, $locations->firstWhere('id', $request->integer('location_id'))];
        }

        return [$locations, $locations->first()];
    }
}
