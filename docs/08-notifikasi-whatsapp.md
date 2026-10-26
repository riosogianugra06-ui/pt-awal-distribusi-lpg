# 08 — Notifikasi WhatsApp

Pangkalan tidak punya akun; mereka menerima informasi lewat WhatsApp Gateway API.
Implementasi memakai **adapter** agar penyedia bisa diganti tanpa mengubah logika bisnis.

## Interface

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

## Alur antrean

1. Admin menekan **Kirim Notifikasi** → service membuat baris `notifikasi_wa` (`status_kirim = menunggu`) untuk setiap
   pangkalan di rute yang belum berstatus terkirim, di dalam transaksi.
2. Setelah commit, dispatch `KirimNotifikasiWa($idNotif)` (queue `database`).
3. Job: ambil baris, panggil gateway, update `status_kirim`, `waktu_kirim`, `percobaan`, `id_pesan_gateway`, `respons_gateway` ringkas.
   - Gagal karena jaringan/timeout → lempar exception agar di-retry: `$tries = 3`, `backoff = [30, 120]`.
   - Gagal karena alasan permanen (`target invalid`, `token invalid`, `insufficient quota`) → set `gagal` tanpa retry.
   - Setelah semua percobaan habis → `failed()` set `gagal`.
4. **Kirim Ulang** (tombol) → reset ke `menunggu` dan dispatch ulang job yang sama.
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

## Cron dan queue di hosting

Lihat `11-deploy-hosting.md`. Ringkasnya, di `routes/console.php`:

```php
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping();
Schedule::command('audit:anchor')->dailyAt('23:55');
```

dan satu cron di hosting: `* * * * * cd /path/aplikasi && php artisan schedule:run >> /dev/null 2>&1`.

## Test

- Dengan `Http::fake()`: sukses → `terkirim`; `{"status":false,"reason":"target invalid"}` → `gagal` tanpa retry;
  timeout → exception (retry).
- Kirim Ulang mengubah `gagal` → `menunggu` → `terkirim`.
- KPI-05 = jumlah `terkirim` ÷ jumlah dijadwalkan × 100%.
