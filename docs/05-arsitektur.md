# 05 — Arsitektur dan Struktur Kode

## Gambaran

```text
Browser (Blade + CSS prototipe + JS vanilla + Chart.js lokal)
        │  HTTPS, sesi cookie, CSRF
        ▼
Laravel 13
  routes/web.php  →  middleware auth + role  →  Controller (tipis)
                                                 │  FormRequest (validasi)
                                                 ▼
                                             Service (logika bisnis, transaksi)
                                                 │            │
                                     Eloquent Model      AuditLogger (HMAC chain)
                                                 │
                                              MySQL
  Queue (driver database) → Job KirimNotifikasiWa → WhatsAppGateway (Fonnte / Log)
  Scheduler (cron tiap menit) → queue:work --stop-when-empty, audit:anchor harian
```

## Struktur folder

```text
app/
  Console/Commands/
    BuatPemilik.php            # app:buat-pemilik
    AuditVerify.php            # audit:verify
    AuditAnchor.php            # audit:anchor
  Http/
    Controllers/
      Auth/LoginController.php
      ProfilController.php           # ganti kata sandi sendiri
      BerandaController.php          # redirect per peran
      Admin/PangkalanController.php
      Admin/SupirController.php
      Admin/ArmadaController.php
      Admin/SuratAlokasiController.php
      Admin/PembagianKuotaController.php
      Admin/JadwalRuteController.php
      Admin/NotifikasiWaController.php
      Admin/RealisasiController.php   # daftar + koreksi
      Admin/PengalihanController.php
      Admin/RekapController.php
      Supir/JadwalSayaController.php
      Supir/KonfirmasiRealisasiController.php
      Pemilik/AuditLogController.php
      Pemilik/PenggunaController.php  # kelola akun admin
      KpiController.php               # admin + pemilik
      PrediksiController.php          # admin + pemilik
    Middleware/
      EnsureRole.php                  # alias 'role'
      SecurityHeaders.php
    Requests/ ...                     # satu FormRequest per aksi simpan
  Models/
    User, Pangkalan, Armada, SuratAlokasi, SaHarian, KuotaHarian,
    JadwalRute, Realisasi, Pengalihan, NotifikasiWa, AuditLog
  Policies/
    JadwalRutePolicy.php              # supir hanya jadwal armadanya
  Services/
    Audit/AuditLogger.php             # catat(), hitungHash()
    Audit/AuditChainVerifier.php      # verifikasi()
    Kuota/KuotaRuleEngine.php         # hitungKuota() murni, R1–R6
    Kuota/PembagianKuotaService.php   # pratinjau + simpan pembagian (transaksi + audit)
    Kuota/PratinjauPembagian.php      # DTO data tabel/ringkasan untuk halaman & JSON
    Kuota/BatasPangkalanService.php   # totalBulanBerjalan(), cekBatasPenerima()
    SuratAlokasi/SuratAlokasiService.php
    Jadwal/JadwalRuteService.php
    Realisasi/RealisasiService.php    # R7
    Pengalihan/PengalihanService.php  # R8–R9
    Kpi/KpiService.php
    Prediksi/SesService.php           # SES, MAPE, grid alpha, MA3
    Rekap/RekapBulananService.php
    WhatsApp/WhatsAppGateway.php      # interface
    WhatsApp/FonnteGateway.php
    WhatsApp/LogGateway.php           # untuk lokal & test
    WhatsApp/PesanTemplate.php
  Jobs/KirimNotifikasiWa.php
  Notifications/SisaKuotaTersedia.php # notifikasi database ke admin
config/
  kuota.php
  audit.php        # 'hmac_key' => env('AUDIT_HMAC_KEY'), 'anchor_path'
  whatsapp.php     # 'driver', 'fonnte_token', 'country_code'
resources/views/
  layouts/app.blade.php      # sidebar per peran
  layouts/supir.blade.php    # satu kolom, ramah ponsel
  layouts/guest.blade.php    # login
  components/ ...            # status-badge, alert, angka, kartu-ringkasan, tabel-kosong
  auth/, admin/, supir/, pemilik/, kpi/, prediksi/, profil/
public/
  vendor/chartjs/chart.umd.min.js (4.x)
  css/app.css                 # salinan docs/ui/prototipe.css + tambahan
  js/pembagian-kuota.js, js/jadwal-rute.js, js/konfirmasi.js, js/kpi.js, js/prediksi.js
tests/
  Unit/   (KuotaRuleEngineTest, SesServiceTest, AuditLoggerTest, KpiServiceTest)
  Feature/(AksesPeranTest, LoginTest, SuratAlokasiTest, PembagianKuotaTest, RealisasiTest,
           PengalihanTest, AuditChainTest, NotifikasiWaTest, RekapTest)
```

## Daftar route

Semua route di bawah `auth` kecuali login. Prefix dan nama route:

| Method | URI | Nama | Peran |
|---|---|---|---|
| GET/POST | /login | login | tamu (POST: throttle:login) |
| POST | /logout | logout | semua |
| GET | / | beranda | semua (redirect per peran) |
| GET/PUT | /profil/kata-sandi | profil.kata-sandi | semua |
| resource | /admin/pangkalan | admin.pangkalan.* | admin |
| resource | /admin/supir | admin.supir.* | admin |
| resource | /admin/armada | admin.armada.* | admin |
| resource (index, create, store, show) | /admin/sa | admin.sa.* | admin |
| PUT | /admin/sa/harian/{saHarian} | admin.sa.harian.update | admin (penambahan + alasan) |
| GET | /admin/pembagian | admin.pembagian.index | admin (pilih tanggal) |
| POST | /admin/pembagian/{saHarian}/hitung | admin.pembagian.hitung | admin (JSON, tidak menyimpan) |
| POST | /admin/pembagian/{saHarian} | admin.pembagian.simpan | admin |
| GET/POST | /admin/jadwal/{tanggal} | admin.jadwal.* | admin |
| POST | /admin/notifikasi/kirim/{tanggal} | admin.notifikasi.kirim | admin |
| POST | /admin/notifikasi/{notif}/ulang | admin.notifikasi.ulang | admin |
| GET | /admin/realisasi | admin.realisasi.index | admin |
| PUT | /admin/realisasi/{realisasi} | admin.realisasi.koreksi | admin (alasan wajib) |
| GET/POST | /admin/pengalihan | admin.pengalihan.* | admin |
| POST | /admin/pengalihan/cek | admin.pengalihan.cek | admin (JSON cek batas) |
| GET | /admin/rekap?bulan=2026-11 | admin.rekap.unduh | admin |
| GET | /supir/jadwal | supir.jadwal | supir |
| GET/POST | /supir/jadwal/{jadwal}/konfirmasi | supir.konfirmasi.* | supir + policy |
| GET | /kpi | kpi.index | admin, pemilik |
| GET/POST | /prediksi | prediksi.* | admin, pemilik |
| GET | /pemilik/audit-log | pemilik.audit.index | pemilik |
| POST | /pemilik/audit-log/verifikasi | pemilik.audit.verifikasi | pemilik |
| resource | /pemilik/pengguna | pemilik.pengguna.* | pemilik (akun admin) |

Contoh grup:

```php
Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () { ... });
Route::middleware(['auth', 'role:admin,pemilik'])->group(function () { /* kpi, prediksi */ });
```

## Pola layanan dan transaksi

```php
// contoh di PembagianKuotaService::simpan()
DB::transaction(function () use ($saHarian, $input, $user) {
    $hasil = $this->engine->hitungKuota($saHarian, $input->dicentang, $input->usulanManual);
    if (! $hasil->bolehSimpan) {
        throw ValidationException::withMessages(['kuota' => 'Jumlah kuota melebihi SA tanggal ini.']);
    }
    foreach ($hasil->baris as $b) {
        $lama = KuotaHarian::where(...)->lockForUpdate()->first();
        // tolak bila $lama punya realisasi
        $baru = KuotaHarian::updateOrCreate([...], [...]);
        $this->audit->catat($user, 'kuota_harian', $baru->id_kuota,
            $lama ? 'ubah' : 'tambah', $lama?->only([...]), $baru->only([...]), $b->alasan);
    }
});
```

Aturan:

- Endpoint `hitung` (AJAX) hanya pratinjau; `simpan` **selalu menghitung ulang di server**.
- JavaScript hanya untuk kenyamanan (centang semua, filter, pratinjau angka, menonaktifkan tombol). Semua aturan
  tetap divalidasi di server.
- Kirim WhatsApp **di luar** transaksi database: simpan baris `notifikasi_wa` status `menunggu` di dalam transaksi,
  dispatch job setelah commit (`->afterCommit()`).

## Konfigurasi `.env` yang dipakai aplikasi

```dotenv
APP_NAME="Distribusi Elpiji PT. Awal Sejahtera Mandiri"
APP_ENV=local
APP_DEBUG=true
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_DATABASE=elpiji_asm
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true

AUDIT_HMAC_KEY=            # 64 karakter hex acak, dibuat sekali: php -r "echo bin2hex(random_bytes(32));"
AUDIT_ANCHOR_PATH=storage/app/private/audit-anchor.log

WA_DRIVER=log              # log | fonnte
FONNTE_TOKEN=
WA_COUNTRY_CODE=62
```

Di `config/app.php` set `'timezone' => env('APP_TIMEZONE', 'Asia/Jakarta')` dan `'locale' => 'id'`.
Buat file terjemahan validasi Bahasa Indonesia di `lang/id/validation.php` (`php artisan lang:publish` lalu terjemahkan pesan yang dipakai).
