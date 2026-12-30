{{-- Export Excel: isi sama persis dengan yang tampil di layar (partial yang sama). --}}
<table>
    <tr><td><strong>Rekap Absen {{ $location->name }}</strong></td></tr>
    <tr><td>{{ $report['start'] }} s.d. {{ $report['end'] }} · Tampilan: {{ $report['view'] === 'halaqoh' ? 'Per halaqoh' : 'Status' }}</td></tr>
    <tr><td></td></tr>
</table>
@if ($report['summary'])
    @include('attendance.report.partials.poll-summary', ['summary' => $report['summary']])
    <table><tr><td></td></tr></table>
@endif
@if ($report['mode'] === 'per_date')
    @include('attendance.report.partials.per-date-table', ['report' => $report, 'editable' => false])
@else
    @include('attendance.report.partials.per-month-table', ['report' => $report])
@endif
<table>
    <tr><td></td></tr>
    <tr><td>H = Hadir, S = Sakit, IK = Izin kerja, IL = Izin urusan lain, A = Alpa, - = belum terdaftar</td></tr>
</table>
