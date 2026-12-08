#!/usr/bin/env python3
"""Generate docs/docs12-test-case.xlsx (59 kasus) dari data tersentral di sini.

Konvensi 13-SRS.md diikuti:
- TC-001..TC-048: 48 kasus fungsi (satu per FR, lihat tabel FTm di 13-SRS.md).
- TC-049..TC-059: 11 kasus NFR-001..NFR-017.

Contoh pemakaian:
    python scripts/create_docs12_test_case.py
Output: docs/docs12-test-case.xlsx (terbuka di Excel/LibreOffice).
"""

import openpyxl
from openpyxl.styles import Font, Alignment, PatternFill, Border, Side
from openpyxl.utils import get_column_letter

# ---------------------------------------------------------------------------
# KASUS FUNGSI (48 kasus, TC-001..TC-048) — memetakan FTm 13-SRS.md.
# Kolom: STORY | TC_ID | TEST SUMMARY | ACTION STEP | EXPECTED RESULT
# ---------------------------------------------------------------------------

CASES = [
    ("LOGIN", "TC-001", "(FR-001)",
     "1. Buka halaman login (http://localhost:8000/login). "
     "2. Masukkan username Admin \"admin\", password \"admin123!\", klik Masuk. "
     "3. Klik tombol Keluar. "
     "4. Masukkan username Supir \"supir1\", password \"supir123!\", klik Masuk.",
     "Admin berhasil masuk ke Beranda Admin dengan menu Admin; Supir berhasil masuk ke halaman Jadwal Hari Ini tanpa menu samping."),
    ("LOGIN", "TC-002", "(FR-002)",
     "1. Buka halaman login petugas. "
     "2. Masukkan username \"admin\", password \"salah12345\", klik Masuk. "
     "3. Masukkan username \"admin2\" (nonaktif), password \"admin2123!\", klik Masuk.",
     "Sistem menolak kedua login, pesan \"Username atau kata sandi salah\" tanpa menyebut kolom."),
    ("LOGIN", "TC-003", "(FR-003)",
     "1. Buka login; coba 5x masuk Admin \"admin\"/\"admin123!\" (jika salah) dalam 1 menit. "
     "2. Ulangi sekali lagi (percobaan ke-6). 3. Tunggu 61 detik, lalu login kembali.",
     "Percobaan ke-1..5 ditolak (pesan biasa); ke-6 tampil halaman 429 Terlalu Banyak Permintaan; login setelah 61 detik berhasil."),
    ("HAK AKSES", "TC-004", "(FR-004)",
     "1. Login Supir (\"supir1\"/\"supir123!\"). 2. Buka /admin/pangkalan. 3. Keluar. "
     "Login Admin (\"admin\"/\"admin123!\"). 4. Buka /pemilok/audit-log. 5. Keluar. "
     "Login Pemilok (\"pemilok\"/\"pemilok123!\"). 6. Buka /admin/pangkalan.",
     "Akses gagal: halaman 403 Akses Ditolak (Indonesia) tanpa data halaman."),
    ("HAK AKSES", "TC-005", "(FR-005)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Klik Keluar. 3. Buka /admin/pembagian lewat address bar.",
     "Dihalaman login (harus masuk ulang), /admin/pembagian tidak tampil (redirect /login)."),
    ("AKUN", "TC-006", "(FR-006)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Menu Profil > Ganti Kata Sandi. "
     "3. Isi kata sandi lama \"salah12345\", baru \"Gas20261\", konfirmasi sama, Klik Simpan. "
     "4. Isi lama \"admin123!\", baru \"Gas2026\" (5 kar), konfirmasi sama, Klik Simpan. "
     "5. Isi lama \"admin123!\", baru \"Gas20261\", konfirmasi \"Gas20262\", Klik Simpan. "
     "6. Isi lama \"admin123!\", baru \"Gas20261\", konfirmasi sama, Klik Simpan. "
     "7. Keluar; login \"admin\"/\"Gas20261\". 8. Kembalikan ke \"admin123!\" melalui menu yang sama.",
     "Langkah 3 & 4 ditolak (kata sandi lama salah / baru minimal 8); langkah 5 ditolak (konfirmasi tidak cocok); langkah 6 tersimpan, login dengan \"Gas20261\" berhasil."),
    ("AKUN", "TC-007", "(FR-007)",
     "1. Login Pemilok (\"pemilok\"/\"pemilok123!\"). 2. Menu Kelola Akun, klik Tambah: "
     "Nama \"Admin Dua\", Username \"admin2\", Password \"admin2123!\", No. Telepon \"6281298700001\", Simpan. "
     "3. Klik Tambah lagi: Username \"admin\" (disebut di luar), Klik Simpan. "
     "4. Klik Nonaktifkan pada admin2, Ya. 5. Login sebagai admin2 → ditolak (nonaktif). "
     "6. Pemilok kembali, Klik Aktifkan pada admin2, Klik Reset Kata Sandi, refresh halaman.",
     "Akun admin2 tersimpan; username \"admin\" ditolah sudah dipakai; login admin2 nonaktif ditolah; password sementara tampil sekali saja, setelah refresh tidak tampil."),
    ("DATA MASTER", "TC-008", "(FR-008)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Pangkalan, klik + Tambah Pangkalan. "
     "3. Isi Kode \"PKL-200\", Nama \"Pangkalan Uji 200\", Area \"Area 2\", No. WhatsApp \"081234567890\", "
     "Alamat \"Jl. Dipatu Hadjar M. No. 5\", Kontrak Bulanan \"560\", Status \"Aktif\", Pangkalan Besar tidak dicentang, Simpan.",
     "PKL-200 tersimpan; No. WhatsApp ternormalisasi ke \"6281234567890\"; lihat indeks otomatis (mis. lihat di Pembagian Kuota)."),
    ("DATA MASTER", "TC-009", "(FR-009)",
     "1. Admin: Input Surat Alokasi baru (SA Reguler, Periode Agustus–Oktober 2026), Simpan SA. 2. Data Master > Pengambilan Awal (Bulan Agustus 2026) > Hitung indeks bulan ini. 3. Buka Data Master > Pangkalan: lihat kolom Indeks terbaru (mis. PKL-001 ≈ 0,004054). 4. Buka Pembagian Kuota > Tampilkan: lihat kolom Indeks per pangkalan.",
     "Indeks bulan Agustus 2026 dihitung otomatis (6 desimal) & dicatkan audit log; di Pembagian Kuota muncul sebagai Indeks (enam desimal); PKL-009 tetap \"Belum ada data pengambilan\" (indeks kosong)."),
    ("DATA MASTER", "TC-010", "(FR-010)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Pangkalan (terlihat 116 pangkalan aktif). 3. Ketik \"PKL-005\" pada kolom Cari, tekan Enter. 4. Ketik \"PKL-999\", tekan Enter.",
     "Penghitungan baris pada halaman 1; pencarian \"PKL-005\" hanya muncul PKL-005; pencarian \"PKL-999\" daftar kosong tanpa galat."),
    ("DATA MASTER", "TC-011", "(FR-011)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Pangkalan, klik Hapus pada PKL-116, Ya. 3. Buka Pembagian Kuota, pilih tanggal 03/11/2026.",
     "PKL-116 tetap ada, status Nonaktif, tidak tampil di Pembagian Kuota."),
    ("DATA MASTER", "TC-012", "(FR-012)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Supir, klik + Tambah Supir. "
     "3. Nama \"Supir Lima\", Username \"supir5\", Kata Sandi \"Supir123\", No. Telepon \"6281298765432\", Simpan. "
     "4. Klik + Tambah Supir lagi: Username \"supir1\" (disebut di luar), Simpan. 5. Keluar, login sebagai \"supir5\"/\"Supir123\".",
     "Supir Lima tersimpan, supir5 bisa login ke halaman Jadwal Hari Ini; username \"supir1\" ditolah sudah dipakai."),
    ("DATA MASTER", "TC-013", "(FR-013)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Armada, klik + Tambah Armada: "
     "Nama \"Armada 5\", Nopol \"DD 8123 XY\", Kapasitas \"560\", Supir \"Supir Lima (supir5)\", Status Aktif, Simpan. "
     "3. Klik + Tambah Armada lagi: Nopol \"DD 8123 XY\" (disebut di luar, sudah terdaftar), Simpan.",
     "Armada 5 tersimpan dengan supir5; supir5 tidak muncul pada pilihan supir armada lain; No. Polisi yang kedua ditolah karena sudah terdaftar."),
    ("DATA MASTER", "TC-014", "(FR-013)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Pangkalan, klik + Tambah Pangkalan. "
     "3. Isi Kode \"PKL-200\" dua kali (disebut di luar, sudah dipakai). 4. No. WhatsApp \"12345\", Klik Simpan.",
     "Kedua kali kode PKL-200 ditolah (sudah terdaftar); nomor WhatsApp \"12345\" ditolah kolom No. WhatsApp (harus angka)."),
    ("DATA MASTER", "TC-015", "(FR-013)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Data Master > Pangkalan tab Pengambilan Awal. 3. Pilih bulan Agustus 2026. 4. Isi: PKL-001 = 120, PKL-002 = 130, PKL-004 = 20; kosong untuk pangkalan lain; Simpan Pengambilan. 5. Klik Hitung indeks bulan ini.",
     "Pengambilan historis tersimpan (audit log); Hitung indeks bulan ini menghitung indeks Agustus 2026 otomatis dari pengambilan historis; pangkalan lain mendapat indeks NULL (Belum ada)."),
    ("SURAT ALOKASI", "TC-016", "(FR-014)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Input SA, klik + Tambah. "
     "3. Nomor SA \"SA-REG-2026-11-01\", Jenis SA \"Reguler\", Periode Awal \"23/11/2026\", Periode Akhir \"28/11/2026\", Tanggal Terima \"22/11/2026\", Total Alokasi \"18480\". 4. + Tambah Baris sampai 6: tanggal 23/11–28/11, masing-masing Jumlah \"3080\". 5. Klik Simpan SA → status Arsitektif. 6. Buka Pembagian Kuota > pilihan tanggal.",
     "SA tersimpan; tanggal 23–28 Nov tersedia untuk dibagi."),
    ("SURAT ALOKASI", "TC-017", "(FR-015)",
     "1. Input SA, klik Tambah: Nomor SA \"SA-REG-2026-11-04\", periode 23/11–28/11/2026, tanggal terima 22/11/2026, total \"18480\". 2. Baris 5 (27/11) Jumlah \"2900\", baris lain \"3080\" → selisih ≠ 18480. 3. Perhatikan kotak pencocokan & Simpan SA.",
     "Simpan SA ditolak dengan selisih tabung di kotak pencocokan; SA tidak tersimpan."),
    ("SURAT ALOKASI", "TC-018", "(FR-016)",
     "1. Input SA, klik Tambah: jumlah baris 23/11 = \"abc\", 26/11 = \"-5\", 27/11 = \"3080\", 28/11 tanggal \"30/11/2026\" → Simpan SA.",
     "Percobaan ditolah dengan pesan pada kolom yang salah (jumlah harus angka minimal 0, tidak boleh negatif, tanggal di luar masa berlaku); SA tidak tersimpan."),
    ("SURAT ALOKASI", "TC-019", "(FR-017)",
     "1. Input SA > Ubah (aturan SA-REG-2026-11-01). 2. Pada baris 23/11 ubah Jumlah menjadi \"3200\", isi Alasan \"tambahan Pertamina\", Simpan. 3. Buka Pembagian Kuota > Tampilkan 23/11.",
     "Total SA berubah menjadi 18.600 dicatkan audit log; di Pembagian Kuota lihat \"SA minggu ini\" = 18.600."),
    ("SURAT ALOKASI", "TC-020", "(FR-017)",
     "1. Pembagian Kuota (23/11): simpan pembagian pengaturan standar. 2. Edit SA-REG-2026-11-01: pada baris 23/11 ubah Jumlah \"3200\" → \"2900\", isi Alasan \"koreksi SA\", Simpan. 3. Coba simpan lagi saat total SA di bawah Σ kuota tanggal itu.",
     "Perubahan ditolah (penurunan di bawah kuota sudah dibagi); SA tetap 18.600."),
    ("PEMBAGIAN KUOTA", "TC-021", "(FR-018)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Pembagian Kuota, pilih tanggal 03/11/2026, klik Tampilkan. 3. Kosongkan, centang PKL-001 s.d. PKL-057, Klik Hitung Ulang. 4. Kosongkan, Klik Hitung Ulang tanpa centang.",
     "Usulan muncul pada baris yang dicentang, kosongkan pada pangkalan tidak dicentang; tanpa centang muncul pesan \"Pilih minimal satu pangkalan\"."),
    ("PEMBAGIAN KUOTA", "TC-022", "(FR-019)",
     "1. Pastikan indeks November 2026: PKL-001 ≈ 0,004054 (frek 3), PKL-007 ≈ 0,005731 (frek 2), PKL-009 indeks kosong. 2. Pembagian Kuota, tanggal 23/11/2026, Tampilkan. 3. Centang PKL-001, PKL-007, PKL-009, Klik Hitung Ulang.",
     "PKL-001: jatah 75, usulan awal 25; PKL-007: jatah ~107 → usulan awal 50; PKL-009: status \"Indeks kosong: isi usulan manual\" (baris tidak disimpan sampai admin isi manual)."),
    ("PEMBAGIAN KUOTA", "TC-023", "(FR-020)",
     "1. Pembagian Kuota (23/11): baris PKL-009 kosong. 2. Isi usulan manual \"25\", isi alasan \"input historis terbatas\", Klik Simpan Pembagian.",
     "Usulan manual tersimpan, status baris menampilkan \"Diubah admin\"; alasan tercatat di audit log (Simpan nonaktif bila alasan kosong)."),
    ("PEMBAGIAN KUOTA", "TC-024", "(FR-021)",
     "1. Pembagian Kuota (23/11): centang PKL-001 (jatah 75), PKL-002 (jatah 394, usulan 130), PKL-003 (jatah 424, usulan 140). 2. Klik Hitung Ulang, Simpan Pembagian.",
     "PKL-002 kuota = 125 (Dipotong batas 125/hari, terpotong 5); PKL-003 kuota = 140 status \"Besar: melampaui batas standar\"; total sekitar 165 ≤ 18.600 (boleh disimpan)."),
    ("PEMBAGIAN KUOTA", "TC-025", "(FR-022)",
     "1. Pembagian Kuota, tanggal 24/11/2026, Tampilkan. 2. Isi usulan PKL-003 (besar) = 3.000, Simpan. 3. Pembagian Kuota, 25/11, Tampilkan: lihat status dipotong_bulanan pada baris PKL-003 (kuota 0, \"Sisa jatah bulan 0\"). 4. Restore: edit PKL-003 batal (revert ke status Besar).",
     "Pada 25/11 preview lihat dipotong_bulanan pada baris PKL-003; pemulihan besar dilakukan lagi setelahnya agar data bulan bersih."),
    ("PEMBAGIAN KUOTA", "TC-026", "(FR-023)",
     "1. Pembagian Kuota, tanggal 27/11/2026, Tampilkan. 2. Centang PKL-001..PKL-200 (usulan ≥ 125/pembesar), lihat kotak \"Belum terbagi\" merah menunjukkan selisih. 3. Coba Simpan Pembagian (simulasi batas).",
     "Bila Σ kuota > SA tanggal (R6): pesan \"Pembagian ditolak: jumlah kuota (...) melebihi SA tanggal ini (...)\"; baris terpotong ditampilkan sebagai terpotong, tombol Simpan nonaktif/diblok."),
    ("PEMBAGIAN KUOTA", "TC-027", "(FR-024)",
     "1. Pembagian Kuota, buka pilihan tanggal, cari tanggal libur (harinya tidak ada di SA, mis. 30/08/2026 Minggu). 2. Pilih tanggal tanpa sa_harian. 3. Centang Pilih Semua, Hitung Ulang.",
     "Pada tanggal tanpa SA: semua kuota 0 (status \"nol\"); SA harian = 0 (23/08 Agustus libur) → semua kuota 0."),
    ("PEMBAGIAN KUOTA", "TC-028", "(FR-025)",
     "1. Pembagian Kuota, tanggal 26/11/2026, Tampilkan. 2. Simpan Pembagian (kolom Terima sudah ada). 3. Buka kembali 26/11: Centang-Centang ulang, Klik Kosongkan, Klik Hitung Ulang tanpa centang. 4. Simpan Pembagian.",
     "Simpan berhasil; baris lama (tanpa centang) dihapus. Simpan selalu menghitung ulang di server; angka dari browser tidak dipercaya."),
    ("PEMBAGIAN KUOTA", "TC-029", "(FR-026)",
     "1. Pembagian Kuota (23/11): ubah usulan PKL-001 dari 25 → 0, isi alasan wajib, Klik Simpan Pembagian. 2. Buka kembali: lihat usulan sudah diubah & status baris akan \"Sesuai usulan\".",
     "Usulan admin tercatat, tercatat di audit log (alasan wajib)."),
    ("JADWAL RUTE", "TC-030", "(FR-027)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Jadwal Rute > pilih tanggal 23/11/2026 > Kirim Notifikasi. 3. Proses WA queue (php artisan queue:work). 4. Periksa status notifikasi di halaman Jadwal Rute.",
     "Semua pangkalan pada rute menerima WA; status ditampilkan: Terkirim / Menunggu / Gagal; Klik Kirim Ulang untuk pesan Gagal."),
    ("JADWAL RUTE", "TC-031", "(FR-028)",
     "1. Admin: Jadwal Rute tanggal 23/11, Klik Kirim Ulang pada baris status Gagal.",
     "Status dari Gagal → Terkirim (atau Ulang baru), status dapat diperiksa dari halaman Jadwal Rute."),
    ("JADWAL HARI INI", "TC-032", "(FR-030)",
     "1. Login Supir (\"supir1\"/\"supir123!\"). 2. Buka http://localhost:8000/supir/jadwal (today).",
     "Daftar jadwal hari ini menampilkan pangkalan dengan kuota terjadwal, urutan kunjungan, link detail."),
    ("JADWAL HARI INI", "TC-033", "(FR-030)",
     "1. Login Supir (\"supir2\"). 2. Arahkan URL langsung ke jadwal milik supir1 (http://localhost:8000/supir/jadwal/{id_jadwal_supir1}).",
     "Akses ditolak: halaman 403 Akses Ditolak berbahasa Indonesia (khusus jadwal milik supir1)."),
    ("REALISASI", "TC-034", "(FR-031)",
     "1. Login Supir (\"supir1\"/\"supir123!\"). 2. /supir/jadwal → klik jadwal 24/11/2026 → detail → Tanda tangan surat jalan sudah ada (checkbox). 3. Isi Tabung Terkirim = 120 → Kirim Realisasi.",
     "Realisasi tersimpan status dikonfirmasi; Sisa Kuota otomatis = 5 (kuota 125 − 120); Admin mendapat notifikasi \"PKL-xxx sisa 5 tabung\"."),
    ("REALISASI", "TC-035", "(FR-032)",
     "1. Supir Jadwal Hari Ini tanggal 24/11 → konfirmasi, isi Tabung Terkirim = 126 (> kuota 125), Kirim Realisasi.",
     "Ditolak: pesan validasi (tabung terkirim tidak boleh melebihi kuota terjadwal); status nonaktif/tidak tersimpan; peringatan merah aktif."),
    ("REALISASI", "TC-036", "(FR-033)",
     "1. Supir → /supir/jadwal (tidak ada jadwal hari ini) → klik jadwal tanggal sebelum hari ini (mis 23/11), konfirmasi, input terkirim.",
     "Ditolak: \"Jadwal hanya dapat dikonfirmasi pada hari jadwal\" (server). Konfirmasi hanya untuk jadwal tanggal hari ini."),
    ("REALISASI", "TC-037", "(FR-032)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. Jadwal Rute > Realisasi > ubah koreksi: ubah Tabung Terkirim (mis. 130 → 125), isi Alasan koreksi. 3. Simpan.",
     "Realisasi status → dikoreksi; sisa kuota dihitung ulang; audit log mencatat nilai lama/baru + alasan."),
    ("REALISASI", "TC-038", "(FR-032)",
     "1. Setelah TC-034 (realisasi dikonfirmasi, sisa > 0): Admin Buka Bell (/admin/notifikasi). 2. Cari notifikasi ke pangkalan itu (pesan \"PKL-xxx sisa N tabung\").",
     "Notifikasi ditampilkan, ditandai sudah dibaca saat diklik; notifikasi admin lain tidak berubah."),
    ("PENALIHAN", "TC-039", "(FR-034)",
     "1. Admin Jadwal Rute tanggal 24/11 (pas TC-034): cari realisasi PKL-001 (sisa 5). 2. Admin /admin/pengalihan > Alihkan: pilih penerima PKL-004, Jumlah 5, buat. 3. Klik Alihkan, proses queue (queue:work).",
     "Pengalihan tersimpan + WhatsApp tambahan kuota terkirim (Status Terkirim setelah queue); pengalihan tidak bisa bertambah melebihi sisa tersedia."),
    ("PENALIHAN", "TC-040", "(FR-035)",
     "1. Admin /admin/pengalihan, Alihkan: penerima PKL-002 (tingkat kapasitas pada tanggal itu pemakaian sudah 125/125), isi Jumlah 5 > kapasitas (0). 2. Coba Alihkan.",
     "Peringatan merah, pengalihan tidak disimpan (kapasitas penerima tidak memadai)."),
    ("AUDIT LOG", "TC-041", "(FR-037)",
     "1. Admin: Pembagian Kuota 26/11: ubah usulan PKL-001 20 → 15, isi alasan \"penyesuaian musim\" → Simpan. 2. Admin: /pemilok/audit-log, cari baris pembagian 26/11; lihat baris audit. 3. Klik Verifikasi Rantai.",
     "Audit log menampilkan pengguna, waktu, aksi, nilai lama/baru, alasan; Verifikasi Rantai → pesan \"Rantai valid\" (hashing OK). Bila satu baris audit diubah langsung di DB (Katalon Database), Verifikasi Rantai menunjuk nomor baris pertama yang tidak cocok; restore via DataUjiSeeder."),
    ("AUDIT LOG", "TC-042", "(FR-039)",
     "1. Login Pemilok (\"pemilok\"/\"pemilok123!\"). 2. /pemilok/audit-log, Klik Verifikasi Rantai.",
     "Sistem menyatakan \"Rantai valid\" (semua baris hash konsisten), klik refresh sesaat lalu ulangi."),
    ("KPI DASHBOARD", "TC-043", "(FR-042)",
     "1. Login Pemilok (\"pemilok\"/\"pemilok123!\"). 2. /kpi: pilih rentang tanggal, lihat Ringkasan (Kuota Terjadwal, Realisasi, Sisa, Pengalihan) & Realisasi per area. 3. Bandingkan dengan KPI-03.",
     "Angka sama dengan kalkulasi manual (KPI-03: Σ tabung_terkirim dalam rentang); Realisasi, Sisa, Pengalihan juga ikut dicek."),
    ("PREDIKSI SES", "TC-044", "(FR-045)",
     "1. Login Pemilok/Admin (\"pemilok\"). 2. /prediksi: pilih pangkalan dengan data realisasi minimal 3 periode (mis. 2026-10, 2026-09, 2026-08), isi alpha default 0.5, Tampilkan.",
     "Prediksi periode berikutnya ditampilkan (bulat), nilai asli MAPE 2 desimal, Moving Average 3 disediakan (kunci), tabel F(1..n+1) & tingkat prediksi ditampilkan."),
    ("PREDIKSI SES", "TC-045", "(FR-046)",
     "1. /prediksi: pilih pangkalan, lihat nilai MAPE terbaik (α terbaik dipilih otomatis dari 0,1–0,9). 2. Catat nilai prediksi F(n+1) & MAPE; bandingkan dengan Moving Average 3.",
     "Lihat baris tabel gridAlpha (α, MAPE, prediksi F) dan hasil prediksi & MAPE SES; pembanding Moving Average 3 tersedia (tersedia: yes)."),
    ("PREDIKSI SES", "TC-046", "(FR-047)",
     "1. /prediksi: lihat prediksi & MAPE; lihat bagan Moving Average 3; perhatikan tidak ada perubahan data kuota setelah prediksi.",
     "Prediksi & MAPE SES tersimpan di halaman; Moving Average 3 ditampilkan sebagai pembanding; tidak ada perubahan kuota terjadi."),
    ("REKAP CSV", "TC-047", "(FR-048)",
     "1. Login Admin (\"admin\"/\"admin123!\"). 2. /admin/rekap, pilih bulan November 2026 (YYYY-MM format), Klik Unduh Rekap.",
     "Berkas CSV (pemisah ;, UTF-8 BOM) ditampilkan/diunduh dalam ≤ 10 detik; angka sama dengan Ringkasan KPI dashboard (Pemilok) pada rentang yang sama."),
    ("REKAP CSV", "TC-048", "(FR-048)",
     "1. /admin/rekap, pilih bulan Agustus–Oktober 2026 (data dummy sebelum SA November), lihat Ringkasan & daftar pangkalan di halaman KPI.",
     "Ringkasan (Kuota Terjadwal, Realisasi, Sisa, Pengalihan) ditampilkan per rentang; daftar pangkalan dengan realisasi sama dengan KPI dashboard."),
]

# ---------------------------------------------------------------------------
# KASUS NFR (11 kasus, TC-049..TC-059) — memetakan FTm 13-SRS.md.
# ---------------------------------------------------------------------------

CASES_NFR = [
    ("KPI DASHBOARD / PERFORMA", "TC-049",
     "Beranda & KPI dashboard tampil ≤ 3 detik (DevTools Network) dengan data uji 116 pangkalan & 6 bulan realisasi (NFR-001, NFR-002, NFR-003)",
     "1. Buka /kpi dengan data uji 116 pangkalan & 6 bulan realisasi (server uji). 2. Payan: Network (DevTools), 5 kali, ambil rata-rata muat halaman. 3. Lihat Ringkasan & daftar pangkalan lgi.",
     "Beranda & KPI dashboard tampil ≤ 3 detik di 5 kali pengukuran (rata-rata Network). Indeks bulan berjalan tersedia."),
    ("KEAMANAN / KATA SANDI", "TC-050",
     "Password bcrypt & akses lintas peran (NFR-004, NFR-005)",
     "1. Login Admin; export DB, baca password hash users.admin → awali dengan $2y$. 2. Lihat Tabel 2.4 Matriks hak akses; coba akses halaman lintas peran (di sini supir → /admin/pangkalan = 403).",
     "Kata sandi disimpan sebagai bcrypt (cost 12) dengan awalan $2y$; akses lintas peran ditolak HTTP 403, tamu dialihkan ke login."),
    ("KEAMANAN / CSRF & XSS", "TC-051",
     "CSRF & XSS (NFR-006, NFR-007, NFR-008)",
     "1. POST/PUT/DELETE tanpa token valid → ditolak (HTTP 419). 2. Isi input dengan <script>alert(1)</script> (XSS) → ditampilkan sebagai teks (e.g. login username). 3. Cek header DevTools (NFR-008): HTTPS, HttpOnly, HttpOnly w/ security headers.",
     "Semua permintaan tanpa token valid ditolak; input XSS ditampilkan sebagai teks; header diperiksa (Content-Security-Policy, X-Frame-Options: DENY, X-Content-Type-Options: nosniff)."),
    ("AUDIT LOG / INTEGRITAS", "TC-052",
     "Integritas audit log (NFR-009)",
     "1. Scenario (FR-039): ubah/hapus/sisip baris di audit_logs (Katalon Database). 2. Buka /pemilok/audit-log > Klik Verifikasi Rantai.",
     "Verifikasi Rantai menunjukkan posisi baris pertama yang tidak cocok (nomor baris pertama & nomor baris). Restore via DataUjiSeeder."),
    ("KPI / ACCURACY", "TC-053",
     "Accuracy kuota (NFR-010)",
     "1. Bandingkan Pembagian Kuota Hasil > Total Kuota (Hitung Ulang) dengan Perhitungan manual (KASUS TEMPEL KuotaRuleEngineTest/hasil Aneka). 2. Lihat tanpa pokok status yang harus ada (Sesuai usulan/Dipotong batas 125/hari).",
     "Hasil pembagian kuota sama dengan hitungan manual pada 100% kasus uji (KASUS TEMPEL: jatah&usulan PKL-001 75/25, PKL-002 392/130→125, PKL-003 421/140 melampaui standar)."),
    ("SES / ACCURACY", "TC-054",
     "Accuracy SES (NFR-011)",
     "1. Bandingkan nilai SES & MAPE & MA3 (Pembagian /prediksi) dengan hasil contoh Tabel C.2 (hampir-approach); catat nilai MAPE 4 desimal.",
     "Nilai SES, MAPE, α terbaik, MAPE Moving Average sama dengan contoh hingga 2 desimal; perhatikan apa adanya (Tabel C.2 rata-rata MPE 3,5392%).\n"),
    ("WA / RELIABILITY", "TC-055",
     "Reliability WhatsApp (NFR-012)",
     "1. Ambil screenshot jumlah notifikasi Terkirim di Jadwal Rute pada jendela 11–17 Desember 2026;Ujikan retry otomatis maks 3 kali.",
     "≥ 95% pesan WhatsApp Terkirim (wajib lihat 'Terkirim' di halaman Jadwal Rute)."),
    ("DATA BACKUP", "TC-056",
     "Backup otomatis & R-05 (NFR-013, R-05)",
     "1. Simulasi cadangan otomatis (Katalon Service) → panHan. Restore dari cadangan 1x di server uji. 2. Periksa Pemilok sudah dapat melihat log cadangan otomatis setiap hari.",
     "Basis data dicadangkan otomatis setiap hari; pemulihan dari cadangan diuji minimal sekali."),
    ("COMPATIBILITY", "TC-057",
     "Kompatibilitas 360px & pembagian supir (NFR-014)",
     "1. Buka /supir/jadwal di DevTools Responsive 360px: lihat tabel tanpa geser horizontal. 2. Lihat semua label teks berbahasa Indonesia & warna status disertai teks.",
     "Halaman Supir terbaca tanpa horizontal scroll pada layar 360 px; status batas Tampilan punya teks (Sesuai usulan, Dipotong batas 125/hari, Besar: melampaui batas standar)."),
    ("USABILITY", "TC-058",
     "Usability Suir (NFR-015)",
     "1. Simulasi sebagai Supir: buka /supir/jadwal → klik jadwal hari ini → detail → Konfirmasi realisasi → masukkan terkirim → klik Kirim Realisasi.",
     "Selesai konfirmasi realisasi satu pangkalan ≤ 1 menit tanpa pelatihan khusus; semua teks antarmuka berbahasa Indonesia; setiap warna status disertai teks."),
    ("MAINTAINABILITY", "TC-059",
     "Maintainabiliti (NFR-016), Portabilitas (NFR-017)",
     "1. Review logik abis Service/ yang dipisahkan dari controller & AC FR diselingonup ada test otomatis PHPUnit. 2. Deploy aplikasi ke server uji, lihat jalan di HTTP/HTTPS (PHP 8.3+, Laravel 13).",
     "Logika bisnis di kelas Service terpisah; setiap acceptance criteria FR memiliki test otomatis; aplikasi berjalan di PHP 8.3+ Laravel 13 MySQL 8/MariaDB 10.6+ di shared hosting tanpa build front-end (semua asset di public/)."),
]

HEADERS = ["STORY", "TC_ID", "TEST SUMMARY", "ACTION STEP", "EXPECTED RESULT", "ACTUAL RESULT", "STATUS"]
ALL_CASES = CASES + CASES_NFR


def hitung_baris():
    return len(ALL_CASES)


def buat_xlsx(path="docs/docs12-test-case.xlsx"):
    wb = openpyxl.Workbook()
    ws = wb.active
    ws.title = "Kasus Uji"

    bold = Font(bold=True, color="FFFFFF")
    header_fill = PatternFill("solid", fgColor="1F5B8A")
    wrap = Alignment(wrap_text=True, vertical="top")

    for col, header in enumerate(HEADERS, start=1):
        cell = ws.cell(row=1, column=col, value=header)
        cell.font = bold
        cell.fill = header_fill
        cell.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)

    border = Border(left=Side(style="thin", color="E0E0E0"), right=Side(style="thin", color="E0E0E0"),
                    top=Side(style="thin", color="E0E0E0"), bottom=Side(style="thin", color="E0E0E0"))

    for i, (story, tc_id, summary, steps, expected) in enumerate(ALL_CASES, start=2):
        for col, val in enumerate([story, tc_id, summary, steps, expected, "Belum diuji", "Belum diuji"], start=1):
            cell = ws.cell(row=i, column=col, value=val)
            cell.alignment = wrap
            cell.border = border

    ws.freeze_panes = "A2"
    widths = {1: 20, 2: 12, 3: 45, 4: 80, 5: 50, 6: 40, 7: 60}
    for col, width in widths.items():
        ws.column_dimensions[get_column_letter(col)].width = width
    ws.row_dimensions[1].height = 40

    wb.save(path)
    return path


def buat_md(path="docs/docs12-test-case.md"):
    baris = []
    baris.append("| STORY | TC_ID | TEST SUMMARY | ACTION STEP | EXPECTED RESULT | ACTUAL RESULT | STATUS |")
    baris.append("| --- | --- | --- | --- | --- | --- | --- |")
    for story, tc_id, summary, steps, expected in ALL_CASES:
        steps_md = steps.replace("\n", "<br>")
        expected_md = expected.replace("\n", "<br>")
        baris.append(f"| {story} | {tc_id} | {summary} | {steps_md} | {expected_md} | Belum diuji | Belum diuji |")
    with open(path, "w", encoding="utf-8") as f:
        f.write("\n".join(baris) + "\n")
    return path


if __name__ == "__main__":
    assert hitung_baris() == 59, f"Jumlah kasus harus 59 (48 FR + 11 NFR), ditemukan {hitung_baris()}"
    buat_xlsx()
    print(f"Berhasil menulis docs/docs12-test-case.xlsx dengan {hitung_baris()} kasus (48 FR + 11 NFR).")
    md = buat_md()
    print(f"Berhasil menulis {md} dengan {hitung_baris()} kasus.")
