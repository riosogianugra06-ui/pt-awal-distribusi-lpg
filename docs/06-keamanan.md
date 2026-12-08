# 06 — Keamanan (Konsentrasi Cyber Security)

Empat lapisan: **RBAC** (siapa boleh apa), **audit log berantai HMAC-SHA256** (apa yang diubah, dan apakah log diutak-atik),
**autentikasi + bcrypt + HTTPS**, dan **validasi input sisi server**.

## 1. RBAC

Tiga peran tetap: `admin`, `supir`, `pemilik`. Tidak memakai paket; cukup middleware + policy.

```php
// app/Http/Middleware/EnsureRole.php
public function handle(Request $request, Closure $next, string ...$roles): Response
{
    $user = $request->user();
    if (! $user || $user->status !== 'aktif' || ! in_array($user->role, $roles, true)) {
        abort(403, 'Anda tidak memiliki akses ke halaman ini.');
    }
    return $next($request);
}

// bootstrap/app.php
->withMiddleware(function (Middleware $middleware) {
    $middleware->alias(['role' => \App\Http\Middleware\EnsureRole::class]);
    $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
})
```

**Kepemilikan data (supir)**: RBAC tidak memeriksa kepemilikan, jadi tambahkan `JadwalRutePolicy::konfirmasi()`:
jadwal boleh diakses hanya bila `jadwal.armada.id_supir === auth()->id()` dan `jadwal.tanggal` = hari ini.
Pelanggaran → 403.

Menu di sidebar dirender sesuai peran, **tetapi** keamanan tidak boleh bergantung pada menu yang disembunyikan;
setiap route wajib dilindungi middleware.

### Matriks hak akses (wajib dites, KPI-08 = 100% ditolak)

| Route grup | Admin | Supir | Pemilik |
|---|:-:|:-:|:-:|
| /admin/* | 200 | **403** | **403** |
| /supir/* | **403** | 200 (jadwal sendiri), 403 (jadwal orang lain) | **403** |
| /kpi, /prediksi | 200 | **403** | 200 |
| /pemilik/* | **403** | **403** | 200 |
| Tamu ke semua route di atas | redirect /login | | |

## 2. Autentikasi

- Login dengan `username` + kata sandi: `Auth::attempt(['username' => $u, 'password' => $p, 'status' => 'aktif'])`.
- Pesan gagal **selalu** "Username atau kata sandi salah" (tidak membedakan username tidak ada / sandi salah / akun nonaktif).
- Setelah berhasil: `$request->session()->regenerate()`, isi `last_login_at`.
- Logout: `Auth::logout()`, `invalidate()`, `regenerateToken()`.
- **Rate limiting**: `RateLimiter::for('login', fn ($r) => Limit::perMinute(5)->by(strtolower($r->input('username')).'|'.$r->ip()))`.
  Setelah 5 kali gagal, percobaan ke-6 → 429 dengan halaman **"429 — Terlalu Banyak Permintaan"**;
  jeda ditampilkan **61 detik** dan menurun otomatis (cookie `login_throttle_sampai` + `public/js/throttle-countdown.js`).
  Hitung mundur hanya muncul setelah respons 429 (percobaan ke-6) — satu sampai lima kali salah sandi tetap memakai pesan generik.
  Bila pengguna kembali ke `/login` sebelum jeda habis, formulir menampilkan sisa waktu dan tombol Masuk dinonaktifkan sampai habis.
- Kata sandi: bcrypt (cast `'password' => 'hashed'`), minimal 8 karakter, ganti sandi wajib memasukkan sandi lama.
- Sesi: `SESSION_DRIVER=database`, `SESSION_ENCRYPT=true`, produksi `SESSION_SECURE_COOKIE=true`, `http_only`, `same_site=lax`.
- Semua form memakai `@csrf`; tidak ada route pengubah data dengan method GET.

## 3. Audit log berantai HMAC-SHA256

### Apa yang dicatat

Setiap tambah/ubah/hapus pada: `surat_alokasi`, `sa_harian`, `kuota_harian`, `jadwal_rute`, `realisasi`, `pengalihan`,
serta perubahan `pangkalan.indeks`, `pangkalan.frekuensi_kirim`, `pangkalan.pangkalan_besar`, dan `users.role/status`.
Penghapusan permanen data master (`pangkalan`, `users` berperan supir, `armada`) juga dicatat sebagai aksi `hapus`.
Untuk pangkalan, seluruh baris terkait (`kuota_harian`, `jadwal_rute`, `realisasi`, `pengalihan`, `notifikasi_wa`,
`indeks_bulanan`, `pengambilan_historis`) dihapus mengikuti urutan FK dan masing-masing dicatat sebagai aksi `hapus`.

Isi baris: pengguna, waktu, tabel, id record, aksi, nilai lama, nilai baru, alasan, IP.

### Rumus

```text
hash(n) = HMAC-SHA256( K , kanonik(n) + "|" + hash(n−1) )
hash(0) = "0000…0000" (64 karakter)
K       = AUDIT_HMAC_KEY di .env (di luar basis data)
```

`kanonik(n)` = `json_encode` dari array berurutan tetap:

```php
[
  'seq'           => (int) $seq,
  'id_user'       => (int) $idUser,
  'tabel_terkait' => $tabel,
  'id_record'     => $idRecord === null ? null : (int) $idRecord,
  'aksi'          => $aksi,
  'data_lama'     => $this->normalisasi($dataLama),   // ksort rekursif
  'data_baru'     => $this->normalisasi($dataBaru),
  'alasan'        => $alasan,
  'waktu'         => $waktu->format('Y-m-d H:i:s'),
]
// flags: JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION
```

**Normalisasi (penting)** — kolom JSON MySQL mengubah urutan kunci saat disimpan, jadi tanpa normalisasi
verifikasi akan gagal palsu:

- `ksort` rekursif untuk semua array asosiatif.
- Nilai hanya boleh: string, int, bool, null. Ubah Carbon/tanggal ke string `Y-m-d` atau `Y-m-d H:i:s`,
  ubah desimal (indeks) ke **string** (misal `"0.004054"`), jangan simpan float.
- Normalisasi dilakukan **sebelum disimpan** dan **saat verifikasi** dengan fungsi yang sama.

### Mencatat (aman untuk akses bersamaan)

```php
public function catat(User $user, string $tabel, ?int $idRecord, string $aksi,
                      ?array $lama, ?array $baru, ?string $alasan = null): AuditLog
{
    // HARUS dipanggil di dalam DB::transaction() milik operasi bisnisnya
    $head = DB::table('audit_chain_head')->where('id', 1)->lockForUpdate()->first();
    $seq  = $head->last_seq + 1;
    $waktu = now()->startOfSecond();
    $lama = $this->normalisasi($lama); $baru = $this->normalisasi($baru);
    $hash = $this->hitungHash($seq, $user->id_user, $tabel, $idRecord, $aksi, $lama, $baru, $alasan, $waktu, $head->last_hash);
    $log = AuditLog::create([... 'seq' => $seq, 'hash_sebelumnya' => $head->last_hash, 'hash_sha256' => $hash ...]);
    DB::table('audit_chain_head')->where('id', 1)->update(['last_seq' => $seq, 'last_hash' => $hash, 'updated_at' => now()]);
    return $log;
}
```

Bila `AUDIT_HMAC_KEY` kosong → aplikasi menolak mencatat (lempar exception) agar tidak ada log tanpa kunci.

### Verifikasi (F-12, `audit:verify`)

```text
expectedSeq = 1; prev = "0"*64
for row in audit_logs ORDER BY seq (chunk 1000):
    if row.seq != expectedSeq        -> PUTUS di seq expectedSeq (baris hilang/disisipkan)
    if row.hash_sebelumnya != prev   -> PUTUS di row.seq
    if hitungHash(row, prev) != row.hash_sha256 -> PUTUS di row.seq (isi diubah)
    prev = row.hash_sha256; expectedSeq++
akhir: bandingkan (expectedSeq-1, prev) dengan audit_chain_head dan baris terakhir file anchor
       -> beda berarti baris ujung dihapus
hasil: "Rantai valid (N baris)" atau "Rantai terputus pada baris #seq: <alasan>"
```

Gunakan `hash_equals()` untuk membandingkan hash.

### Anchor (cadangan hash ujung)

`audit:anchor` dijadwalkan harian 23:55: menambah satu baris `waktu;last_seq;last_hash` ke file `AUDIT_ANCHOR_PATH`
(di luar basis data). Pemilik dianjurkan mengunduh/mencatat isi anchor berkala ke tempat terpisah.

### Proteksi tambahan

- Model `AuditLog`: override `save()` untuk record yang sudah ada dan `delete()` → lempar exception.
- Halaman audit log hanya baca, hanya Pemilik.
- (Opsional, bila hosting mengizinkan) user MySQL aplikasi tanpa hak `UPDATE, DELETE` pada `audit_logs`.
- **Kunci HMAC dicadangkan terpisah** (misal di catatan Pemilik). Kunci hilang = log tidak bisa diverifikasi.
  Kunci tidak boleh diganti setelah go-live.

### Skenario uji KPI-07 (semua harus terdeteksi beserta posisinya)

1. Ubah `data_baru` baris #5 langsung lewat SQL → "terputus pada baris #5".
2. Hapus baris #5 → "terputus pada baris #5 (baris hilang)".
3. Sisipkan baris palsu dengan seq di tengah (setelah menggeser seq) → terdeteksi di baris sisipan.
4. Hapus baris terakhir → terdeteksi lewat perbandingan head/anchor.
5. Ubah isi baris #3 lalu hitung ulang `hash_sha256` memakai SHA-256 biasa (penyerang tidak tahu kunci) → terdeteksi di baris #3.

## 4. Validasi input dan keluaran

- FormRequest untuk setiap aksi simpan; tipe dan rentang dicek (integer ≥ 0, tanggal valid, enum).
- Nomor WhatsApp: hapus spasi/tanda hubung; `08…` → `628…`; regex `^62[0-9]{8,13}$`.
- `$fillable` eksplisit di setiap model; jangan `$guarded = []`.
- Output Blade memakai `{{ }}`. Data untuk JavaScript dikirim via `@json()` di dalam `<script type="application/json" id="...">`
  lalu dibaca `JSON.parse(...)` dari file JS.
- Upload berkas: tidak ada di versi ini.

## 5. Header keamanan dan HTTPS

`SecurityHeaders` middleware:

```text
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
Referrer-Policy: same-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline';
                         img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'
Strict-Transport-Security: max-age=31536000   (hanya bila produksi + HTTPS)
```

Konsekuensi CSP: **tidak ada `<script>` inline dan tidak ada atribut `onclick`**. Semua JS di `public/js/*.js`.

Produksi: `URL::forceScheme('https')` bila `APP_ENV=production` (diterapkan di `AppServiceProvider::boot`),
`APP_DEBUG=false`, halaman error 403/404/419/429/500 berbahasa Indonesia tanpa detail teknis.

Bila aplikasi berada di balik Cloudflare/load balancer, isi `TRUSTED_PROXIES` (daftar IP/CIDR dipisah koma,
tanpa `*`) agar IP pengguna untuk rate limit dan status HTTPS terbaca benar.

## 6. Checklist keamanan sebelum go-live

- [ ] Semua skenario lintas peran 403 (test hijau).
- [ ] Login dibatasi 5/menit; pesan gagal generik.
- [ ] Kata sandi di DB berawalan `$2y$` (bcrypt).
- [ ] `APP_DEBUG=false`, `APP_KEY` dan `AUDIT_HMAC_KEY` terisi dan dicadangkan.
- [ ] HTTPS aktif, HTTP dialihkan ke HTTPS, cookie secure.
- [ ] `audit:verify` → "Rantai valid"; 5 skenario KPI-07 terdeteksi di lingkungan uji.
- [ ] Akun demo tidak ada di produksi.
- [ ] Folder selain `public/` tidak bisa diakses dari browser (`/.env` → 403/404).
- [ ] Backup database harian berjalan.
