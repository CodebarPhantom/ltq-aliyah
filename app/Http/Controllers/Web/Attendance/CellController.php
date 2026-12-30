<?php

namespace App\Http\Controllers\Web\Attendance;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\MasterController;
use App\Models\User;
use App\Services\Attendance\AttendanceScheduleService;
use App\Services\Attendance\AttendanceService;
use App\Support\LocationScope;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Edit satu sel rekap (peserta × tanggal) oleh admin, tanpa reload halaman.
 */
class CellController extends MasterController
{
    public function __construct(private AttendanceService $attendance)
    {
        parent::__construct();
    }

    public function update(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-manage'), 403);

        $func = function () use ($request) {
            $validated = $request->validate([
                'location_id' => ['required', 'integer'],
                'user_id' => ['required', 'integer', 'exists:users,id'],
                'date' => ['required', 'date_format:Y-m-d'],
                'status' => ['nullable', Rule::enum(AttendanceStatus::class)],
                'halaqoh_id' => ['nullable', 'integer'],
            ], ['status.*' => 'Pilihan absen tidak valid.']);

            $locationId = (int) $validated['location_id'];
            LocationScope::assert(Auth::user(), $locationId);

            $record = $this->attendance->adminUpsert(
                Auth::user(),
                $locationId,
                User::findOrFail($validated['user_id']),
                CarbonImmutable::parse($validated['date'], AttendanceScheduleService::timezone()),
                isset($validated['status']) ? AttendanceStatus::from($validated['status']) : null,
                isset($validated['halaqoh_id']) ? (int) $validated['halaqoh_id'] : null,
            );
            $record?->load('halaqoh');

            $this->data = $record ? [
                'status' => $record->status->value,
                'code' => $record->status->code(),
                'halaqoh_id' => $record->halaqoh_id,
                'label' => AttendanceService::choiceLabel($record),
            ] : ['status' => null, 'code' => null, 'halaqoh_id' => null, 'label' => null];
            $this->messages = [$record ? 'Absen diperbarui.' : 'Absen dihapus.'];
        };

        return $this->callFunction($func);
    }
}
