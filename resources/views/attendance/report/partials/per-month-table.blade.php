{{-- Tabel peserta × bulan (jumlah hadir per bulan). Dipakai di layar dan di export Excel. --}}
@php($byHalaqoh = $report['view'] === 'halaqoh')
<table class="table table-border align-middle text-sm att-matrix">
    <thead>
        <tr>
            <th class="att-name">Nama</th>
            @if ($byHalaqoh)
                @foreach ($report['halaqohs'] as $h)
                    <th class="text-center" title="{{ $h['name'] }}">{{ $h['code'] }}</th>
                @endforeach
            @else
                @foreach ($report['months'] as $m)
                    <th class="text-center">{{ $m['label'] }}</th>
                @endforeach
            @endif
            <th class="text-center att-total">H</th>
            <th class="text-center att-total">S</th>
            <th class="text-center att-total">IK</th>
            <th class="text-center att-total">IL</th>
            <th class="text-center att-total">A</th>
            <th class="text-center att-total">%</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr>
                <td class="att-name">{{ $row['name'] }}</td>
                @if ($byHalaqoh)
                    @foreach ($report['halaqohs'] as $h)
                        <td class="text-center">{{ $row['per_halaqoh'][$h['id']] ?? 0 }}</td>
                    @endforeach
                @else
                    @foreach ($report['months'] as $m)
                        <td class="text-center">{{ $row['months'][$m['key']] }}</td>
                    @endforeach
                @endif
                @foreach (['H', 'S', 'IK', 'IL', 'A', 'percent'] as $k)
                    <td class="text-center att-total">{{ $row['totals'][$k] }}</td>
                @endforeach
            </tr>
        @empty
            <tr>
                <td colspan="{{ ($byHalaqoh ? count($report['halaqohs']) : count($report['months'])) + 7 }}" class="text-center">Belum ada peserta di lokasi ini.</td>
            </tr>
        @endforelse
    </tbody>
</table>
