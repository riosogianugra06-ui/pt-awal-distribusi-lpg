# 10 — Pengujian

Pengujian di proposal: *Black-Box Testing*, uji akses lintas peran, verifikasi rantai audit log, uji RBR terhadap hitungan manual,
uji akurasi SES (MAPE), uji batas harian dan bulanan, dan uji pesan WhatsApp. Semuanya diotomatiskan dengan PHPUnit
sebisa mungkin, lalu dilengkapi uji manual (black-box) saat UAT.

## Menjalankan

```bash
php artisan test                      # semua
php artisan test --filter=Kuota       # sebagian
php artisan test --parallel           # lebih cepat (opsional)
```

Database test: buat database `elpiji_asm_test` (MySQL, agar sama dengan produksi) dan file `.env.testing`:

```dotenv
APP_ENV=testing
DB_DATABASE=elpiji_asm_test
QUEUE_CONNECTION=sync
WA_DRIVER=log
AUDIT_HMAC_KEY=0000000000000000000000000000000000000000000000000000000000000001
```

Test memakai trait `RefreshDatabase`.

## Daftar test wajib

| File | Isi | Kaitan |
|---|---|---|
| Unit/KuotaRuleEngineTest | Tabel contoh lengkap + kasus tambahan (docs/03 bagian 3), semua kriteria US-04 | KPI-01 = 100% |
| Unit/SesServiceTest | Angka contoh SES/MAPE/alpha terbaik/MA3, data < 3 periode | KPI-09 |
| Unit/AuditLoggerTest | Hash berantai, normalisasi urutan kunci, kunci kosong | KPI-07 |
| Unit/KpiServiceTest | Rasio ambil 98,9%, hari penuh 3 dari 4, indeks saran, status Lewat | US-10 |
| Feature/LoginTest | Berhasil, gagal generik, nonaktif, throttle | US-01 |
| Feature/AksesPeranTest | Seluruh matriks 403 di docs/06 bagian 1 + kepemilikan jadwal supir | KPI-08 = 100% |
| Feature/DataMasterTest | Validasi WA, audit perubahan indeks, nonaktif bukan hapus | US-02 |
| Feature/SuratAlokasiTest | Total cocok/tidak, validasi, penambahan dengan alasan | US-03 |
| Feature/PembagianKuotaTest | Simpan, R6 ditolak, alasan wajib, kunci bila ada realisasi, waktu < 10 s untuk 116 pangkalan | US-04, KPI-02 |
| Feature/JadwalRuteTest | Kuota 0 tidak dijadwalkan, 1 kuota 1 jadwal | US-05 |
| Feature/NotifikasiWaTest | Mode otomatis: Http::fake sukses, gagal permanen, timeout/retry, kirim ulang, tanpa duplikasi, token tidak bocor | US-05, KPI-05 |
| Feature/ManualWaTest | Mode manual: membuat antrian tanpa dispatch job, tautan `wa.me` dengan pesan terisi, tandai satuan/massal, idempotensi, pembatasan tanggal, notifikasi tambahan kuota, dan penolakan kirim ulang | US-05, US-08, KPI-05 |
| Feature/RealisasiTest | 125−120 = 5, terkirim > kuota ditolak, ttd wajib, notifikasi admin | US-07 |
| Feature/PengalihanTest | 120+5 aman, 122+5 ditolak, bulanan, lintas area, besar | US-08 |
| Feature/AuditChainTest | 5 skenario manipulasi terdeteksi + posisi | US-12, KPI-07 |
| Feature/PrediksiTest | Halaman menampilkan prediksi/MAPE; pesan data belum cukup | US-11 |
| Feature/RekapTest | Angka CSV = KPI; waktu < 10 s | US-13 |
| Feature/KeamananInputTest | XSS ter-escape, SQL injection tidak berefek, tanpa CSRF 419 | Cyber |

## Uji manual (black-box) saat UAT 11–17 Desember 2026

Buat tabel di laporan dengan kolom: ID, skenario, langkah, data uji, hasil yang diharapkan, hasil aktual, status.
Minimal satu skenario per kriteria penerimaan US-01 s.d. US-13. Tambahkan:

- Supir memakai ponsel asli (Android, Chrome) lebar 360 px.
- Mode WhatsApp manual: gunakan nomor uji, tekan **Buka WhatsApp**, pastikan nomor dan pesan terisi, tekan **Kirim** di WhatsApp, lalu **Tandai terkirim**. Uji juga **Tandai Semua Terkirim** dan pastikan status berubah menjadi **Terkirim**.
- Pengiriman WhatsApp otomatis bila gateway tersedia: hitung terkirim ÷ dijadwalkan (target ≥ 95%).
- Waktu buka beranda dan KPI (DevTools → Network) ≤ 3 detik.
- Bandingkan hasil pembagian kuota satu hari dengan hitungan manual admin di Excel (target sama 100%).
- Pemilik menjalankan Verifikasi Rantai sebelum dan sesudah tim penguji mengubah satu baris lewat phpMyAdmin.

## Uji akurasi SES (laporan E-Bisnis)

1. Ambil deret realisasi bulanan per pangkalan.
2. Pakai periode terakhir sebagai data uji: hitung prediksi dari periode sebelumnya, bandingkan dengan aktual.
3. Laporkan per pangkalan: α terbaik, MAPE SES, MAPE MA3, prediksi vs aktual. Simpulkan apa adanya.
