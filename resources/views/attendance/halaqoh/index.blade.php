@extends('layouts.main')

@section('content')
    @php($d = $data)
    <div class="container-fixed">
        <div class="flex flex-wrap items-center lg:items-end justify-between gap-5 pb-7.5">
            <div class="flex flex-col justify-center gap-2">
                <h1 class="text-xl font-bold leading-none text-gray-900">{{ $d['pageTitle'] }}</h1>
                <div class="text-sm text-gray-700">Daftar halaqoh dan hari jadwal absen per lokasi.</div>
            </div>
            @if ($d['locations']->count() > 1)
                <form method="GET" action="{{ route('attendance.halaqohs.index') }}" class="flex items-center gap-2.5">
                    <label class="form-label text-gray-700" for="location_id">Lokasi</label>
                    <select class="select select-sm" name="location_id" id="location_id" onchange="this.form.submit()">
                        @foreach ($d['locations'] as $loc)
                            <option value="{{ $loc->id }}" @selected($d['location'] && $d['location']->id === $loc->id)>{{ $loc->name }}</option>
                        @endforeach
                    </select>
                </form>
            @endif
        </div>
    </div>

    <div class="container-fixed">
        <div id="page-alert" class="hidden rounded-lg p-4 mb-5"></div>

        @if (!$d['location'])
            <div class="card"><div class="card-body text-gray-700">Akun Anda belum memiliki lokasi.</div></div>
        @else
            <div class="grid gap-5 pb-7.5">
                <div class="card">
                    <div class="card-header">
                        <h3 class="card-title">Jadwal absen {{ $d['location']->name }}</h3>
                    </div>
                    <div class="card-body">
                        <form id="schedule-form" class="flex flex-wrap items-center gap-5">
                            @foreach ($d['dayNames'] as $num => $name)
                                <label class="checkbox-group">
                                    <input class="checkbox checkbox-sm" type="checkbox" name="days[]" value="{{ $num }}" @checked(in_array($num, $d['days'], true))>
                                    <span class="checkbox-label">{{ $name }}</span>
                                </label>
                            @endforeach
                            <button type="submit" class="btn btn-sm btn-primary">Simpan jadwal</button>
                        </form>
                        <p class="text-2sm text-gray-600 mt-3">Halaman absen peserta hanya terbuka di hari yang dicentang, sampai pukul 23.59 WIB.</p>
                    </div>
                </div>

                <div class="card card-grid min-w-full">
                    <div class="card-header">
                        <h3 class="card-title">Daftar halaqoh</h3>
                        <button type="button" class="btn btn-sm btn-success" onclick="openHalaqohModal(null)">
                            <i class="ki-filled ki-plus"></i>Tambah halaqoh
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="scrollable-x-auto">
                            <table class="table table-auto table-border align-middle text-gray-700 font-medium text-sm">
                                <thead>
                                    <tr>
                                        <th class="w-16 text-center">Urutan</th>
                                        <th>Nama (program dan ustadz)</th>
                                        <th class="w-24 text-center">Kode</th>
                                        <th class="w-24 text-center">Status</th>
                                        <th class="w-24 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($d['halaqohs'] as $h)
                                        <tr>
                                            <td class="text-center">{{ $h->sort_order }}</td>
                                            <td>{{ $h->name }}</td>
                                            <td class="text-center">{{ $h->short_code }}</td>
                                            <td class="text-center">
                                                <span class="badge badge-sm {{ $h->is_active ? 'badge-success' : 'badge-danger' }} badge-outline">{{ $h->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                                            </td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-icon btn-sm btn-clear btn-primary" title="Ubah"
                                                    onclick="openHalaqohModal({{ Js::from($h->only(['id', 'name', 'short_label', 'sort_order', 'is_active'])) }})">
                                                    <i class="ki-filled ki-notepad-edit"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-gray-600">Belum ada halaqoh. Tambahkan dulu agar muncul di halaman absen.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                        <p class="text-2sm text-gray-600 mt-3">Halaqoh tidak dihapus. Nonaktifkan halaqoh yang tidak dipakai lagi; rekap lama tetap tersimpan.</p>
                    </div>
                </div>
            </div>
        @endif
    </div>

    <div class="modal" data-modal="true" id="modal_halaqoh">
        <div class="modal-content modal-center-y max-w-[600px]">
            <div class="modal-header">
                <h3 class="modal-title" id="halaqoh-modal-title">Tambah halaqoh</h3>
                <button class="btn btn-xs btn-icon btn-light" data-modal-dismiss="true"><i class="ki-outline ki-cross"></i></button>
            </div>
            <form id="halaqoh-form">
                <div class="modal-body grid gap-4">
                    <div class="flex flex-col gap-1">
                        <label class="form-label" for="h-name">Nama halaqoh</label>
                        <input class="input" id="h-name" name="name" maxlength="150" required placeholder="Tahsin Tilawah & Iqro (Ustadz ...)">
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <div class="flex flex-col gap-1">
                            <label class="form-label" for="h-short">Kode singkat</label>
                            <input class="input" id="h-short" name="short_label" maxlength="10" placeholder="Opsional, mis. T1">
                        </div>
                        <div class="flex flex-col gap-1">
                            <label class="form-label" for="h-order">Urutan</label>
                            <input class="input" id="h-order" name="sort_order" type="number" min="1" max="999" required value="1">
                        </div>
                    </div>
                    <label class="checkbox-group">
                        <input class="checkbox checkbox-sm" type="checkbox" id="h-active" name="is_active" checked>
                        <span class="checkbox-label">Aktif (tampil di halaman absen)</span>
                    </label>
                    <div id="halaqoh-error" class="hidden rounded-lg p-3 bg-danger-light text-2sm text-gray-800"></div>
                </div>
                <div class="modal-footer flex justify-end gap-2">
                    <button type="button" class="btn btn-sm btn-light" data-modal-dismiss="true">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Simpan</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('javascript')
    <script>
        (function () {
            const locationId = {{ Js::from($d['location']?->id) }};
            const token = document.querySelector('meta[name="csrf-token"]').content;
            const urls = {
                store: {{ Js::from(route('attendance.halaqohs.store')) }},
                update: {{ Js::from(route('attendance.halaqohs.update', ['halaqoh' => '__ID__'])) }},
                schedule: {{ Js::from(route('attendance.schedules.update')) }},
            };
            let editingId = null;

            async function send(method, url, body) {
                const res = await fetch(url, {
                    method,
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                    credentials: 'same-origin',
                    body: JSON.stringify(body),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || json.error) {
                    throw new Error((json.messages || ['Gagal menyimpan.']).join(' '));
                }
                return json;
            }

            function modal() {
                KTModal.init();
                return KTModal.getInstance(document.querySelector('#modal_halaqoh'));
            }

            window.openHalaqohModal = function (h) {
                editingId = h ? h.id : null;
                document.getElementById('halaqoh-modal-title').textContent = h ? 'Ubah halaqoh' : 'Tambah halaqoh';
                document.getElementById('h-name').value = h ? h.name : '';
                document.getElementById('h-short').value = h ? (h.short_label || '') : '';
                document.getElementById('h-order').value = h ? h.sort_order : 1;
                document.getElementById('h-active').checked = h ? !!h.is_active : true;
                document.getElementById('halaqoh-error').classList.add('hidden');
                modal().show();
            };

            const form = document.getElementById('halaqoh-form');
            form && form.addEventListener('submit', async function (e) {
                e.preventDefault();
                const body = {
                    name: document.getElementById('h-name').value.trim(),
                    short_label: document.getElementById('h-short').value.trim() || null,
                    sort_order: Number(document.getElementById('h-order').value),
                    is_active: document.getElementById('h-active').checked,
                };
                try {
                    if (editingId) {
                        await send('PUT', urls.update.replace('__ID__', editingId), body);
                    } else {
                        await send('POST', urls.store, Object.assign({ location_id: locationId }, body));
                    }
                    window.location.reload();
                } catch (err) {
                    const box = document.getElementById('halaqoh-error');
                    box.textContent = err.message;
                    box.classList.remove('hidden');
                }
            });

            const scheduleForm = document.getElementById('schedule-form');
            scheduleForm && scheduleForm.addEventListener('submit', async function (e) {
                e.preventDefault();
                const days = Array.from(scheduleForm.querySelectorAll('input[name="days[]"]:checked')).map(i => Number(i.value));
                const alertBox = document.getElementById('page-alert');
                try {
                    const json = await send('PUT', urls.schedule, { location_id: locationId, days });
                    alertBox.className = 'rounded-lg p-4 mb-5 bg-success-light text-gray-800';
                    alertBox.textContent = json.messages[0];
                } catch (err) {
                    alertBox.className = 'rounded-lg p-4 mb-5 bg-danger-light text-gray-800';
                    alertBox.textContent = err.message;
                }
            });
        })();
    </script>
@endpush
