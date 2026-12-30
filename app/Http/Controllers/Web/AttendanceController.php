<?php

namespace App\Http\Controllers\Web;

use App\Enums\AttendanceStatus;
use App\Http\Controllers\MasterController;
use App\Models\Halaqoh;
use App\Services\Attendance\AttendanceRosterService;
use App\Services\Attendance\AttendanceScheduleService;
use App\Services\Attendance\AttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Halaman absen peserta: satu link tetap /absen, satu ketukan langsung tersimpan.
 */
class AttendanceController extends MasterController
{
    public function __construct(
        private AttendanceScheduleService $schedule,
        private AttendanceRosterService $roster,
        private AttendanceService $attendance,
    ) {
        parent::__construct();
    }

    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-submit'), 403);

        $func = function () use ($request) {
            $user = Auth::user();
            $today = $this->schedule->today();
            $locations = $this->roster->participantLocations($user)
                ->filter(fn ($loc) => $this->roster->isParticipant($user, $loc->id))
                ->values();
            $todayLocations = $locations->filter(fn ($loc) => $this->schedule->isScheduled($loc->id, $today))->values();

            $state = 'not_participant';
            $location = null;
            $nextDate = null;
            $halaqohs = collect();
            $current = null;

            if ($locations->isNotEmpty()) {
                $chosenId = $request->integer('location_id') ?: null;
                $location = $chosenId ? $todayLocations->firstWhere('id', $chosenId) : null;

                if ($todayLocations->isEmpty()) {
                    $state = 'no_session';
                    $location = $locations->first();
                    $nextDate = $locations
                        ->map(fn ($loc) => $this->schedule->nextScheduledDate($loc->id, $today))
                        ->filter()
                        ->sort()
                        ->first();
                } elseif (! $location && $todayLocations->count() > 1) {
                    $state = 'choose_location';
                } else {
                    $state = 'open';
                    $location ??= $todayLocations->first();
                    $halaqohs = Halaqoh::where('location_id', $location->id)->active()->ordered()->get(['id', 'name']);
                    $current = $this->attendance->currentFor($user, $location->id);
                }
            }

            $this->data = [
                'pageTitle' => 'Absen Halaqoh',
                'state' => $state,
                'userName' => $user->name,
                'location' => $location,
                'todayLocations' => $todayLocations,
                'dateLabel' => $today->locale('id')->translatedFormat('l, j F Y'),
                'nextDateLabel' => $nextDate?->locale('id')->translatedFormat('l, j F Y'),
                'halaqohs' => $halaqohs,
                'absences' => collect(AttendanceStatus::absences())->map(fn ($s) => ['value' => $s->value, 'label' => $s->label()]),
                'current' => $current ? [
                    'status' => $current->status->value,
                    'halaqoh_id' => $current->halaqoh_id,
                    'label' => AttendanceService::choiceLabel($current),
                ] : null,
            ];
        };

        return $this->callFunction($func, view('attendance.absen'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-submit'), 403);

        $func = function () use ($request) {
            $validated = $request->validate([
                'location_id' => ['required', 'integer'],
                'status' => ['required', Rule::enum(AttendanceStatus::class)],
                'halaqoh_id' => ['nullable', 'integer'],
            ], [
                'status.*' => 'Pilihan absen tidak valid.',
            ]);

            $record = $this->attendance->submit(
                Auth::user(),
                (int) $validated['location_id'],
                AttendanceStatus::from($validated['status']),
                isset($validated['halaqoh_id']) ? (int) $validated['halaqoh_id'] : null,
            );
            $record->load('halaqoh');

            $this->data = [
                'status' => $record->status->value,
                'halaqoh_id' => $record->halaqoh_id,
                'label' => AttendanceService::choiceLabel($record),
                'date_label' => $this->schedule->today()->locale('id')->translatedFormat('l, j F Y'),
            ];
            $this->messages = ['Absen tercatat.'];
        };

        return $this->callFunction($func);
    }
}
