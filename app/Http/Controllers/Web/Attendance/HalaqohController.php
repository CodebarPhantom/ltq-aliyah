<?php

namespace App\Http\Controllers\Web\Attendance;

use App\Http\Controllers\MasterController;
use App\Models\Halaqoh;
use App\Models\Location;
use App\Models\LocationSchedule;
use App\Support\LocationScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Master halaqoh dan jadwal per lokasi. Tambah/ubah lewat modal (JSON), tanpa hapus.
 */
class HalaqohController extends MasterController
{
    public const DAY_NAMES = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public function index(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-manage'), 403);

        $func = function () use ($request) {
            $locations = Location::whereIn('id', LocationScope::allowedIds(Auth::user()))->orderBy('name')->get(['id', 'name']);
            $location = $request->filled('location_id')
                ? $locations->firstWhere('id', $request->integer('location_id'))
                : $locations->first();

            if ($request->filled('location_id') && ! $location) {
                abort(403, 'Anda tidak memiliki akses ke lokasi ini.');
            }

            $this->data = [
                'pageTitle' => 'Halaqoh & Jadwal',
                'breadcrumbs' => ['Absensi', 'Halaqoh & Jadwal'],
                'locations' => $locations,
                'location' => $location,
                'halaqohs' => $location ? Halaqoh::where('location_id', $location->id)->ordered()->get() : collect(),
                'days' => $location ? LocationSchedule::where('location_id', $location->id)->pluck('day_of_week')->map(fn ($d) => (int) $d)->all() : [],
                'dayNames' => self::DAY_NAMES,
            ];
        };

        return $this->callFunction($func, view('attendance.halaqoh.index'));
    }

    public function store(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-manage'), 403);

        $func = function () use ($request) {
            $validated = $request->validate(['location_id' => ['required', 'integer', 'exists:locations,id']] + $this->rules(), $this->messagesFor());
            LocationScope::assert(Auth::user(), (int) $validated['location_id']);

            $this->data = Halaqoh::create($validated);
            $this->messages = ['Halaqoh berhasil ditambahkan.'];
        };

        return $this->callFunction($func);
    }

    public function update(Request $request, Halaqoh $halaqoh)
    {
        abort_unless(Auth::user()->can('attendance-manage'), 403);

        $func = function () use ($request, $halaqoh) {
            LocationScope::assert(Auth::user(), $halaqoh->location_id);
            $validated = $request->validate($this->rules(), $this->messagesFor());

            $halaqoh->update($validated);
            $this->data = $halaqoh->fresh();
            $this->messages = ['Halaqoh berhasil diperbarui.'];
        };

        return $this->callFunction($func);
    }

    public function updateSchedule(Request $request)
    {
        abort_unless(Auth::user()->can('attendance-manage'), 403);

        $func = function () use ($request) {
            $validated = $request->validate([
                'location_id' => ['required', 'integer', 'exists:locations,id'],
                'days' => ['present', 'array'],
                'days.*' => ['integer', 'between:1,7', 'distinct'],
            ], ['days.*' => 'Hari jadwal tidak valid.']);
            $locationId = (int) $validated['location_id'];
            LocationScope::assert(Auth::user(), $locationId);

            LocationSchedule::where('location_id', $locationId)->delete();
            foreach (array_unique(array_map('intval', $validated['days'])) as $day) {
                LocationSchedule::create(['location_id' => $locationId, 'day_of_week' => $day]);
            }

            $this->data = ['days' => LocationSchedule::where('location_id', $locationId)->orderBy('day_of_week')->pluck('day_of_week')];
            $this->messages = ['Jadwal berhasil disimpan.'];
        };

        return $this->callFunction($func);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'short_label' => ['nullable', 'string', 'max:10'],
            'sort_order' => ['required', 'integer', 'min:1', 'max:999'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    private function messagesFor(): array
    {
        return [
            'name.required' => 'Nama halaqoh wajib diisi.',
            'name.max' => 'Nama halaqoh maksimal 150 karakter.',
            'short_label.max' => 'Kode singkat maksimal 10 karakter.',
            'sort_order.*' => 'Urutan harus angka 1 sampai 999.',
        ];
    }
}
