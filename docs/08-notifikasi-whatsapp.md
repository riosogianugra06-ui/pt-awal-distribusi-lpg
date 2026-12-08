# 08 — Notifikasi WhatsApp

Pangkalan tidak punya akun; mereka menerima informasi lewat WhatsApp. Ada dua cara pengiriman yang dipilih
lewat `WA_MODE`:

| Mode | `WA_MODE` | Cara kerja | Kebutuhan |
|---|---|---|---|
| **Manual** (default) | `manual` | Admin membuka tautan `wa.me` berisi nomor + pesan, menekan Kirim di WhatsApp, lalu menandai terkirim di aplikasi. | Tidak perlu API, token, atau biaya gateway. |
| **Otomatis** | `otomatis` | Pesan dikirim lewat gateway (Fonnte) memakai queue. | Token perangkat Fonnte dan cron/queue di hosting. |

Mode manual dibuat karena pengiriman lewat gateway tidak selalu tersedia/berbiaya. Keduanya memakai
tabel `notifikasi_wa` dan template pesan yang sama, sehingga status dan KPI-05 tetap konsisten.

## Interface (mode otomatis)

Implementasi memakai **adapter** agar penyedia bisa diganti tanpa mengubah logika bisnis.

```php
namespace App\Services\WhatsApp;

interface WhatsAppGateway
{
    /** @return HasilKirim  (berhasil: bool, idPesan: ?string, alasan: ?string, responsRingkas: ?string) */
    public function kirim(string $nomor62, string $pesan): HasilKirim;
}
```

Binding di `AppServiceProvider` berdasarkan `config('whatsapp.driver')`:

| Driver | Kelas | Dipakai di |
|---|---|---|
| `log` | `LogGateway` — menulis pesan ke `storage/logs/laravel.log`, selalu berhasil | lokal, test, demo |
| `fonnte` | `FonnteGateway` | uji coba dan produksi |

Penyedia lain (Wablas, Watzap, dsb.) cukup menambah kelas baru. **[KONFIRMASI penyedia yang dipakai perusahaan]**

## FonnteGateway (ringkas dari dokumentasi Fonnte)

- Endpoint: `POST https://api.fonnte.com/send`
- Header: `Authorization: <TOKEN>` (tanpa kata "Bearer")
- Body form: `target` (nomor), `message`, `countryCode` **sebagai string** `"62"`
- Respons sukses: `{"status": true, "id": ["80367170"], "process": "pending", "detail": "success! message in queue", ...}`
- Respons gagal: `{"status": false, "reason": "token invalid" | "target invalid" | "insufficient quota" | ...}`

```php
$res = Http::asForm()->timeout(15)
    ->withHeaders(['Authorization' => config('whatsapp.fonnte_token')])
    ->post('https://api.fonnte.com/send', [
        'target' => $nomor62,
        'message' => $pesan,
        'countryCode' => (string) config('whatsapp.country_code', '62'),
    ]);
$json = $res->json() ?? [];
$ok = $res->successful() && (($json['status'] ?? $json['Status'] ?? false) === true);
```

Catatan: `status: true` berarti pesan **diterima gateway dan masuk antrean**, belum tentu terbaca. Di sistem ini
statusnya dicatat sebagai **Terkirim** (sesuai definisi KPI-05: pesan terkirim ÷ dijadwalkan). Webhook status
pengiriman dari penyedia bisa ditambahkan belakangan.

Jangan pernah mencatat token di log, `respons_gateway`, atau pesan galat.

## Alur mode manual (wa.me)

1. Admin menyiapkan pembagian kuota dan jadwal rute seperti biasa.
2. Admin menekan **Siapkan Notifikasi WhatsApp** (per armada atau semua armada). Service membuat baris
   `notifikasi_wa` dengan `status_kirim = menunggu` (artinya **belum dikirim**), tanpa job dan tanpa gateway.
3. Admin diarahkan ke halaman **Antrian WhatsApp** `/admin/jadwal/{tanggal}/antrian-wa`. Halaman ini
   mengelompokkan pesan per armada, menampilkan progress, dan (bila ada) pesan **tambahan kuota** dari pengalihan.
4. Pada setiap baris, admin menekan **Buka WhatsApp**. Tautan berbentuk
   `https://wa.me/62xxxxxxxxxx?text=<pesan ter-encode>` membuka aplikasi/WhatsApp Web dengan pesan siap.
5. Admin menekan **Kirim** di WhatsApp, lalu kembali dan menekan **Tandai terkirim** pada baris itu
   (`status_kirim = terkirim`, `waktu_kirim = sekarang`, dicatat di audit log dengan alasan
   "Ditandai terkirim manual oleh admin."). Untuk borongan, tersedia **Tandai Semua Terkirim**.
6. Status `menunggu` pada mode manual ditampilkan sebagai **Belum dikirim**; `gagal` tidak pernah muncul
   karena tidak ada gateway.

Catatan teknis:

- `wa.me` hanya membuka **satu** percakapan per klik. Membuka banyak tab sekaligus diblokir browser, jadi
  admin mengirim bergiliran. Jangan menembak puluhan pesan dalam satu menit agar nomor tidak diblokir WhatsApp.
- Nomor tujuan sudah dinormalisasi ke `62xxxxxxxxxx` oleh `nomor62()`. Pesan di-encode `rawurlencode`
  sehingga baris baru menjadi `%0A`.
- Tautan memakai `target="_blank"` dan `rel="noopener noreferrer"`; CSP ketat tidak melarang anchor eksternal.
- **Kirim Ulang** disembunyikan dan endpoint-nya ditolak pada mode manual. Pengiriman ulang dilakukan dengan
  membuka tautan lagi (isi pesan tetap sama) lalu menandai terkirim.
- Tandai terkirim idempoten: baris yang sudah `terkirim` tidak diubah dan tidak diaudit ulang.

## Alur antrean (mode otomatis)

1. Admin menekan **Kirim Notifikasi** → service membuat baris `notifikasi_wa` (`status_kirim = menunggu`) untuk setiap
   pangkalan di rute yang belum berstatus terkirim, di dalam transaksi.
2. Setelah commit, dispatch `KirimNotifikasiWa($idNotif)` (queue `database`).
3. Job: ambil baris, panggil gateway, update `status_kirim`, `waktu_kirim`, `percobaan`, `id_pesan_gateway`, `respons_gateway` ringkas.
   - Gagal karena jaringan/timeout → lempar exception agar di-retry: `$tries = 3`, `backoff = [30, 120]`.
   - Gagal karena alasan permanen (`target invalid`, `token invalid`, `insufficient quota`) → set `gagal` tanpa retry.
   - Setelah semua percobaan habis → `failed()` set `gagal`.
4. **Kirim Ulang** (tombol) → reset ke `menunggu` dan dispatch ulang job yang sama.
   Tombol tersedia untuk status `gagal`, atau `menunggu` yang sudah lebih dari 10 menit
   (worker antrean dianggap tidak jalan). `menunggu` yang masih baru ditolak agar tidak dobel.
5. Jeda antarpesan: job diberi `delay` bertahap 2–5 detik per pesan agar nomor tidak dianggap spam.

## Template pesan

Disimpan di `PesanTemplate` (satu tempat). Gunakan kode + nama pangkalan, format tanggal Indonesia.

**Jadwal kirim**

```text
Yth. Pangkalan {kode} - {nama},
Jadwal pengiriman LPG 3 kg dari PT. Awal Sejahtera Mandiri:
Tanggal : {hari}, {tanggal}
Jumlah  : {kuota} tabung
Armada  : {nopol} (Supir: {nama_supir})
Mohon siapkan tabung kosong dan surat jalan. Terima kasih.
```

**Tambahan kuota (pengalihan)**

```text
Yth. Pangkalan {kode} - {nama},
Ada tambahan kuota LPG 3 kg pada {hari}, {tanggal} sebanyak {jumlah} tabung.
Informasi waktu pengantaran akan disampaikan oleh admin. Terima kasih.
```

## Kebijakan penggunaan

- Kirim hanya ke nomor pangkalan yang terdaftar dan sudah setuju menerima informasi.
- Jangan kirim pesan promosi/massal di luar jadwal dan kuota.
- Saat uji coba, gunakan **nomor WhatsApp uji** di data master (proposal: nomor WA uji), bukan nomor pangkalan asli.
- Mode manual: kirim dari nomor admin yang wajar, bergiliran, dan jangan menembak banyak pesan serentak.
  Nomor yang diblokir WhatsApp tidak bisa dipulihkan otomatis.

## Cron dan queue di hosting

Cron/queue hanya dibutuhkan pada mode `otomatis`. Lihat `11-deploy-hosting.md`. Ringkasnya, di `routes/console.php`:

```php
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();
Schedule::command('audit:anchor')->dailyAt('23:55');
```

dan satu cron di hosting: `* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1`.

## Test

- Mode manual: `kirim()` membuat baris `menunggu` tanpa dispatch job; halaman antrian menampilkan tautan
  `wa.me` berisi nomor dan pesan; tandai satuan/massal mengubah status, mengisi `waktu_kirim`, dan menulis audit;
  tanggal/notifikasi yang tidak cocok → 404; peran selain admin → 403; `kirimUlang()` ditolak.
- Mode otomatis — dengan `Http::fake()`: sukses → `terkirim`; `{"status":false,"reason":"target invalid"}` → `gagal`
  tanpa retry; timeout → exception (retry).
- Kirim Ulang mengubah `gagal` → `menunggu` → `terkirim`.
- KPI-05 = jumlah `terkirim` ÷ jumlah dijadwalkan × 100% (berlaku pada kedua mode).
