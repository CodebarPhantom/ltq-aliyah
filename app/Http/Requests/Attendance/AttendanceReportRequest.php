<?php

namespace App\Http\Requests\Attendance;

use App\Services\Attendance\AttendanceScheduleService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Filter rekap: lokasi, rentang tanggal bebas, dan tampilan. Default bulan berjalan.
 */
class AttendanceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('attendance-report');
    }

    protected function prepareForValidation(): void
    {
        $today = CarbonImmutable::now(AttendanceScheduleService::timezone());

        $this->merge([
            'start_date' => $this->input('start_date') ?: $today->startOfMonth()->format('Y-m-d'),
            'end_date' => $this->input('end_date') ?: $today->endOfMonth()->format('Y-m-d'),
            'view' => in_array($this->input('view'), ['status', 'halaqoh'], true) ? $this->input('view') : 'status',
        ]);
    }

    public function rules(): array
    {
        return [
            'location_id' => ['nullable', 'integer'],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'view' => ['required', 'in:status,halaqoh'],
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.date_format' => 'Format tanggal mulai harus YYYY-MM-DD.',
            'end_date.date_format' => 'Format tanggal selesai harus YYYY-MM-DD.',
            'end_date.after_or_equal' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $days = $this->startDate()->diffInDays($this->endDate()) + 1;
                $max = (int) config('attendance.max_range_days', 366);
                if ($days > $max) {
                    $validator->errors()->add('end_date', "Rentang tanggal maksimal {$max} hari.");
                }
            },
        ];
    }

    public function startDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('start_date'), AttendanceScheduleService::timezone())->startOfDay();
    }

    public function endDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->input('end_date'), AttendanceScheduleService::timezone())->startOfDay();
    }
}
