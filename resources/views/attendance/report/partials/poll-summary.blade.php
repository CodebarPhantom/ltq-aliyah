{{-- Ringkasan satu tanggal seperti hasil polling WA. $summary dari AttendanceReportService. --}}
<table class="table table-border align-middle text-sm att-summary">
    <thead>
        <tr>
            <th colspan="3">Ringkasan {{ \Carbon\CarbonImmutable::parse($summary['date'])->locale('id')->translatedFormat('l, j F Y') }}</th>
        </tr>
        <tr>
            <th>Pilihan</th>
            <th class="text-center">Jumlah</th>
            <th>Nama</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($summary['groups'] as $g)
            <tr>
                <td>{{ $g['label'] }}</td>
                <td class="text-center">{{ $g['count'] }}</td>
                <td>{{ implode(', ', $g['names']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
