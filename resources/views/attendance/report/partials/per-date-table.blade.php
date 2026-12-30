{{--
    Tabel peserta × tanggal. Dipakai di layar dan di export Excel.
    $report, $editable (bool)
--}}
@php
    $byHalaqoh = $report['view'] === 'halaqoh';
    $codes = collect($report['halaqohs'])->pluck('code', 'id');
@endphp
<table class="table table-border align-middle text-sm att-matrix" id="att-matrix">
    <thead>
        <tr>
            <th class="att-name">Nama</th>
            @foreach ($report['dates'] as $d)
                <th class="text-center att-date" title="{{ $d['date'] }}">{{ $d['weekday'] }}<br>{{ $d['day'] }} {{ $d['month'] }}</th>
            @endforeach
            @if ($byHalaqoh)
                @foreach ($report['halaqohs'] as $h)
                    <th class="text-center att-total" title="{{ $h['name'] }}">{{ $h['code'] }}</th>
                @endforeach
                <th class="text-center att-total">Total H</th>
            @else
                <th class="text-center att-total">H</th>
                <th class="text-center att-total">S</th>
                <th class="text-center att-total">IK</th>
                <th class="text-center att-total">IL</th>
                <th class="text-center att-total">A</th>
                <th class="text-center att-total">%</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse ($report['rows'] as $row)
            <tr data-user="{{ $row['id'] }}" data-name="{{ $row['name'] }}">
                <td class="att-name">{{ $row['name'] }}</td>
                @foreach ($report['dates'] as $d)
                    @php
                        $code = $row['cells'][$d['date']];
                        $hid = $row['halaqoh'][$d['date']];
                        $shown = match ($code) {
                            'belum' => '',
                            'H' => $byHalaqoh ? ($codes[$hid] ?? 'H') : 'H',
                            default => $code,
                        };
                        $clickable = $editable && $code !== '-';
                    @endphp
                    <td class="text-center att-cell att-{{ $code === 'belum' ? 'pending' : strtolower($code === '-' ? 'nj' : $code) }}"
                        data-date="{{ $d['date'] }}" data-code="{{ $code }}" data-halaqoh="{{ $hid }}"
                        @if ($clickable) role="button" tabindex="0" title="Ubah absen" @endif>{{ $shown }}</td>
                @endforeach
                @if ($byHalaqoh)
                    @foreach ($report['halaqohs'] as $h)
                        <td class="text-center att-total" data-total="h{{ $h['id'] }}">{{ $row['per_halaqoh'][$h['id']] ?? 0 }}</td>
                    @endforeach
                    <td class="text-center att-total" data-total="H">{{ $row['totals']['H'] }}</td>
                @else
                    @foreach (['H', 'S', 'IK', 'IL', 'A'] as $k)
                        <td class="text-center att-total" data-total="{{ $k }}">{{ $row['totals'][$k] }}</td>
                    @endforeach
                    <td class="text-center att-total" data-total="percent">{{ $row['totals']['percent'] }}</td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($report['dates']) + 7 }}" class="text-center">Belum ada peserta di lokasi ini.</td>
            </tr>
        @endforelse
    </tbody>
</table>
