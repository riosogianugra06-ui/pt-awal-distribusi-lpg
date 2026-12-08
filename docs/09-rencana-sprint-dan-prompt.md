# 09 — Rencana Sprint dan Prompt Siap Salin

Kerjakan **berurutan**. Setiap langkah: salin prompt → biarkan AI bekerja → jalankan `php artisan test` →
coba di browser → `git commit`. Jangan lompat langkah; modul belakang bergantung pada modul depan.

Jadwal mengikuti proposal: Sprint 1 (21 Okt–3 Nov), Sprint 2 (4–17 Nov), Sprint 3 (18 Nov–1 Des), Sprint 4 (2–10 Des),
UAT 11–17 Des, Expo 18 Des 2026.

| Langkah | Isi | PJ utama | Status (17 Nov 2026) |
|---|---|---|---|
| 0 | Persiapan lingkungan (manual) | Semua | ✅ |
| 1.1–1.7 | Fondasi, database, login & RBAC, audit log, data master (backend), akun, data demo | Ariel, Fikri, Rio | ✅ (tampilan Data Master → 3.4) |
| 2.1–2.5 | Input SA, mesin RBR, pembagian kuota, jadwal rute, jadwal supir | Rio, Fikri | ✅ |
| 2.6–2.8 | Armada per area, data dummy Agustus–Oktober, rute otomatis | Rio | 2.6 ✅ · 2.7 ✅ · 2.8 ⏳ |
| 3.1–3.4 | WhatsApp, konfirmasi realisasi, realisasi & pengalihan, tampilan Data Master | Rio, Ariel, Fikri | ⏳ |
| 4.1–4.5 | KPI, prediksi SES, audit log & verifikasi, rekap, pengujian terpadu | Fikri, Ariel, Rio | 4.2 ✅ · lainnya ⏳ |
| 5 | Deploy (lihat `11-deploy-hosting.md`) | Semua | ⏳ |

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

**Review Sprint 2**: input SA baru lewat menu Input SA, bagi kuota dan cek PKL-001 s.d. PKL-003 sesuai rumus di docs/03
(PKL-001 usulan 25, PKL-002 dipotong 125, PKL-003 besar 140); susun rute;
login sebagai supir di ponsel (atau mode responsif browser 360 px).

---

## SPRINT 2 — Lanjutan (penyesuaian setelah review, 17 Nov 2026)

Perubahan rencana setelah review Sprint 2:

- **Armada melayani satu area.** Kolom `armada.area` ditambahkan; Jadwal Rute hanya menampilkan dan menerima pangkalan
  di area armada.
- **Rute dibuat otomatis** dari hasil pembagian kuota. Pangkalan yang mendapat jatah pasti diantar, sehingga admin tidak
  lagi mencentang pangkalan di Jadwal Rute; admin cukup memeriksa dan mengatur urutan kunjungan.
- **Data dummy** diganti dengan riwayat lengkap Agustus–Oktober 2026 (`DataDummyTigaBulanSeeder`), tabel `users` tidak disentuh.
- **Tanpa library CDN.** CSP hanya mengizinkan script dari `'self'`, jadi grafik dibuat sebagai SVG yang dirender Blade
  di server (seperti halaman Prediksi), bukan Chart.js.
- **Tampilan Data Master** ternyata belum dibuat (backend sudah ada); dikerjakan di Prompt 3.4.
- **Label kode dokumen** (UC-xx, FR-xx) dihapus dari tampilan; sistem tidak boleh terlihat seperti demo.

### Prompt 2.6 — Armada per area ✅ selesai

```text
Perbaikan: satu armada melayani satu area pada Jadwal Rute. Baca AGENTS.md, docs/03 (jadwal rute), docs/04-database.md.
1. Migrasi BARU: kolom armada.area string(50) nullable setelah nopol; perbarui model Armada dan docs/04-database.md.
2. ArmadaRequest: area nullable|string|max:50 dan harus salah satu area pangkalan aktif; DataMasterService menyimpan area.
3. JadwalRuteService::kuotaTersedia($tanggal, ?$area) memfilter area; simpan() menolak pangkalan di luar area armada dengan pesan
   "PKL-xxx berada di Area X, sedangkan Armada N melayani Area Y." Armada tanpa area: semua area.
4. Halaman Jadwal Rute menampilkan "Area layanan: Area N".
5. DataDummyTigaBulanSeeder mengisi area Armada 1–4 = Area 1–4.
6. Hapus label <span class="tag">UC-xx/FR-xx</span> di semua view (kecuali resources/views/dev/).
7. Test filter area, penolakan beda area, armada tanpa area, validasi area.
```

Data lokal yang sudah ada: isi area lewat menu Data Master (setelah Prompt 3.4) atau SQL
`UPDATE armada SET area = 'Area 1' WHERE nama_armada = 'Armada 1';` (dst. untuk Armada 2–4).

### Prompt 2.7 — Data dummy tiga bulan ✅ selesai

`database/seeders/DataDummyTigaBulanSeeder.php` merombak semua data **kecuali tabel `users`** menjadi data dummy
Agustus–Oktober 2026: 116 pangkalan (PKL-001 s.d. PKL-006 sama dengan Tabel C.1 SRS, total indeks = 1), 4 armada
(Armada N → Area N, supir1–supir4), 13 dokumen SA Senin–Sabtu (17 Agustus = 0, libur nasional), kuota dihitung dengan
`KuotaRuleEngine`, jadwal per area, realisasi, pengalihan, dan log WhatsApp; audit log dan rantainya dimulai ulang.

```text
php artisan db:seed --class=DataDummyTigaBulanSeeder
```

Peringatan: seeder ini **menghapus semua SA** (termasuk SA yang diinput manual untuk tes). Jangan jalankan `DemoSeeder`
bila akun pengguna ingin dipertahankan, karena DemoSeeder membuat ulang akun selain pemilik.

### Prompt 2.8 — Rute otomatis dari pembagian kuota

```text
Perubahan alur: rute dibuat otomatis dari hasil pembagian kuota (prasyarat: kolom armada.area sudah ada).
Baca AGENTS.md, docs/03 (pembagian kuota dan jadwal rute), JadwalRuteService, PembagianKuotaService, JadwalRuteController,
view admin/jadwal/index.blade.php, tests/Feature/JadwalRuteTest.php dan PembagianKuotaTest.php.
Jangan ubah migrasi atau modul lain di luar yang disebut.

1. JadwalRuteService::sinkronkanDariKuota(User $aktor, string $tanggal): array
   - Untuk setiap kuota_harian tanggal itu dengan kuota_tabung > 0 yang belum punya jadwal: buat jadwal_rute ke armada AKTIF
     yang area-nya sama dengan area pangkalan; urutan_kunjungan = urutan berikutnya pada armada itu (berdasarkan kode_pangkalan
     untuk penambahan sekaligus). Jika area punya lebih dari satu armada aktif, pilih armada dengan muatan (Σ kuota) terkecil.
   - Kuota yang menjadi 0 atau tidak ada lagi: hapus jadwalnya, KECUALI jadwal itu sudah punya realisasi atau notifikasi WA
     berstatus terkirim (biarkan, laporkan sebagai peringatan). Rapatkan ulang urutan 1..N per armada.
   - Pangkalan yang areanya tidak punya armada aktif: jangan dibuat jadwalnya; kembalikan daftar ini sebagai "belum terjadwal".
   - Catat setiap jadwal yang dibuat/dihapus dengan AuditLogger (seperti simpan/hapus jadwal saat ini), alasan
     "Rute otomatis dari pembagian kuota". Semua dalam transaksi; kunci armada seperti simpan() saat ini.

2. PembagianKuotaService::simpan(): setelah kuota tersimpan, panggil sinkronkanDariKuota() untuk tanggal itu di dalam transaksi
   yang sama. Pesan sukses menyebut jumlah pangkalan yang masuk rute dan peringatan bila ada yang belum terjadwal.

3. Halaman Jadwal Rute:
   - Hapus bagian "Kuota tersedia" beserta kotak centang dan proses simpan berdasarkan centang.
   - Tampilkan rute armada terpilih (urutan, pangkalan, area, kuota, status WhatsApp) dengan panah naik/turun untuk mengatur
     urutan dan tombol "Simpan Urutan" (hanya mengubah urutan_kunjungan, dicatat audit log).
   - Tampilkan "Area layanan: Area N" di samping supir.
   - Jika ada pangkalan belum terjadwal (area tanpa armada), tampilkan .box.warn "Area X belum punya armada" berisi daftarnya,
     dengan pilihan armada aktif manual khusus untuk pangkalan tersebut (validasi server: hanya kuota yang belum terjadwal).
   - Tombol "Hapus dari rute" dihapus untuk pangkalan biasa (pangkalan berjatah wajib diantar).
   - Tanpa inline script/onclick (CSP); JS di public/js.

4. Test:
   - Simpan pembagian → setiap kuota > 0 otomatis punya jadwal di armada sesuai area; tidak ada jadwal untuk kuota 0.
   - Simpan ulang dengan kuota satu pangkalan menjadi 0 → jadwalnya terhapus dan urutan dirapatkan;
     pangkalan baru → masuk rute. Jadwal yang sudah punya realisasi/WA terkirim tidak diubah.
   - Area tanpa armada → pangkalan muncul di daftar "belum terjadwal" dan bisa dimasukkan manual ke armada lain.
   - Simpan Urutan mengubah urutan dan tercatat di audit log; urutan tetap unik 1..N.
   - Halaman Jadwal Rute tidak lagi menampilkan "Kuota tersedia".
   Sesuaikan test lama yang memakai alur centang. Jalankan php artisan test (semua lolos).
   Tulis ringkasan file yang diubah dan test lama yang disesuaikan.
```

**Review lanjutan Sprint 2**: input SA lewat menu Input SA, simpan pembagian kuota, lalu buka Jadwal Rute dan pilih
Armada 1–4 bergantian: setiap armada berisi pangkalan areanya sendiri tanpa dicentang.

---

## SPRINT 3

Prasyarat: Prompt 2.8 (rute otomatis) selesai dan di-commit.

### Prompt 3.1 — Notifikasi WhatsApp

Status: ✅ selesai untuk mode manual `wa.me` dan mode otomatis gateway.

Implementasi yang sudah tersedia:
- Mode `manual`: menyiapkan antrean tanpa menjalankan job/gateway.
- Admin membuka tautan `https://wa.me/...`, mengirim pesan dari WhatsApp, lalu menandai satuan atau semua sebagai terkirim.
- Mode manual tidak menampilkan dan menolak fitur kirim ulang.
- Pengujian mode manual berada di `tests/Feature/ManualWaTest.php`.

```text
Prompt 3.1 — Notifikasi WhatsApp jadwal pengiriman. Baca AGENTS.md dan docs/08-notifikasi-whatsapp.md SELURUHNYA,
serta JadwalRuteService (rute sekarang dibuat otomatis dari pembagian kuota). Jangan ubah migrasi.

1. App\Services\WhatsApp: interface WhatsAppGateway, HasilKirim, LogGateway (menulis ke log, selalu berhasil),
   FonnteGateway (sesuai docs/08: POST https://api.fonnte.com/send, header Authorization token, form target/message/countryCode "62",
   timeout 15 detik). Binding di AppServiceProvider berdasarkan config('whatsapp.driver') (default 'log').
   Token HANYA dibaca dari config/env; JANGAN pernah tercatat di log, respons_gateway, pesan galat, atau audit log.
2. PesanTemplate: template "Jadwal kirim" dan "Tambahan kuota" persis seperti docs/08, tanggal format Indonesia
   (mis. "Rabu, 18 November 2026"), kode + nama pangkalan, jumlah tabung, nopol, nama supir.
3. Job KirimNotifikasiWa($idNotif): queue database, $tries = 3, backoff [30, 120], delay bertahap 2–5 detik antar pesan.
   Gagal jaringan/timeout → retry. Gagal permanen ('target invalid', 'token invalid', 'insufficient quota') → status gagal tanpa retry.
   Setelah percobaan habis → failed() set gagal. Simpan status_kirim, waktu_kirim, percobaan, id_pesan_gateway,
   respons_gateway ringkas (tanpa token).
4. NotifikasiWaService + Admin\NotifikasiWaController:
   - Kirim Notifikasi untuk satu armada pada satu tanggal, dan "Kirim Notifikasi Semua Armada" untuk satu tanggal.
     Buat baris notifikasi_wa (menunggu) di dalam transaksi HANYA untuk jadwal yang belum punya notifikasi terkirim/menunggu,
     lalu dispatch job setelah commit.
   - Jika kuota_harian berubah SETELAH notifikasi terkirim (updated_at kuota > waktu_kirim), tandai di halaman
     "Kuota berubah setelah notifikasi" dan ikutkan pangkalan itu pada Kirim Notifikasi berikutnya (pesan baru).
   - Kirim Ulang per pesan berstatus gagal: reset ke menunggu dan dispatch ulang.
   - Endpoint JSON status per tanggal/armada untuk polling tiap 10 detik.
   - Semua aksi admin dicatat audit log (tanpa isi token).
5. Halaman Jadwal Rute: tombol Kirim Notifikasi (armada terpilih) dan Kirim Notifikasi Semua Armada, kolom Status WhatsApp
   (pill Menunggu/Terkirim/Gagal), tombol Kirim Ulang pada baris gagal, polling di public/js/jadwal-rute.js (tanpa inline script).
6. routes/console.php: jadwalkan queue:work --stop-when-empty setiap menit (withoutOverlapping).
7. Feature test dengan Http::fake(): sukses, gagal permanen tanpa retry, timeout di-retry, kirim ulang, tidak ada duplikasi saat
   tombol ditekan dua kali, token tidak muncul di database/log, hanya admin yang boleh mengirim (pemilik/supir 403).
   Jalankan php artisan test (semua lolos). Tulis ringkasan dan cara menjalankan queue di lokal Windows.
```

Cek: `WA_DRIVER=log`, jalankan `php artisan queue:work` di terminal kedua, tekan Kirim Notifikasi → status Terkirim dan
isi pesan muncul di `storage/logs/laravel.log`.

### Prompt 3.2 — Konfirmasi realisasi oleh supir

```text
Prompt 3.2 — Konfirmasi realisasi oleh supir. Baca AGENTS.md, US-07 di docs/02, docs/03-aturan-bisnis.md bagian 5,
desain docs/ui/screenshot/07b-supir-konfirmasi-realisasi-360px.png, dan view supir/jadwal_detail.blade.php
(tombol Konfirmasi saat ini disabled). Jangan ubah migrasi.

1. Supir\KonfirmasiRealisasiController + App\Services\Realisasi\RealisasiService.
2. Form di jadwal_detail: centang "Tanda tangan surat jalan sudah ada", input "Tabung terkirim", sisa dihitung otomatis
   di public/js/konfirmasi.js; tombol Kirim Realisasi nonaktif sampai tanda tangan dicentang. Layar 360 px, satu kolom.
3. Server (wajib, jangan hanya JS): jadwal milik supir yang login (policy, selain itu 403), tanggal jadwal = hari ini,
   ttd_surat_jalan wajib true, 0 <= terkirim <= kuota_tabung, belum pernah dikonfirmasi (kedua kali ditolak).
   Simpan realisasi (sisa_kuota = kuota − terkirim, waktu_konfirmasi, status 'dikonfirmasi', id_user supir) + audit log
   dalam satu transaksi (kunci baris jadwal).
4. Bila sisa > 0: kirim Notification database SisaKuotaTersedia ke semua admin aktif berisi "PKL-xxx sisa N tabung".
5. Topbar admin: lonceng menampilkan jumlah notifikasi belum dibaca; klik membuka daftar notifikasi dan menandainya terbaca.
6. Setelah terkonfirmasi, halaman jadwal supir menampilkan status "Sudah dikonfirmasi" + jumlah terkirim, tanpa form.
7. Feature test seluruh kriteria US-07: berhasil (125/120 → sisa 5), 130 ditolak, −1/abc ditolak, tanpa ttd ditolak,
   konfirmasi kedua ditolak, jadwal supir lain 403, jadwal bukan hari ini ditolak, notifikasi admin terkirim bila sisa > 0
   dan tidak terkirim bila sisa 0, audit log tercatat.
Jalankan php artisan test (semua lolos). Tulis ringkasan.
```

Cek: login supir1 di ponsel/360 px, konfirmasi 120 dari 125; login admin → lonceng menampilkan "sisa 5 tabung".

### Prompt 3.3 — Realisasi (admin) dan pengalihan

```text
Prompt 3.3 — Realisasi (admin) dan pengalihan. Baca AGENTS.md, US-08 di docs/02, docs/03-aturan-bisnis.md bagian 6,
"08 Realisasi dan Pengalihan" di docs/07, desain docs/ui/screenshot/08-admin-realisasi-pengalihan.png dan
08b-admin-pengalihan-melampaui-batas.png, wireframe 08, prototipe SCREENS.pengalihan. Jangan ubah migrasi.

1. Admin\RealisasiController: daftar realisasi per tanggal (pangkalan, armada, kuota, terkirim, sisa, status, waktu);
   koreksi terkirim dengan alasan wajib (status 'dikoreksi', sisa dihitung ulang, audit log nilai lama/baru/alasan,
   tidak boleh membuat sisa negatif atau lebih kecil dari yang sudah dialihkan).
2. Admin\PengalihanController + App\Services\Realisasi\PengalihanService:
   - Daftar sisa tersedia per tanggal (sisa realisasi − yang sudah dialihkan).
   - Endpoint JSON cek batas penerima memakai BatasPangkalanService: jumlah 1..sisa, penerima ≠ asal, lintas area boleh,
     penerima reguler ≤ 125/hari dan ≤ 2.900/bulan (termasuk pengalihan masuk), pangkalan besar tidak dibatasi tetapi diberi label.
   - Simpan pengalihan: validasi ulang di server, transaksi + kunci baris, audit log, lalu antrekan WhatsApp
     jenis 'tambahan_kuota' ke penerima (pakai NotifikasiWaService dari Prompt 3.1).
3. Halaman "Realisasi & Pengalihan" (route yang dipakai menu sidebar) sesuai desain; pesan "Melampaui batas" seperti 08b.
   JS di public/js/pengalihan.js, tanpa inline script.
4. Feature test: contoh docs/03 bagian 6 (penerima 120 + 5 aman, 122 + 5 ditolak), bulan 2.895 + 5 aman dan 2.896 + 5 ditolak,
   jumlah > sisa ditolak, jumlah 0 ditolak, penerima = asal ditolak, lintas area boleh, pangkalan besar tidak dibatasi,
   koreksi tanpa alasan ditolak, WhatsApp tambahan_kuota diantrekan, audit log tercatat, hanya admin (pemilik/supir 403).
Jalankan php artisan test (semua lolos). Tulis ringkasan.
```

### Prompt 3.4 — Tampilan Data Master

```text
Prompt 3.4 — Tampilan halaman Data Master (backend sudah ada sejak Prompt 1.5, kerjakan HANYA tampilannya).
Baca: AGENTS.md, US-02 di docs/02, docs/07-antarmuka.md bagian "03 Data Master" dan aturan implementasi tampilan,
desain docs/ui/screenshot/03-admin-data-master.png, wireframe 03, prototipe SCREENS.master.
Pelajari DataMasterController, DataMasterService, PangkalanRequest, SupirRequest, ArmadaRequest, route admin.pangkalan.*,
admin.supir.*, admin.armada.*, dan tests/Feature/DataMasterTest.php. Jangan ubah aturan validasi, service, migrasi,
atau modul lain; jika butuh perubahan backend, laporkan dulu alasannya.

Ganti isi resources/views/admin/pangkalan/index.blade.php (saat ini "belum diimplementasikan") dengan:
1. Tab Pangkalan | Supir | Armada (parameter ?tab=).
2. Tab Pangkalan: pencarian kode/nama, filter area, tombol Tambah Pangkalan; tabel kode, nama, area, no. WhatsApp,
   indeks (6 desimal), frekuensi kirim/minggu, kontrak bulanan, badge "Besar", status, aksi Ubah/Hapus; paginasi 25
   (pertahankan parameter cari/area/tab).
3. Form tambah/ubah pangkalan: kode, nama, alamat, area, no. WhatsApp, kontrak bulanan, indeks, frekuensi kirim,
   centang Pangkalan Besar, status. Saat mengubah, kolom Alasan muncul dan wajib bila indeks, frekuensi kirim, atau
   penanda besar berubah (JS di public/js/data-master.js; validasi tetap di server).
   Dukung query ?ubah=<id_pangkalan>&indeks=<nilai> untuk membuka form ubah dengan indeks terisi (dipakai KPI
   "Pakai indeks saran"); alasan tetap wajib.
4. Tab Supir: nama, username, no. telepon, armada yang dipegang, status; tambah/ubah (password wajib saat tambah,
   opsional saat ubah); hapus.
5. Tab Armada: nama armada, nopol, kapasitas, AREA LAYANAN, supir, status; tambah/ubah dengan pilihan area (dari area
   pangkalan aktif) dan supir yang belum memegang armada (supir armada itu sendiri tetap muncul saat ubah); hapus.
6. Hapus memakai dialog konfirmasi komponen yang ada (bukan confirm() browser); tampilkan pesan status dari session.
7. Setiap form: @csrf, @method PUT/DELETE, label untuk setiap input, pesan galat di bawah kolom (warna --bad), old() dipertahankan
   dan form yang gagal otomatis terbuka lagi. Tanpa inline script/onclick; data awal JS via
   <script type="application/json" id="data-halaman">. Format angka Indonesia. Tabel di dalam .tw (bisa digulir) di layar < 860 px.

Test tests/Feature/DataMasterTampilanTest.php: admin membuka tiap tab (200), pemilik/supir 403; pencarian "PKL-005";
filter area; 116 pangkalan → 5 halaman; validasi gagal menampilkan pesan dan isian lama; form ubah memuat kolom Alasan;
badge "Besar"; tab Armada menampilkan dan menyimpan area layanan; ?ubah=&indeks= membuka form terisi.
Jalankan php artisan test (semua lolos). Tulis ringkasan file dan asumsi.
```

**Review Sprint 3**: set `WA_DRIVER=fonnte` dengan nomor WhatsApp anggota kelompok, simpan pembagian kuota (rute terbentuk
otomatis), kirim notifikasi, cek WhatsApp masuk; konfirmasi realisasi 120 dari 125; alihkan 5 tabung; cek audit log;
atur area armada dan ubah indeks pangkalan dari Data Master.

---

## SPRINT 4

### Prompt 4.1 — KPI dashboard

```text
Prompt 4.1 — KPI Dashboard. Baca AGENTS.md, US-10 di docs/02, docs/03-aturan-bisnis.md bagian 7, "09 KPI Dashboard" di docs/07,
desain docs/ui/screenshot/09-kpi-dashboard.png, wireframe 09, prototipe SCREENS.kpi. Jangan ubah migrasi.

1. App\Services\Kpi\KpiService (query agregat efisien, tanpa N+1; data hanya dari realisasi berstatus dikonfirmasi/dikoreksi):
   - Ringkasan untuk rentang tanggal + area: total kuota terjadwal, total terkirim, total sisa, jumlah dan total pengalihan,
     realisasi per area.
   - Per pangkalan: rasio ambil 30 hari terakhir (Σ terkirim ÷ Σ kuota, 1 desimal), hari penuh "x dari y hari kirim",
     indeks saran 3 bulan (Σ terkirim pangkalan ÷ Σ terkirim semua pangkalan, 6 desimal) di samping indeks sekarang,
     status "Lewat" bila ada hari terkirim + pengalihan masuk > 125 atau bulan > 2.900 (reguler), selain itu "Normal".
     Tanpa skor atau peringkat otomatis. Parameter jendela dari config/kuota.php.
2. KpiController (admin + pemilik) mengganti halaman "belum diimplementasikan": filter tanggal dan area, kartu ringkasan,
   grafik realisasi per area sebagai SVG yang dirender Blade di server (JANGAN pakai Chart.js atau library CDN karena CSP
   hanya mengizinkan script dari 'self'), tabel per pangkalan dengan pencarian dan paginasi.
   Tombol "Pakai indeks saran" HANYA untuk admin, menuju form ubah pangkalan Data Master (?ubah=<id>&indeks=<saran>);
   penyimpanan tetap lewat form dengan alasan.
3. Unit test KpiServiceTest: kuota [125,125,100,125] terkirim [125,120,100,125] → 98,9% dan "3 dari 4"; indeks saran sama
   dengan hitungan manual 6 desimal; status Lewat/Normal; filter area. Feature test: admin/pemilik 200, supir 403,
   tombol "Pakai indeks saran" tidak tampil untuk pemilik, halaman dengan data dummy tampil < 3 detik.
Jalankan php artisan test (semua lolos). Tulis ringkasan.
```

### Prompt 4.2 — Prediksi SES ✅ selesai

Sudah dikerjakan dengan ketentuan final berikut (lihat `app/Services/Prediksi/SesService.php`, `tests/Unit/SesServiceTest.php`,
`tests/Feature/PrediksiTest.php`):

- Rumus F(t+1) = α·X(t) + (1 − α)·F(t) dengan F(1) = X(1); α awal/default **0,5**.
- α dicoba 0,1–0,9; α dengan MAPE terkecil ditampilkan sebagai α terbaik (seri → α terkecil) + tombol "Pakai α terbaik".
- MAPE untuk t = 2..n (lewati X(t) = 0) dengan kategori Lewis: < 10% Sangat baik, < 20% Baik, ≤ 50% Cukup, > 50% Buruk.
- Pembanding Moving Average 3 periode (butuh ≥ 4 periode); data < 3 periode → "Data belum cukup untuk prediksi".
- X(t) = realisasi + pengalihan masuk per periode selesai; grafik SVG server-side; hasil hanya referensi.

### Prompt 4.3 — Halaman audit log dan verifikasi

```text
Prompt 4.3 — Halaman audit log dan verifikasi. Baca AGENTS.md, US-12 di docs/02, "12 Audit Log" di docs/07,
desain docs/ui/screenshot/12-pemilik-audit-log-valid.png dan 12b-pemilik-audit-log-terputus.png, wireframe 12,
prototipe SCREENS.audit. Pakai AuditChainVerifier yang sudah ada; jangan ubah AuditLogger atau migrasi.

1. Pemilik\AuditLogController mengganti halaman "belum diimplementasikan": tabel audit log (seq, waktu, pengguna, tabel,
   aksi, ringkasan nilai lama → baru, alasan, hash disingkat dengan kelas .hash), filter tanggal/pengguna/tabel, paginasi 50.
   Tidak ada tombol ubah/hapus.
2. Tombol "Verifikasi Rantai" (POST + CSRF): tampilkan .box.ok "Rantai valid: seluruh N catatan cocok." atau
   .box.bad "Rantai terputus pada baris #n: <alasan>" dan sorot baris itu (arahkan ke halaman paginasi yang memuatnya).
3. Tampilkan isi baris terakhir file anchor (config('audit.anchor_path')) bila ada.
4. Test: hanya pemilik (admin/supir 403); hasil valid tampil; setelah baris dimanipulasi langsung di DB (dalam test)
   hasil terputus tampil dengan nomor baris yang benar; filter bekerja; tidak ada route ubah/hapus audit log.
Jalankan php artisan test (semua lolos). Tulis ringkasan.
```

### Prompt 4.4 — Rekap bulanan

```text
Prompt 4.4 — Rekap bulanan. Baca AGENTS.md, US-13 di docs/02, docs/03-aturan-bisnis.md bagian 9. Jangan ubah migrasi.

1. App\Services\Kpi\RekapBulananService memakai perhitungan yang SAMA dengan KpiService (jangan menghitung ulang dengan rumus lain).
2. Admin\RekapController:
   - GET /admin/rekap (name admin.rekap.index): halaman pilih bulan + tombol Unduh, dengan gaya seperti Data Master.
   - GET /admin/rekap/unduh?bulan=YYYY-MM (name admin.rekap.unduh): StreamedResponse CSV, pemisah titik koma, UTF-8 BOM,
     nama file rekap-YYYY-MM.csv, kolom: kode_pangkalan; nama; area; hari_kirim; total_kuota; total_terkirim; total_sisa;
     pengalihan_keluar; pengalihan_masuk; rasio_ambil_persen (format 98,9).
   - Ubah menu sidebar "Rekap Bulanan" agar menuju admin.rekap.index. Validasi bulan (format YYYY-MM, tidak di masa depan).
   - Unduhan dicatat audit log (siapa, bulan apa).
3. Test: hanya admin (pemilik/supir 403); CSV memiliki BOM dan header benar; angka sama dengan KpiService untuk bulan yang sama;
   bulan tanpa data menghasilkan CSV berisi header saja; waktu < 10 detik dengan data dummy; teks berbahaya di nama pangkalan
   tidak memecah kolom CSV (di-escape dengan benar).
Jalankan php artisan test (semua lolos). Tulis ringkasan.
```

### Prompt 4.5 — Pengujian terpadu dan pengerasan

```text
Prompt 4.5 — Pengujian terpadu dan pengerasan. Baca AGENTS.md, docs/10-pengujian.md, checklist docs/06-keamanan.md bagian 6.
Jangan mengubah aturan bisnis.

1. Pastikan setiap kriteria penerimaan US-01 s.d. US-14 punya test; tambahkan yang belum ada.
2. Test input berbahaya: <script> di nama pangkalan tampil ter-escape di semua halaman yang menampilkannya;
   SQL injection di semua kolom pencarian tidak berefek; POST tanpa CSRF ditolak 419; GET ke route ubah/hapus 405.
3. Cek N+1 query di semua halaman daftar (pakai with()); tambahkan index lewat migrasi BARU bila perlu.
4. Cari sisa teks pengembangan yang tampil ke pengguna ("belum diimplementasikan", "demo", "prototipe", "UC-", "FR-")
   di luar folder resources/views/dev/ dan laporkan.
5. Perbarui docs/03, docs/04, docs/07 agar sesuai sistem sekarang: rute otomatis dari pembagian kuota, armada per area,
   seeder DataDummyTigaBulanSeeder, prediksi SES dengan α awal 0,5 dan kategori MAPE.
6. Jalankan seluruh test dan laporkan hasilnya dalam tabel per fitur (jumlah test, lolos/gagal).
```

**Review Sprint 4**: KPI Oktober 2026 per area; prediksi PKL-001; verifikasi rantai audit log (hijau); unduh rekap Oktober
dan cocokkan totalnya dengan KPI; seluruh test lolos.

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
