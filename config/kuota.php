<?php

// Konstanta aturan bisnis kuota (lihat docs/03-aturan-bisnis.md bagian 1).
// Jangan hardcode angka ini tersebar di kode; selalu ambil dari config('kuota.*').

return [
    'batas_harian' => 125,   // tabung per hari, pangkalan reguler
    'batas_bulanan' => 2900, // tabung per bulan kalender, pangkalan reguler
    'kelipatan_usulan' => 5, // usulan awal dibulatkan ke bawah ke kelipatan ini
    'min_periode_ses' => 3,
    'hari_rasio_ambil' => 30, // jendela penilaian kinerja: rasio ambil & hari penuh
    'bulan_indeks' => 3,      // jendela indeks bulanan otomatis
    'ambang_saran_indeks_persen' => 2, // selisih relatif agar KPI menampilkan ≈
    'maks_sa_harian' => 20000, // batas atas jumlah tabung per tanggal pada satu SA
];
