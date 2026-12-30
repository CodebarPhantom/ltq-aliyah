@extends('layouts.main')

@push('head')
    <style>
        .att-matrix th, .att-matrix td { white-space: nowrap; padding: 6px 8px; }
        .att-matrix .att-name { position: sticky; left: 0; background: var(--tw-light, #fff); z-index: 1; min-width: 160px; text-align: left; }
        .att-matrix .att-date { font-size: 11px; line-height: 1.2; }
        .att-matrix .att-total { font-weight: 600; background: rgba(14, 90, 68, .06); }
        .att-cell[role="button"] { cursor: pointer; }
        .att-cell[role="button"]:hover, .att-cell[role="button"]:focus { outline: 2px solid #1b84ff; outline-offset: -2px; }
        .att-h { color: #0b7a4b; font-weight: 600; }
        .att-a { color: #c0392b; font-weight: 600; }
        .att-s, .att-ik, .att-il { color: #b9770e; }
        .att-nj { color: #a0a0a0; }
        .att-summary td:last-child { white-space: normal; }
    </style>
@endpush

@section('content')
    @php($d = $data)
    @php($r = $d['report'])
    <div class="container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-xl font-bold leading-none text-gray-900">{{ $d['pageTitle'] }}</h1>
                <div class="text-sm text-gray-700">Rekap kehadiran peserta per lokasi untuk rentang tanggal bebas.</div>
            </div>
        </div>
    </div>

    @include('partials.attention')

    <div class="container-fixed">
        <div class="card mb-5">
            <div class="card-body">
                <form method="GET" action="{{ route('attendance.report') }}" id="report-filter" class="flex flex-wrap items-end gap-4">
                    <div class="flex flex-col gap-1">
                        <label class="form-label" for="location_id">Lokasi</label>
                        <select class="select select-sm" name="location_id" id="location_id">
                            @foreach ($d['locations'] as $loc)
                                <option value="{{ $loc->id }}" @selected($d['location'] && $d['location']->id === $loc->id)>{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="form-label" for="start_date">Dari</label>
                        <input class="input input-sm" type="date" name="start_date" id="start_date" value="{{ $d['filters']['start_date'] }}" required>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="form-label" for="end_date">Sampai</label>
                        <input class="input input-sm" type="date" name="end_date" id="end_date" value="{{ $d['filters']['end_date'] }}" required>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="form-label" for="view">Tampilan</label>
                        <select class="select select-sm" name="view" id="view">
                            <option value="status" @selected($d['filters']['view'] === 'status')>Status</option>
                            <option value="halaqoh" @selected($d['filters']['view'] === 'halaqoh')>Per halaqoh</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                    @if ($r)
                        <a class="btn btn-sm btn-success" href="{{ route('attendance.report.export', ['location_id' => $d['location']->id] + $d['filters']) }}">
                            <i class="ki-filled ki-file-down"></i>Export Excel
                        </a>
                    @endif
                </form>
                <div class="flex flex-wrap gap-2 mt-4" id="presets">
                    <span class="text-2sm text-gray-600 self-center">Cepat:</span>
                    <button type="button" class="btn btn-xs btn-light" data-preset="today">Hari ini</button>
                    <button type="button" class="btn btn-xs btn-light" data-preset="week">Minggu ini</button>
                    <button type="button" class="btn btn-xs btn-light" data-preset="month">Bulan ini</button>
                    <button type="button" class="btn btn-xs btn-light" data-preset="year">Tahun ini</button>
                </div>
            </div>
        </div>

        @if (!$r)
            <div class="card"><div class="card-body text-gray-700">Akun Anda belum memiliki lokasi.</div></div>
        @else
            <div id="page-alert" class="hidden rounded-lg p-4 mb-5"></div>

            @if ($r['summary'])
                <div class="card mb-5">
                    <div class="card-body scrollable-x-auto">
                        @include('attendance.report.partials.poll-summary', ['summary' => $r['summary']])
                    </div>
                </div>
            @endif

            <div class="card card-grid min-w-full mb-7.5">
                <div class="card-header">
                    <h3 class="card-title">{{ $d['location']->name }} ·
                        {{ \Carbon\CarbonImmutable::parse($r['start'])->locale('id')->translatedFormat('j M Y') }} –
                        {{ \Carbon\CarbonImmutable::parse($r['end'])->locale('id')->translatedFormat('j M Y') }}</h3>
                    <span class="text-2sm text-gray-600">{{ count($r['rows']) }} peserta · {{ count($r['dates']) }} sesi</span>
                </div>
                <div class="card-body">
                    <div class="scrollable-x-auto">
                        @if ($r['mode'] === 'per_date')
                            @include('attendance.report.partials.per-date-table', ['report' => $r, 'editable' => $d['canEdit']])
                        @else
                            @include('attendance.report.partials.per-month-table', ['report' => $r])
                        @endif
                    </div>
                    <div class="px-5 py-3">
                        @include('attendance.report.partials.legend', ['report' => $r])
                        @if ($r['mode'] === 'per_date' && $d['canEdit'])
                            <p class="text-2sm text-gray-600">Klik sel untuk mengisi atau mengubah absen peserta.</p>
                        @elseif ($r['mode'] === 'per_month')
                            <p class="text-2sm text-gray-600">Rentang lebih dari {{ config('attendance.per_date_max_days') }} hari ditampilkan per bulan (jumlah hadir). Pilih rentang lebih pendek untuk mengubah sel.</p>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

    @if ($r && $r['mode'] === 'per_date' && $d['canEdit'])
        <div class="modal" data-modal="true" id="modal_cell">
            <div class="modal-content modal-center-y max-w-[600px]">
                <div class="modal-header">
                    <h3 class="modal-title" id="cell-title">Ubah absen</h3>
                    <button class="btn btn-xs btn-icon btn-light" data-modal-dismiss="true"><i class="ki-outline ki-cross"></i></button>
                </div>
                <div class="modal-body grid gap-2" id="cell-options">
                    @foreach ($r['halaqohs'] as $h)
                        <button type="button" class="btn btn-sm btn-light justify-start" data-status="hadir" data-halaqoh="{{ $h['id'] }}">
                            Hadir · {{ $h['name'] }}{{ $h['is_active'] ? '' : ' (nonaktif)' }}
                        </button>
                    @endforeach
                    @foreach ($d['statusOptions'] as $o)
                        <button type="button" class="btn btn-sm btn-light justify-start" data-status="{{ $o['value'] }}">{{ $o['label'] }}</button>
                    @endforeach
                    <button type="button" class="btn btn-sm btn-light justify-start" data-status="">Kosongkan (hapus absen)</button>
                    <div id="cell-error" class="hidden rounded-lg p-3 bg-danger-light text-2sm text-gray-800"></div>
                </div>
            </div>
        </div>
    @endif
@endsection

@push('javascript')
    <script>
        (function () {
            // Preset hanya mengisi tanggal; server tetap menerima start_date/end_date
            const pad = n => String(n).padStart(2, '0');
            const fmt = d => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
            document.getElementById('presets').addEventListener('click', function (e) {
                const p = e.target.dataset.preset;
                if (!p) return;
                const now = new Date();
                let s = new Date(now), en = new Date(now);
                if (p === 'week') { const dow = (now.getDay() + 6) % 7; s.setDate(now.getDate() - dow); en = new Date(s); en.setDate(s.getDate() + 6); }
                if (p === 'month') { s = new Date(now.getFullYear(), now.getMonth(), 1); en = new Date(now.getFullYear(), now.getMonth() + 1, 0); }
                if (p === 'year') { s = new Date(now.getFullYear(), 0, 1); en = new Date(now.getFullYear(), 11, 31); }
                document.getElementById('start_date').value = fmt(s);
                document.getElementById('end_date').value = fmt(en);
                document.getElementById('report-filter').submit();
            });

            const table = document.getElementById('att-matrix');
            const modalEl = document.getElementById('modal_cell');
            if (!table || !modalEl) return;

            const cfg = {
                url: {{ Js::from(route('attendance.cells.update')) }},
                locationId: {{ Js::from($d['location']?->id) }},
                byHalaqoh: {{ Js::from(($r['view'] ?? 'status') === 'halaqoh') }},
                codes: {{ Js::from(collect($r['halaqohs'] ?? [])->pluck('code', 'id')) }},
            };
            const token = document.querySelector('meta[name="csrf-token"]').content;
            let current = null;

            function modal() { KTModal.init(); return KTModal.getInstance(modalEl); }

            function open(cell) {
                current = cell;
                const row = cell.closest('tr');
                document.getElementById('cell-title').textContent = `${row.dataset.name} · ${cell.dataset.date}`;
                document.getElementById('cell-error').classList.add('hidden');
                modal().show();
            }

            table.addEventListener('click', e => { const c = e.target.closest('td[role="button"]'); if (c) open(c); });
            table.addEventListener('keydown', e => { const c = e.target.closest('td[role="button"]'); if (c && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); open(c); } });

            function render(cell, code, halaqohId) {
                const shown = code === 'belum' ? '' : (code === 'H' && cfg.byHalaqoh ? (cfg.codes[halaqohId] || 'H') : code);
                cell.textContent = shown;
                cell.dataset.code = code;
                cell.dataset.halaqoh = halaqohId || '';
                cell.className = 'text-center att-cell att-' + (code === 'belum' ? 'pending' : code.toLowerCase());
            }

            function recalc(row) {
                const t = { H: 0, S: 0, IK: 0, IL: 0, A: 0 }, perH = {};
                row.querySelectorAll('td.att-cell').forEach(c => {
                    const code = c.dataset.code;
                    if (code in t) t[code]++;
                    if (code === 'H' && c.dataset.halaqoh) perH[c.dataset.halaqoh] = (perH[c.dataset.halaqoh] || 0) + 1;
                });
                const counted = t.H + t.S + t.IK + t.IL + t.A;
                row.querySelectorAll('td[data-total]').forEach(td => {
                    const k = td.dataset.total;
                    if (k === 'percent') td.textContent = counted ? Math.round(t.H / counted * 100) : 0;
                    else if (k.startsWith('h')) td.textContent = perH[k.slice(1)] || 0;
                    else td.textContent = t[k];
                });
            }

            document.getElementById('cell-options').addEventListener('click', async function (e) {
                const btn = e.target.closest('button[data-status]');
                if (!btn || !current) return;
                const body = { location_id: cfg.locationId, user_id: Number(current.closest('tr').dataset.user), date: current.dataset.date, status: btn.dataset.status || null };
                if (btn.dataset.halaqoh) body.halaqoh_id = Number(btn.dataset.halaqoh);
                const buttons = this.querySelectorAll('button');
                buttons.forEach(b => b.disabled = true);
                try {
                    const res = await fetch(cfg.url, { method: 'PUT', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token }, body: JSON.stringify(body) });
                    const json = await res.json().catch(() => ({}));
                    if (!res.ok || json.error) throw new Error((json.messages || ['Gagal menyimpan.']).join(' '));
                    const closed = new Date() > new Date(current.dataset.date + 'T23:59:59+07:00');
                    render(current, json.data.code || (closed ? 'A' : 'belum'), json.data.halaqoh_id);
                    recalc(current.closest('tr'));
                    modal().hide();
                } catch (err) {
                    const box = document.getElementById('cell-error');
                    box.textContent = err.message;
                    box.classList.remove('hidden');
                } finally {
                    buttons.forEach(b => b.disabled = false);
                }
            });
        })();
    </script>
@endpush
