# Ringkasan Project Alkhumasi (ltq-aliyah)

> Dokumen ini ditulis dari pembacaan kode pada commit `65a2b5a` (branch `master`, 16 Mei 2026), sama dengan yang berjalan di server produksi. Wajib diperiksa ulang oleh developer sebelum dipakai sebagai acuan.

## Apa ini

Aplikasi web internal untuk **penilaian Tahsin Tilawah** (bacaan Al-Qur'an) di lingkungan masjid/lembaga (lokasi awal: Masjid Jami Aliyah). Domain produksi: `app.alkhumasi.web.id`.

Alur intinya:

1. **Penguji** membuka menu _Tahsin Tilawah_, memilih **peserta** (user), surah, halaman, ayat awal-akhir, tanggal, kelas (`idadi` / `tajwidi`), lalu mengisi **jumlah kesalahan per butir penilaian** (dikelompokkan per kategori), catatan, dan nilai (`lulus` / `tidak_lulus`).
2. Data tersimpan sebagai satu **entry header** (sesi penilaian) dan banyak **entry detail** (satu baris per butir penilaian).
3. **Peserta** login dan melihat **Ringkasan**: daftar penilaian miliknya, grafik total kesalahan 10 sesi terakhir, dan detail per sesi.

## Stack

| Lapisan           | Teknologi                                                                         |
| ----------------- | --------------------------------------------------------------------------------- |
| Backend           | Laravel 12, PHP 8.2+ (server: PHP 8.3)                                            |
| Auth              | Laravel Fortify (web, session), Sanctum (API token)                               |
| RBAC              | spatie/laravel-permission + tabel `permission_groups` tambahan                    |
| DB                | PostgreSQL di produksi (ada kolom `jsonb`); `.env.example` default SQLite         |
| Frontend          | Blade + Metronic Tailwind (template berbayar), Vite 6, Tailwind 3, Leaflet        |
| Lain-lain         | maatwebsite/excel (export rekap absensi)                                          |
| Deploy aktual     | Nginx + PHP-FPM 8.3 langsung di VM Ubuntu 24.04, root `/var/www/alkhumasi/public` |
| Deploy alternatif | `Dockerfile` + `captain-definition` (CapRover), tidak dipakai di server saat ini  |

## Modul yang aktif

| Modul                       | Fungsi                                        | Dokumen                                                |
| --------------------------- | --------------------------------------------- | ------------------------------------------------------ |
| Form Entry (Tahsin Tilawah) | Input penilaian                               | [FEATURES.md](FEATURES.md#1-form-entry-tahsin-tilawah) |
| Summary                     | Ringkasan & detail penilaian milik user login | [FEATURES.md](FEATURES.md#2-summary-ringkasan)         |
| Dashboard                   | Kartu per form + penilaian terakhir           | [FEATURES.md](FEATURES.md#3-dashboard)                 |
| Lokasi                      | CRUD lokasi (masjid) + koordinat & radius     | [FEATURES.md](FEATURES.md#4-lokasi)                    |
| User                        | CRUD user, multi-lokasi, satu role            | [FEATURES.md](FEATURES.md#5-user)                      |
| Role & Permission           | CRUD role, permission, grup permission        | [FEATURES.md](FEATURES.md#6-role--permission)          |
| Absensi Halaqoh             | Absen jamaah Sen/Rab/Jum, rekap, export Excel | [FEATURES.md](FEATURES.md#7-absensi-halaqoh)           |

## Kondisi kode (singkat)

- **Inti domainnya kecil**: ±10 class (FormEntry, Summary, Dashboard + 5 service + 6 model).
- **Sisa boilerplate HRIS sudah dihapus** (Desember 2026). Detail di [ARCHITECTURE.md](ARCHITECTURE.md#pembersihan-sisa-boilerplate-hris).
- **Form bersifat data-driven** (tabel `forms` → `question_categories` → `questions`), tetapi **UI dan controller masih hardcode ke `tahsin-tilawah`** (redirect, pesan sukses, field kelas/nilai). Lihat [EXTENDING.md](EXTENDING.md).
- **Tidak ada seeder** untuk `forms`, `question_categories`, `questions`. Data form di produksi kemungkinan diinput manual ke DB.
- **Test**: feature/unit test untuk security hardening dan modul absensi (`tests/Feature/Attendance`, `tests/Unit/Attendance`), termasuk property test berbasis generator acak bersemai. `ExampleTest` bawaan gagal karena `/` butuh login (sudah begitu sejak awal).
- **Permission `evaluation-create`** dipakai untuk menu dan dicek di form entry, tetapi tidak dibuat oleh seeder.
- Ada beberapa **temuan keamanan** yang sebaiknya dibereskan sebelum menambah fitur. Lihat [SECURITY-NOTES.md](SECURITY-NOTES.md). Jangan commit file itu ke repo publik.

## Rekomendasi sebelum menambah fitur

1. ~~Bereskan temuan keamanan prioritas tinggi~~ (selesai di branch `fix/security-hardening`).
2. Buat seeder untuk form Tahsin Tilawah (kategori + butir) dari data produksi, supaya environment lokal bisa direproduksi.
3. ~~Putuskan nasib kode HRIS~~ (dihapus di branch `feat/absen-halaqoh`, task 1).
4. Generalisasi `FormEntryController::store` (redirect & pesan per `formCode`) kalau fitur baru berupa form penilaian lain.
5. Tambah feature test untuk alur simpan penilaian dan ringkasan (sebagian sudah dicakup test security hardening).

## Peta dokumen

- [ARCHITECTURE.md](ARCHITECTURE.md): struktur folder, pola layer, alur request, auth, deploy.
- [DATA-MODEL.md](DATA-MODEL.md): skema tabel, relasi, ERD.
- [FEATURES.md](FEATURES.md): fitur per modul, route, permission.
- [EXTENDING.md](EXTENDING.md): cara menambah form/modul baru dan jebakan yang perlu dihindari.
- [DEPLOY-ABSENSI.md](DEPLOY-ABSENSI.md): langkah deploy modul absensi ke produksi.
- [SECURITY-NOTES.md](SECURITY-NOTES.md): temuan keamanan dan bug (internal, jangan dipublikasikan).
