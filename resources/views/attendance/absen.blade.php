@extends('layouts.simple')

@section('content')
    @php($d = $data)

    <header class="head">
        @if ($d['location'])
            <p class="loc">{{ $d['location']->name }}</p>
        @endif
        <p class="hello">Assalamu'alaikum, {{ $d['userName'] }}</p>
        <p class="date">{{ $d['dateLabel'] }}</p>
    </header>

    @if ($d['state'] === 'not_participant')
        <section class="card">
            <h2>Belum terdaftar sebagai peserta</h2>
            <p>Akun Anda belum terdaftar sebagai peserta halaqoh. Silakan hubungi admin.</p>
        </section>
    @elseif ($d['state'] === 'no_session')
        <section class="card">
            <h2>Hari ini tidak ada halaqoh</h2>
            @if ($d['nextDateLabel'])
                <p>Halaqoh berikutnya: <strong>{{ $d['nextDateLabel'] }}</strong>.</p>
            @endif
        </section>
    @elseif ($d['state'] === 'choose_location')
        <section class="card">
            <h2>Pilih tempat halaqoh hari ini</h2>
            <div class="opts">
                @foreach ($d['todayLocations'] as $loc)
                    <a class="opt" href="{{ route('absen.index', ['location_id' => $loc->id]) }}">{{ $loc->name }}</a>
                @endforeach
            </div>
        </section>
    @else
        <section class="card" aria-labelledby="absen-title">
            <h2 id="absen-title">Pilih salah satu</h2>
            <p style="margin-bottom:14px;color:var(--muted);font-size:16px">Ketuk sekali, langsung tersimpan. Bisa diganti sampai pukul 23.59.</p>

            <div class="opts" id="opts" data-url="{{ route('absen.store') }}" data-location="{{ $d['location']->id }}">
                @foreach ($d['halaqohs'] as $h)
                    @php($on = $d['current'] && $d['current']['status'] === 'hadir' && $d['current']['halaqoh_id'] === $h->id)
                    <button type="button" class="opt" data-status="hadir" data-halaqoh="{{ $h->id }}" aria-pressed="{{ $on ? 'true' : 'false' }}">
                        <span class="tick" aria-hidden="true">✓</span><span>{{ $h->name }}</span>
                    </button>
                @endforeach
                @if ($d['halaqohs']->isNotEmpty())
                    <div class="sep" role="presentation"></div>
                @endif
                @foreach ($d['absences'] as $a)
                    @php($on = $d['current'] && $d['current']['status'] === $a['value'])
                    <button type="button" class="opt alt" data-status="{{ $a['value'] }}" aria-pressed="{{ $on ? 'true' : 'false' }}">
                        <span class="tick" aria-hidden="true">✓</span><span>{{ $a['label'] }}</span>
                    </button>
                @endforeach
            </div>

            <div class="status ok" id="status-ok" role="status" aria-live="polite" @if (!$d['current']) hidden @endif>
                <strong id="status-label">{{ $d['current']['label'] ?? '' }}</strong>
                Absen tercatat untuk {{ $d['dateLabel'] }}.
            </div>
            <div class="status err" id="status-err" role="alert" hidden></div>
        </section>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var box = document.getElementById('opts');
            if (!box) return;
            var ok = document.getElementById('status-ok');
            var okLabel = document.getElementById('status-label');
            var err = document.getElementById('status-err');
            var token = document.querySelector('meta[name="csrf-token"]').content;
            var busy = false;

            box.addEventListener('click', function (e) {
                var btn = e.target.closest('button.opt');
                if (!btn || busy) return;
                busy = true;
                var buttons = box.querySelectorAll('button.opt');
                buttons.forEach(function (b) { b.disabled = true; });
                err.hidden = true;

                var body = { location_id: Number(box.dataset.location), status: btn.dataset.status };
                if (btn.dataset.halaqoh) body.halaqoh_id = Number(btn.dataset.halaqoh);

                fetch(box.dataset.url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                    body: JSON.stringify(body)
                }).then(function (res) {
                    return res.json().catch(function () { return {}; }).then(function (json) { return { res: res, json: json }; });
                }).then(function (r) {
                    if (r.res.ok && !r.json.error) {
                        buttons.forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
                        okLabel.textContent = r.json.data.label;
                        ok.hidden = false;
                        ok.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    } else if (r.res.status === 419 || r.res.status === 401) {
                        window.location.reload();
                    } else {
                        err.textContent = (r.json.messages && r.json.messages[0]) || 'Absen belum tersimpan. Silakan coba lagi.';
                        err.hidden = false;
                        err.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    }
                }).catch(function () {
                    err.textContent = 'Koneksi terputus. Silakan coba lagi.';
                    err.hidden = false;
                }).finally(function () {
                    busy = false;
                    buttons.forEach(function (b) { b.disabled = false; });
                });
            });
        })();
    </script>
@endpush
