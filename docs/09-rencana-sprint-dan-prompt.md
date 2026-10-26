# 09 — Rencana Sprint dan Prompt Siap Salin

Kerjakan **berurutan**. Setiap langkah: salin prompt → biarkan AI bekerja → jalankan `php artisan test` →
coba di browser → `git commit`. Jangan lompat langkah; modul belakang bergantung pada modul depan.

Jadwal mengikuti proposal: Sprint 1 (21 Okt–3 Nov), Sprint 2 (4–17 Nov), Sprint 3 (18 Nov–1 Des), Sprint 4 (2–10 Des),
UAT 11–17 Des, Expo 18 Des 2026.

| Langkah | Isi | PJ utama |
|---|---|---|
| 0 | Persiapan lingkungan (manual) | Semua |
| 1.1–1.7 | Fondasi, database, login & RBAC, audit log, data master, akun, data demo | Ariel, Fikri, Rio |
| 2.1–2.5 | Input SA, mesin RBR, pembagian kuota, jadwal rute, jadwal supir | Rio, Fikri |
| 3.1–3.3 | WhatsApp, konfirmasi realisasi, pengalihan | Rio |
| 4.1–4.5 | KPI, prediksi SES, audit log & verifikasi, rekap, pengujian terpadu | Rio, Fikri, Ariel |
| 5 | Deploy (lihat `11-deploy-hosting.md`) | Semua |

---

## Langkah 0 — Persiapan dengan XAMPP (tanpa AI)

Lingkungan tim: **XAMPP (Control Panel v3.3.0) dengan PHP 8.3** + MariaDB bawaan XAMPP + phpMyAdmin.
Laravel 13 butuh PHP 8.3 ke atas, dan MariaDB XAMPP (10.4) didukung Laravel (minimal 10.3).

### 0.1 Pastikan PHP yang dipakai terminal adalah PHP XAMPP

Buka **Command Prompt / terminal VS Code** (bukan hanya Shell XAMPP) lalu jalankan:

```bash
php -v          # harus PHP 8.3.x
where php       # sebaiknya C:\xampp\php\php.exe
```

Bila `php` tidak dikenal atau versinya berbeda: tambahkan `C:\xampp\php` ke **Environment Variables → Path** (paling atas),
tutup lalu buka lagi terminal.

### 0.2 Aktifkan ekstensi PHP

Buka XAMPP Control Panel → tombol **Config** di baris Apache → **PHP (php.ini)**. Pastikan baris berikut **tidak** diawali `;`
(hapus titik koma bila ada), lalu simpan dan **Stop/Start Apache**:

```ini
extension=curl
extension=fileinfo
extension=intl
extension=mbstring
extension=openssl
extension=pdo_mysql
extension=zip
extension=sodium
```

Cek dengan `php -m` — nama-nama di atas harus muncul (`bcmath`, `ctype`, `tokenizer`, `xml` biasanya sudah aktif).

### 0.3 Pasang Composer dan Git

- Composer: unduh **Composer-Setup.exe** dari getcomposer.org; saat ditanya lokasi PHP pilih `C:\xampp\php\php.exe`.
  Cek: `composer -V`.
- Git: unduh dari git-scm.com. Cek: `git --version`.

### 0.4 Buat proyek Laravel 13

Buat di folder kerja biasa (misalnya `D:\proyek`), **tidak perlu** di `htdocs`, karena saat pengembangan kita memakai `php artisan serve`.

```bash
composer create-project laravel/laravel elpiji-asm "^13.0"
cd elpiji-asm
git init && git add . && git commit -m "Proyek Laravel 13 kosong"
```

### 0.5 Hubungkan ke database XAMPP (database dibuat otomatis oleh Laravel)

1. Di XAMPP Control Panel jalankan **Apache** dan **MySQL**.
2. Ubah bagian database di `.env` (bawaan XAMPP: user `root`, tanpa password):
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=elpiji_asm
   DB_USERNAME=root
   DB_PASSWORD=
   ```
   Lengkapi variabel lain sesuai `docs/05-arsitektur.md` bagian `.env` (timezone, queue, session, WA_DRIVER=log).
   Buat `AUDIT_HMAC_KEY`: `php -r "echo bin2hex(random_bytes(32));"` lalu tempel ke `.env`.
3. Jalankan:
   ```bash
   php artisan migrate
   ```
   Bila muncul pertanyaan *"The database 'elpiji_asm' does not exist … Would you like to create it?"* jawab **yes**.
   Laravel membuat database (utf8mb4) dan tabel bawaan. Cek di http://localhost/phpmyadmin.
4. Tabel-tabel sistem (pangkalan, kuota_harian, audit_logs, dll.) dibuat nanti oleh AI di **Prompt 1.2** sebagai file migration,
   lalu dijalankan lagi dengan `php artisan migrate`. **Jangan membuat atau mengubah tabel manual di phpMyAdmin**;
   phpMyAdmin cukup untuk melihat isi data. Perubahan struktur selalu lewat migration agar sama persis di hosting.

Perintah database yang sering dipakai:

| Perintah | Fungsi |
|---|---|
| `php artisan migrate` | Membuat tabel yang belum ada (aman, tidak menghapus data) |
| `php artisan migrate:status` | Melihat migration mana yang sudah dijalankan |
| `php artisan db:seed --class=DemoSeeder` | Mengisi data contoh (setelah Prompt 1.7) |
| `php artisan migrate:fresh --seed` | **Menghapus semua tabel** lalu membuat ulang + isi demo. Hanya di laptop. |
| `php artisan db:show` | Ringkasan database dan tabel |

Database untuk test otomatis: buat juga `elpiji_asm_test` dengan cara yang sama (`.env.testing`, lihat `docs/10-pengujian.md`),
atau buat kosong lewat phpMyAdmin → New → nama `elpiji_asm_test`, collation `utf8mb4_unicode_ci`.

### 0.6 Salin paket panduan dan aset

1. Salin `AGENTS.md` ke root proyek dan folder `docs/` ke root. (Claude Code: buat `CLAUDE.md` berisi `@AGENTS.md`.)
2. Unduh **Chart.js 4.x** (`chart.umd.min.js`) ke `public/vendor/chartjs/`. Pastikan folder `docs/ui/` (prototipe, screenshot,
   wireframe) ikut tersalin. Buka `docs/ui/prototipe.html` di browser supaya kamu sendiri tahu tampilan yang dituju.
3. `php artisan serve` → buka http://localhost:8000 → halaman Laravel tampil. Commit.

Masalah umum XAMPP:

- **MySQL tidak mau Start** (port 3306 dipakai aplikasi lain): ubah port di `my.ini` (Config MySQL) menjadi 3307 dan `DB_PORT=3307`.
- **`could not find driver`**: `extension=pdo_mysql` belum aktif di php.ini yang dipakai terminal (`php --ini` untuk melihat file mana).
- **`Access denied for user 'root'`**: password root pernah diubah; isi `DB_PASSWORD` sesuai.
- **Composer lambat/gagal unzip**: pastikan `extension=zip` aktif.

---

## SPRINT 1

### Prompt 1.1 — Fondasi tampilan dan konfigurasi

```text
Baca AGENTS.md, docs/05-arsitektur.md, docs/06-keamanan.md bagian 5, dan docs/07-antarmuka.md.
Lihat docs/ui/screenshot/01-login.png, 02-admin-beranda.png, 07-supir-jadwal-hari-ini-360px.png dan baca docs/ui/prototipe.html
(fungsi render(), loginHTML()) untuk struktur topbar, sidebar, dan tampilan supir.
Kerjakan fondasi saja (belum ada fitur):
1. Set timezone Asia/Jakarta dan locale id dari .env; publish file lang dan terjemahkan lang/id/validation.php untuk aturan yang umum (required, integer, min, max, unique, date, in, confirmed, regex).
2. Buat config/kuota.php, config/audit.php, config/whatsapp.php sesuai docs.
3. Salin docs/ui/prototipe.css menjadi public/css/app.css. Buat layout Blade yang meniru prototipe: layouts/guest (.loginwrap),
   layouts/app (.top + .shell > .side + .main, menu sesuai tabel menu per peran), layouts/supir (.top + .phonewrap > .phone).
   Hapus pemanggilan @vite. Tanpa Bootstrap.
4. Buat komponen Blade sesuai docs/07 bagian kelas komponen: x-stat, x-status, x-box, x-tabel, x-tabel-kosong, x-dialog-alasan.
   Buat juga halaman contoh sementara /dev/ui (hanya APP_ENV=local) yang menampilkan semua komponen agar bisa dibandingkan dengan prototipe.
5. Buat middleware SecurityHeaders dengan CSP sesuai docs dan daftarkan di bootstrap/app.php.
6. Buat halaman error 403, 404, 419, 429, 500 berbahasa Indonesia.
7. Bandingkan tampilan layout dengan screenshot; harus sama (warna, ukuran topbar 52 px, sidebar 224 px).
Jangan membuat route fitur. Tulis ringkasan file yang dibuat.
```

### Prompt 1.2 — Migrasi dan model

```text
Baca docs/04-database.md dengan teliti. Buat migrasi untuk SEMUA tabel sesuai urutan migrasi di dokumen itu,
dengan nama tabel, primary key, tipe kolom, enum, unique, index, dan foreign key (ON DELETE RESTRICT) persis seperti dokumen.
Ubah migrasi users bawaan (id_user, username, role, status, dll). Tambahkan tabel notifications.
Buat model Eloquent untuk setiap tabel: set $table, $primaryKey, $fillable eksplisit, $casts (tanggal, boolean, password hashed, JSON),
dan semua relasi dari tabel Relasi dengan foreign key ditulis eksplisit.
Model AuditLog: tanpa updated_at, lempar exception bila record yang sudah ada di-update atau di-delete.
Insert baris audit_chain_head id=1 lewat migrasi.
Jalankan php artisan migrate di lokal dan pastikan sukses. Buat test sederhana yang memastikan semua tabel ada.
```

### Prompt 1.3 — Login, RBAC, beranda, akun pemilik

```text
Baca docs/02-fitur-dan-user-story.md (US-01, US-14) dan docs/06-keamanan.md bagian 1 dan 2.
Buat:
1. LoginController (form login, proses login dengan username, status aktif, regenerate session, pesan gagal generik
   "Username atau kata sandi salah", rate limiter 'login' 5 per menit), logout.
2. Middleware EnsureRole alias 'role' dan daftarkan.
3. BerandaController yang menampilkan beranda sesuai peran (admin/pemilik di layouts.app, supir diarahkan ke /supir/jadwal).
4. Kerangka grup route untuk admin, supir, pemilik, dan admin+pemilik sesuai docs/05-arsitektur.md, masing-masing
   dengan satu halaman placeholder agar bisa dites.
5. ProfilController untuk ganti kata sandi sendiri (wajib sandi lama, min 8, konfirmasi).
6. Command php artisan app:buat-pemilik yang menanyakan nama, username, kata sandi secara interaktif.
7. Feature test: LoginTest (berhasil, salah sandi, akun nonaktif, throttle 429) dan AksesPeranTest yang menguji
   SELURUH matriks di docs/06-keamanan.md bagian 1 (403 untuk peran yang tidak berhak, redirect login untuk tamu).
```

### Prompt 1.4 — Audit log berantai (inti Cyber Security)

```text
Baca docs/06-keamanan.md bagian 3 dengan sangat teliti, termasuk normalisasi.
Tulis TEST TERLEBIH DAHULU di tests/Unit/AuditLoggerTest.php dan tests/Feature/AuditChainTest.php:
- mencatat 10 log berturut-turut menghasilkan seq 1..10 dan hash berantai benar;
- urutan kunci data_lama/data_baru yang berbeda tetap menghasilkan hash yang sama;
- verifikasi "Rantai valid" bila tidak diubah;
- 5 skenario KPI-07 (ubah isi, hapus baris tengah, sisip baris, hapus baris terakhir, hash dihitung ulang tanpa kunci)
  semuanya terdeteksi beserta nomor barisnya (ubah DB langsung lewat DB::table di test);
- AUDIT_HMAC_KEY kosong -> exception.
Lalu implementasikan App\Services\Audit\AuditLogger dan AuditChainVerifier, serta command audit:verify dan audit:anchor.
Daftarkan audit:anchor di scheduler harian 23:55.
```

### Prompt 1.5 — Data master

```text
Baca US-02 di docs/02-fitur-dan-user-story.md, tabel pangkalan/armada/users di docs/04-database.md,
dan bagian "03 Data Master" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/03-admin-data-master.png, docs/ui/wireframe/03-admin-data-master.png, prototipe SCREENS.master.
Buat CRUD Pangkalan, Supir (sekaligus akun role supir), dan Armada untuk admin, dengan FormRequest:
- nomor WA dinormalisasi ke 62xxxxxxxxxx dan divalidasi regex ^62[0-9]{8,13}$;
- kode_pangkalan unik format PKL-001; indeks 0..1 enam desimal; frekuensi_kirim 1..7;
- perubahan indeks, frekuensi_kirim, atau pangkalan_besar wajib alasan dan dicatat AuditLogger dalam transaksi;
- hapus data yang sudah punya riwayat -> ubah status nonaktif, bukan delete;
- satu supir hanya satu armada.
Daftar pangkalan: pencarian kode/nama, filter area, paginasi 25, badge Besar.
Feature test untuk kriteria US-02 dan pencatatan audit log.
```

### Prompt 1.6 — Kelola akun admin oleh pemilik

```text
Baca US-14 di docs/02-fitur-dan-user-story.md. Buat Pemilik\PenggunaController: daftar akun admin, tambah,
aktifkan/nonaktifkan, reset kata sandi (tampilkan sandi sementara acak sekali saja). Perubahan role/status dicatat audit log.
Test: hanya pemilik yang bisa; admin nonaktif tidak bisa login.
```

### Prompt 1.7 — Data demo

```text
Buat DemoSeeder sesuai docs/04-database.md bagian Seeder. Seeder harus menolak berjalan bila APP_ENV=production.
Isi realisasi historis 6 bulan (Mei–Oktober 2026) untuk semua pangkalan lewat kuota_harian, jadwal_rute, realisasi
agar KPI dan SES bisa dicoba. Seeder demo tidak perlu menulis audit log.
Pastikan Σ indeks seluruh pangkalan = 1,000000 (selisih pembulatan ditaruh di pangkalan terakhir).
Pangkalan PKL-001 s.d. PKL-006 memakai indeks, frekuensi, dan penanda besar dari contoh di docs/03-aturan-bisnis.md bagian 3
(test unit tetap memakai fixture sendiri, tidak bergantung pada seeder).
SA demo yang belum dibagi: "Reguler Minggu I November 2026", 2–7 November 2026 @3.080 (total 18.480), agar bisa langsung dicoba di halaman pembagian.
```

**Review Sprint 1**: login tiga peran, coba buka halaman peran lain (harus 403), ubah indeks pangkalan → cek baris audit log,
jalankan `php artisan audit:verify`.

---

## SPRINT 2

### Prompt 2.1 — Input SA

```text
Baca US-03 dan docs/03-aturan-bisnis.md bagian 4, serta "04 Input SA" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/04-admin-input-sa.png dan 04b-admin-input-sa-total-tidak-cocok.png, wireframe 04, prototipe SCREENS.inputsa.
Buat SuratAlokasiController + SuratAlokasiService:
- form header SA + tabel tanggal dalam masa berlaku (Minggu tidak ditampilkan default, bisa ditambah);
- JS public/js/input-sa.js menghitung total langsung dan menonaktifkan Simpan bila tidak sama dengan total dokumen;
- server memvalidasi ulang semua aturan (total harus sama, jumlah >= 0, tanggal dalam periode, nomor_sa unik);
- simpan header + sa_harian dalam transaksi + audit log;
- halaman detail SA dengan aksi "Tambah jumlah" per tanggal (alasan wajib, total_alokasi ikut berubah,
  tidak boleh lebih kecil dari kuota yang sudah dibagi, audit log nilai lama/baru).
Feature test untuk seluruh kriteria US-03.
```

### Prompt 2.2 — Mesin RBR (test dulu)

```text
Baca docs/03-aturan-bisnis.md bagian 1, 2, dan 3 SANGAT teliti.
Langkah 1: tulis tests/Unit/KuotaRuleEngineTest.php yang memuat SEMUA angka pada tabel "Contoh lengkap" dan "Kasus tambahan"
serta seluruh kriteria US-04. Jalankan dan pastikan test gagal.
Langkah 2: implementasikan App\Services\Kuota\KuotaRuleEngine::hitungKuota() sebagai fungsi murni (tidak menyimpan),
dan App\Services\Kuota\BatasPangkalanService::totalBulanBerjalan(). Gunakan aritmetika integer untuk ROUND(indeks x W)
seperti di catatan implementasi. Kembalikan objek hasil berisi per baris: id_pangkalan, jatah, usulan, kuota, status, terpotong,
serta ringkasan total, terpotong, belum terbagi, bolehSimpan.
Langkah 3: jalankan test sampai hijau. Jangan ubah angka di test.
```

### Prompt 2.3 — Halaman pembagian kuota

```text
Baca bagian "05 Pembagian Kuota" di docs/07-antarmuka.md (desain: docs/ui/screenshot/05-admin-pembagian-kuota.png,
wireframe 05, prototipe SCREENS.pembagian) dan pola transaksi di docs/05-arsitektur.md.
Buat PembagianKuotaController + PembagianKuotaService:
- halaman memilih sa_harian, tabel 116 pangkalan aktif dengan checkbox Terima, filter area, pencarian, Pilih semua/Kosongkan;
- endpoint POST hitung (JSON) memanggil KuotaRuleEngine untuk pratinjau;
- endpoint POST simpan menghitung ulang di server, menolak bila R6 gagal, bila ada usulan manual tanpa alasan,
  atau bila kuota pangkalan sudah punya realisasi; menyimpan kuota_harian + audit log dalam satu transaksi;
- pangkalan yang dibatalkan centangnya dan belum punya jadwal dihapus kuotanya (aksi hapus tercatat audit log);
- JS public/js/pembagian-kuota.js: centang, filter, hitung ulang via fetch, badge status, nonaktifkan tombol Simpan sesuai docs.
Uji performa: hitung + simpan 116 pangkalan harus < 10 detik (buat test yang mengukur waktu).
Feature test: simpan berhasil, R6 ditolak, alasan wajib, kuota terkunci bila sudah ada realisasi, audit log tercatat.
```

### Prompt 2.4 — Jadwal rute (tanpa WhatsApp dulu)

```text
Baca US-05 dan "06 Jadwal Rute dan Notifikasi" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/06-admin-jadwal-rute-notifikasi.png, wireframe 06, prototipe SCREENS.jadwal.
Buat JadwalRuteController + JadwalRuteService: pilih tanggal dan armada, tambahkan kuota (> 0, belum dijadwalkan)
ke rute, atur urutan naik/turun, simpan jadwal_rute dalam transaksi + audit log. Satu kuota hanya satu jadwal.
Kolom status WhatsApp ditampilkan tetapi tombol kirim dibuat di langkah 3.1.
Feature test: kuota 0 tidak bisa dijadwalkan, kuota tidak bisa masuk dua rute, urutan unik per armada per tanggal.
```

### Prompt 2.5 — Jadwal hari ini untuk supir

```text
Baca US-06 dan "07 Supir (ponsel)" di docs/07-antarmuka.md (desain: docs/ui/screenshot/07-supir-jadwal-hari-ini-360px.png,
wireframe 07, prototipe SCREENS.supir), serta policy di docs/06-keamanan.md bagian 1.
Buat Supir\JadwalSayaController dan JadwalRutePolicy. Supir hanya melihat jadwal armada miliknya untuk hari ini,
urut urutan_kunjungan, layout supir satu kolom, terbaca di 360 px.
Feature test: supir A tidak melihat jadwal supir B; akses langsung URL jadwal supir B -> 403.
```

**Review Sprint 2**: input SA baru, bagi kuota SA demo November dan cek PKL-001 s.d. PKL-003 sesuai rumus di docs/03
(PKL-001 usulan 25, PKL-002 dipotong 125, PKL-003 besar 140); susun rute;
login sebagai supir di ponsel (atau mode responsif browser 360 px).

---

## SPRINT 3

### Prompt 3.1 — WhatsApp Gateway

```text
Baca docs/08-notifikasi-whatsapp.md seluruhnya.
Buat interface WhatsAppGateway, LogGateway, FonnteGateway, PesanTemplate, job KirimNotifikasiWa (tries 3, backoff 30 dan 120,
gagal permanen tanpa retry), dan NotifikasiWaController (Kirim Notifikasi untuk satu tanggal/armada, Kirim Ulang per pesan,
endpoint JSON status untuk polling tiap 10 detik). Binding gateway berdasarkan config('whatsapp.driver').
Jadwalkan queue:work --stop-when-empty tiap menit di routes/console.php.
Token tidak boleh tercatat di mana pun. Feature test dengan Http::fake() untuk sukses, gagal permanen, timeout, kirim ulang.
```

### Prompt 3.2 — Konfirmasi realisasi oleh supir

```text
Baca US-07 dan docs/03-aturan-bisnis.md bagian 5. Desain: docs/ui/screenshot/07b-supir-konfirmasi-realisasi-360px.png.
Buat Supir\KonfirmasiRealisasiController + RealisasiService:
- form konfirmasi (centang tanda tangan surat jalan, jumlah terkirim, sisa dihitung otomatis di JS public/js/konfirmasi.js);
- server: policy (jadwal milik supir, tanggal hari ini), ttd wajib, 0 <= terkirim <= kuota, belum pernah dikonfirmasi;
- simpan realisasi + audit log dalam transaksi; bila sisa > 0 kirim Notification database SisaKuotaTersedia ke semua admin aktif;
- lonceng notifikasi di topbar admin menampilkan jumlah belum dibaca.
Feature test untuk seluruh kriteria US-07.
```

### Prompt 3.3 — Realisasi (admin) dan pengalihan

```text
Baca US-08 dan docs/03-aturan-bisnis.md bagian 6, serta "08 Realisasi dan Pengalihan" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/08-admin-realisasi-pengalihan.png dan 08b-admin-pengalihan-melampaui-batas.png, wireframe 08, prototipe SCREENS.pengalihan.
Buat:
1. Admin\RealisasiController: daftar realisasi per tanggal, koreksi dengan alasan (status dikoreksi, audit log).
2. Admin\PengalihanController + PengalihanService: daftar sisa tersedia, endpoint JSON cek batas penerima,
   simpan pengalihan (validasi ulang di server, transaksi, audit log), lalu antrekan WhatsApp tambahan_kuota ke penerima.
Gunakan BatasPangkalanService untuk perhitungan batas.
Feature test memakai contoh di docs/03 bagian 6 (aman 120+5, ditolak 122+5), sisa tersedia, penerima != asal, lintas area boleh,
pangkalan besar tidak dibatasi tetapi diberi label.
```

**Review Sprint 3**: set `WA_DRIVER=fonnte` dengan nomor uji, kirim jadwal, cek WhatsApp masuk; konfirmasi realisasi 120 dari 125;
alihkan 5 tabung; cek audit log.

---

## SPRINT 4

### Prompt 4.1 — KPI dashboard

```text
Baca US-10, docs/03-aturan-bisnis.md bagian 7, dan "09 KPI Dashboard" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/09-kpi-dashboard.png, wireframe 09, prototipe SCREENS.kpi.
Buat KpiService (query agregat efisien, tanpa N+1) dan KpiController untuk admin+pemilik:
kartu ringkasan, realisasi per area (Chart.js), tabel per pangkalan (rasio ambil 30 hari, hari penuh x dari y,
indeks saran 3 bulan vs indeks sekarang, status Normal/Lewat), filter tanggal dan area. Tombol "Pakai indeks saran" hanya untuk admin,
membuka form ubah pangkalan terisi indeks saran (simpan tetap lewat form dengan alasan).
Data untuk grafik dikirim via <script type="application/json">, JS di public/js/kpi.js.
Unit test KpiServiceTest dengan contoh 470/475 = 98,9% dan hari penuh 3 dari 4. Halaman harus tampil < 3 detik dengan data demo.
```

### Prompt 4.2 — Prediksi SES

```text
Baca US-11 dan docs/03-aturan-bisnis.md bagian 8 SANGAT teliti.
Langkah 1: tulis tests/Unit/SesServiceTest.php memakai SEMUA angka contoh (F tiap periode, MAPE, prediksi, alpha terbaik 0,1,
MAPE MA3 3,0739, data kurang dari 3 periode). Pastikan gagal.
Langkah 2: implementasikan SesService (ses, mape, gridAlpha, movingAverage3, deretAktual per pangkalan per periode bulanan/mingguan
dari realisasi + pengalihan masuk, hanya periode yang sudah selesai).
Langkah 3: PrediksiController + halaman sesuai docs/07 bagian 10 (desain: docs/ui/screenshot/10-prediksi-ses.png, wireframe 10, prototipe SCREENS.ses) (pilih pangkalan, periode, alpha, grafik aktual vs prediksi, kartu prediksi,
MAPE terpilih, alpha terbaik, MAPE MA3, pesan data belum cukup). Prediksi tidak menyimpan dan tidak mengubah kuota.
```

### Prompt 4.3 — Halaman audit log dan verifikasi

```text
Baca US-12 dan "12 Audit Log" di docs/07-antarmuka.md.
Desain: docs/ui/screenshot/12-pemilik-audit-log-valid.png dan 12b-pemilik-audit-log-terputus.png, wireframe 12, prototipe SCREENS.audit.
Buat Pemilik\AuditLogController: tabel audit log (filter tanggal/pengguna/tabel, paginasi 50, ringkasan lama -> baru),
tombol Verifikasi Rantai yang memanggil AuditChainVerifier dan menampilkan hasil hijau/merah serta menyorot baris pertama yang putus.
Tampilkan juga isi baris terakhir file anchor. Test: hanya pemilik; hasil valid dan hasil terputus tampil benar.
```

### Prompt 4.4 — Rekap bulanan

```text
Baca US-13 dan docs/03-aturan-bisnis.md bagian 9. Buat RekapBulananService dan Admin\RekapController yang mengunduh CSV
(pemisah titik koma, UTF-8 BOM) sesuai kolom di docs. Pakai streamed response. Test: jumlah di CSV sama dengan KpiService
untuk bulan yang sama, waktu < 10 detik dengan data demo.
```

### Prompt 4.5 — Pengujian terpadu dan pengerasan

```text
Baca docs/10-pengujian.md dan checklist di docs/06-keamanan.md bagian 6.
1. Pastikan setiap kriteria penerimaan US-01 s.d. US-14 punya test; tambahkan yang belum ada.
2. Tambahkan test input berbahaya: <script> di nama pangkalan tampil ter-escape; SQL injection di pencarian tidak berefek;
   POST tanpa CSRF ditolak 419.
3. Cek N+1 query di halaman daftar (gunakan with()) dan tambahkan index bila perlu.
4. Jalankan seluruh test dan laporkan hasilnya dalam tabel per fitur.
Jangan mengubah aturan bisnis.
```

---

## Prompt cadangan (dipakai kapan saja)

**Memperbaiki bug**

```text
Ada masalah: <jelaskan apa yang kamu lakukan, apa yang terjadi, apa yang seharusnya terjadi, pesan error lengkap>.
Acuan aturan: docs/<file>.md bagian <x>. Cari penyebabnya dulu dan jelaskan, lalu perbaiki seminimal mungkin
dan tambahkan test yang mereproduksi bug ini.
```

**Review sebelum commit**

```text
Review perubahan yang belum di-commit terhadap AGENTS.md dan docs terkait. Laporkan: pelanggaran aturan, celah keamanan
(akses lintas peran, data tanpa audit log, input tanpa validasi), dan hitungan yang tidak sesuai docs/03. Jangan mengubah kode dulu.
```

**Menjelaskan kode (untuk persiapan presentasi/Expo)**

```text
Jelaskan alur fitur <nama fitur> dari route sampai database dalam bahasa sederhana, sebutkan file dan method yang terlibat,
dan hubungkan dengan aturan di docs/03 atau docs/06.
```
