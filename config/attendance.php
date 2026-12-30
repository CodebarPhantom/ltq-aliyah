<?php

return [
    // Semua perhitungan "hari ini" dan batas absen memakai zona ini, apa pun APP_TIMEZONE.
    'timezone' => 'Asia/Jakarta',

    // Batas absen peserta pada hari sesi.
    'close_time' => '23:59:59',

    // Rentang rekap sampai batas ini ditampilkan per tanggal; lebih panjang ditampilkan per bulan.
    'per_date_max_days' => 62,

    // Rentang rekap maksimum.
    'max_range_days' => 366,
];
