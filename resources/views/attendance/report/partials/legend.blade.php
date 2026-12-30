<p class="text-2sm text-gray-600 att-legend">
    H = Hadir · S = Sakit · IK = Izin kerja · IL = Izin urusan lain · A = Alpa (tidak absen sampai 23.59) ·
    - = belum terdaftar · kosong = belum absen hari ini.
    @if ($report['view'] === 'halaqoh' && count($report['halaqohs']))
        <br>Kode halaqoh:
        @foreach ($report['halaqohs'] as $h)
            {{ $h['code'] }} = {{ $h['name'] }}{{ $h['is_active'] ? '' : ' (nonaktif)' }}{{ $loop->last ? '' : ' ·' }}
        @endforeach
    @endif
</p>
