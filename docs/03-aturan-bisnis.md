# 03 — Aturan Bisnis (Sumber Kebenaran Hitungan)

Semua angka di file ini sudah dihitung dan **wajib dipakai sebagai test case**.
Implementasi ada di `app/Services/Kuota/KuotaRuleEngine.php`, `app/Services/Kpi/KpiService.php`,
dan `app/Services/Prediksi/SesService.php`.

---

## 1. Konstanta

Simpan di `config/kuota.php` (bukan di-hardcode tersebar):

```php
return [
    'batas_harian'      => 125,   // tabung per hari, pangkalan reguler
    'batas_bulanan'     => 2900,  // tabung per bulan kalender, pangkalan reguler
    'kelipatan_usulan'  => 5,     // usulan awal dibulatkan ke bawah ke kelipatan ini
    'min_periode_ses'   => 3,
    'hari_rasio_ambil'  => 30,    // jendela KPI rasio ambil & hari penuh
    'bulan_indeks'      => 3,     // jendela indeks bulanan otomatis
    'maks_sa_harian'    => 20000, // batas atas jumlah tabung per tanggal pada satu SA
];
```

## 2. Definisi data yang dipakai aturan

- **SA tanggal (D)** = `sa_harian.jumlah_tabung` pada tanggal yang dipilih.
- **SA minggu (W)** = jumlah semua `sa_harian.jumlah_tabung` dalam **dokumen SA yang sama** (`id_sa` sama) dengan tanggal yang dipilih.
- **Total bulan berjalan pangkalan (M)** = jumlah `kuota_harian.kuota_tabung` pangkalan itu pada **bulan kalender yang sama**,
  **tidak termasuk tanggal yang sedang dihitung**, **ditambah** jumlah `pengalihan.jumlah_dialihkan` yang diterima pangkalan itu pada bulan yang sama.
  **[KONFIRMASI ke perusahaan: apakah pengalihan masuk dihitung ke batas. Asumsi: ya.]**
- **Pangkalan dicentang** = dipilih admin sebagai penerima gas pada tanggal itu. Hanya pangkalan dicentang yang disimpan
  ke `kuota_harian`. Pangkalan tidak dicentang dianggap kuota 0 (tidak dibuat barisnya).

### 2a. Indeks pangkalan otomatis

- Indeks bulan **M** = pengambilan pangkalan pada tiga bulan kalender penuh sebelum M ÷ total pengambilan semua
  pangkalan aktif pada periode yang sama, dibulatkan 6 desimal. Contoh: indeks November 2026 memakai pengambilan
  Agustus, September, dan Oktober 2026.
- Pengambilan berasal dari realisasi berstatus `dikonfirmasi`/`dikoreksi` ditambah pengalihan masuk. Bila suatu bulan
  **belum memiliki realisasi sistem sama sekali**, bulan itu memakai `pengambilan_historis` yang diisi admin.
  Pemilihan sumber dilakukan per bulan, bukan per pangkalan. Campuran bulan sistem dan historis dicatat `campuran`.
- Pangkalan yang tidak punya pengambilan pada periode tersebut mendapat indeks **NULL** (bukan 0 dan bukan memakai
  indeks lama). Total pengambilan 0 berarti tidak ada data yang diubah.
- Hasil disimpan per pangkalan per bulan di `indeks_bulanan`; `pangkalan.indeks` mengikuti baris bulan terbaru.
- Perhitungan berjalan otomatis tanggal 1 pukul 00.10 melalui `php artisan indeks:hitung-bulanan`. Bila perlu dihitung
  ulang, gunakan `--bulan=YYYY-MM --ulang`. Setiap perubahan indeks dicatat di audit log dengan alasan
  `Indeks otomatis <Bulan YYYY> dari <periode>`.
- RBR memakai indeks bulan tanggal SA. Bila belum ada baris `indeks_bulanan` untuk bulan itu, indeks lama di
  `pangkalan.indeks` dipakai sebagai fallback kompatibilitas data.

### 2b. Frekuensi kirim otomatis

Frekuensi kirim per minggu tiap pangkalan dihitung ulang **setiap kali SA baru disimpan**
(`SuratAlokasiService::simpan()`, satu transaksi dengan penyimpanan SA).

- **SA basis** = satu dokumen SA terakhir yang `periode_akhir`-nya sebelum `periode_awal` SA baru dan sudah lewat
  (≤ hari ini).
- **Hari kerja SA basis** = jumlah hari Senin–Sabtu pada periode SA basis.
- **Hari kirim** = jumlah tanggal berbeda pada SA basis (jadwal dari kuota SA basis) dengan
  `realisasi.tabung_terkirim > 0`.
- **Rumus**: frekuensi = hari kirim bila hari kerja ≤ 7; selain itu `round(hari kirim × 6 ÷ hari kerja)`.
  Dibulatkan ke terdekat (0,5 ke atas), lalu dijepit 1–7.

| SA basis (hari kerja) | Hari kirim | Hitungan | Frekuensi |
|---|---|---|---|
| 6 (normal) | 3 | apa adanya | 3 |
| 6 (normal) | 2 | apa adanya | 2 |
| 7 (mis. 1–8/8) | 3 | apa adanya | 3 |
| 7 | 2 | apa adanya | 2 |
| 12 (SA 2 minggu) | 6 | 6 × 6 ÷ 12 = 3 | 3 |
| 12 | 9 | 9 × 6 ÷ 12 = 4,5 → 5 | 5 |

- **Nilai lama dipertahankan** bila: belum ada SA basis; hari kerja SA basis < 3 (periode terlalu pendek);
  pangkalan tidak punya kiriman pada SA basis; atau ada jadwal pangkalan pada SA basis yang belum punya realisasi.
- **Audit**: hanya pangkalan yang berubah, dengan alasan `Frekuensi otomatis dari SA 26–31/10 (2026)`.
- **Data Master**: frekuensi diisi sekali saat Tambah pangkalan; saat Ubah hanya ditampilkan (read-only) dan tidak
  lagi termasuk perubahan yang wajib beralasan.
- **Command**: `php artisan frekuensi:lihat --sa=<id>` (pratinjau tanpa menyimpan) dan
  `php artisan frekuensi:hitung --sa=<id> [--kering]` (hitung ulang manual; `--kering` = tanpa menyimpan).

## 3. Aturan RBR R1–R9

Urutan pemeriksaan untuk pembagian kuota: **R1 → R2 → R3 → R4 → R5 → R6**. R7–R9 untuk realisasi dan pengalihan.

| Kode | Aturan |
|---|---|
| R1 | IF tanggal tidak ada di SA (mis. Minggu), pangkalan tidak dicentang, atau D = 0 (hari libur) THEN kuota = 0. Tanggal merah fakultatif mengikuti angka SA, kuota **tidak digeser**. |
| R2 | IF pangkalan dicentang THEN jatah mingguan = ROUND(indeks bulan SA × W); usulan awal = ⌊ jatah ÷ frekuensi ÷ 5 ⌋ × 5. Admin boleh mengubah usulan awal dengan **alasan** (tercatat). Indeks kosong → usulan kosong, admin wajib isi manual (dengan alasan). |
| R3 | IF pangkalan ditandai **besar** THEN usulan **tidak dipotong** R4/R5. Bila usulan > 125 atau M + usulan > 2.900, status = `melampaui_standar` dan dicatat di audit log. |
| R4 | IF reguler AND usulan > 125 THEN kuota = 125 (status `dipotong_harian`). |
| R5 | IF reguler AND M + kuota > 2.900 THEN kuota = max(0, 2.900 − M) (status `dipotong_bulanan`). |
| R6 | IF Σ kuota akhir seluruh pangkalan > D THEN **pembagian ditolak** (tidak disimpan). Bagian yang terpotong R4/R5 ditampilkan sebagai **terpotong**; D − Σ kuota ditampilkan sebagai **belum terbagi**. |
| R7 | IF tabung terkirim < kuota terjadwal THEN sisa = kuota − terkirim. (Terkirim > kuota → ditolak.) |
| R8 | IF ada sisa THEN admin memilih pangkalan penerima; sistem memeriksa batas harian dan bulanan penerima. |
| R9 | IF batas penerima aman THEN pengalihan dicatat + WhatsApp dikirim, ELSE tampil peringatan dan pengalihan tidak disimpan. |

### Pseudocode pembagian kuota

```text
function hitungKuota(tanggal, daftarPangkalanDicentang, usulanManual[]):
    saHarian = cari sa_harian pada tanggal
    if saHarian == null or saHarian.jumlah_tabung == 0:         # R1
        return semua kuota = 0, status 'nol'
    if daftarPangkalanDicentang kosong:
        error "Pilih minimal satu pangkalan"
    W = sum(sa_harian.jumlah_tabung where id_sa = saHarian.id_sa)
    for p in daftarPangkalanDicentang:
        indeks = indeksBulanan(p, tanggal) ?? p.indeks   # baris bulan SA, fallback data lama
        if usulanManual[p] ada:                                    # R2 (diubah admin, wajib alasan)
            usulan = usulanManual[p]
        else if indeks == null:
            usulan = null   -> tampilkan kosong, admin harus isi
        else:
            jatah  = roundHalfUp(indeks * W)                       # R2
            usulan = intdiv(jatah, p.frekuensi_kirim * 5) * 5
        M = totalBulanBerjalan(p, tanggal)
        if p.pangkalan_besar:                                      # R3
            kuota = usulan
            status = (usulan > 125 or M + usulan > 2900) ? 'melampaui_standar' : 'aman'
        else:
            kuota = usulan; status = 'aman'
            if kuota > 125: kuota = 125; status = 'dipotong_harian'               # R4
            if M + kuota > 2900: kuota = max(0, 2900 - M); status = 'dipotong_bulanan'  # R5
        terpotong[p] = usulan - kuota
    total = sum(kuota)
    belumTerbagi = saHarian.jumlah_tabung - total
    bolehSimpan = total <= saHarian.jumlah_tabung                   # R6
```

Catatan implementasi:

- Hitung `ROUND(indeks × W)` dengan **aritmetika integer** agar tidak ada galat float:
  `indeksMikro = (int) round(indeks * 1_000_000)` lalu `jatah = intdiv(indeksMikro * W + 500_000, 1_000_000)`.
- Fungsi `hitungKuota` **murni** (tidak menyimpan). Penyimpanan dilakukan `PembagianKuotaService::simpan()`
  yang memanggil ulang `hitungKuota` di server (jangan percaya angka dari browser), memvalidasi R6,
  lalu menyimpan dalam satu transaksi + audit log.
- Bila status satu baris `dipotong_harian` lalu juga terkena R5, status akhirnya `dipotong_bulanan`.
- Kuota pangkalan yang **sudah punya realisasi** tidak boleh diubah lewat pembagian ulang (tolak dengan pesan).

### Contoh lengkap (fixture test `KuotaRuleEngineTest`)

SA "Reguler Minggu IV Agustus 2026": 24–29 Agustus 2026 (Senin–Sabtu), masing-masing **3.080** tabung,
**W = 18.480**. Minggu 30 Agustus tidak ada di SA. Tanggal dihitung: **24 Agustus 2026** (D = 3.080).

| Pangkalan | Indeks | Frek | Besar | M | Jatah | Usulan | Kuota akhir | Status | Terpotong |
|---|---|---|---|---|---|---|---|---|---|
| PKL-001 | 0,004054 | 3 | Tidak | 0 | 75 | 25 | **25** | aman | 0 |
| PKL-002 | 0,021200 | 3 | Tidak | 0 | 392 | 130 | **125** | dipotong_harian | 5 |
| PKL-003 | 0,022800 | 3 | Ya | 0 | 421 | 140 | **140** | melampaui_standar | 0 |
| PKL-004 | 0,016300 | 3 | Tidak | 2.860 | 301 | 100 | **40** | dipotong_bulanan | 60 |
| PKL-005 | (kosong) | 2 | Tidak | 0 | - | 50 (manual + alasan) | **50** | aman | 0 |
| PKL-006 | 0,008000 | 3 | Tidak | 0 | tidak dicentang | - | **0** (tidak disimpan) | - | - |

Hasil: Σ kuota = **380**, terpotong = **65**, belum terbagi = 3.080 − 380 = **2.700**, boleh disimpan.

Kasus tambahan:

- Pangkalan besar dengan M = 2.950 dan usulan 125 → kuota **125**, status `melampaui_standar`, audit log tercatat.
- Tanggal 30 Agustus 2026 (tidak ada di SA) → semua kuota 0, tombol simpan tidak tersedia.
- SA harian bernilai 0 (hari libur) → semua kuota 0.
- Bila D diubah menjadi 300 dengan pangkalan yang sama → Σ 380 > 300 → **ditolak** (R6).
- Tidak ada pangkalan dicentang → error "Pilih minimal satu pangkalan".

## 4. Input SA

- Header SA: `nomor_sa` (unik), `jenis_sa` (Reguler / Tambahan / lainnya), `periode_awal`, `periode_akhir`, `total_alokasi`
  (angka total **yang tertulis di dokumen**), `tanggal_terima`.
- Baris harian: tanggal di dalam periode, `jumlah_tabung` integer ≥ 0. Tanggal yang tidak tercantum (Minggu) **tidak diinput**.
  Batas atas per tanggal `config('kuota.maks_sa_harian')` = **20.000 tabung** (mencegah salah input; dicek di server dan JS).
- **Validasi total**: Σ jumlah_tabung harian **harus sama** dengan `total_alokasi`. Tidak sama → tidak disimpan, tampilkan selisih.
- **Penambahan** (SA tidak direvisi, hanya ditambah): admin mengubah jumlah pada satu tanggal dengan alasan wajib.
  `total_alokasi` ikut diperbarui; audit log mencatat nilai lama dan baru. Penurunan jumlah di bawah Σ kuota
  yang sudah dibagi pada tanggal itu **ditolak**.

## 5. Realisasi (R7)

- Supir hanya bisa mengonfirmasi jadwal **miliknya** (armada yang dipegangnya) dan **tanggal hari ini**
  (**[KONFIRMASI]**: apakah boleh konfirmasi susulan H+1; default tidak boleh, admin yang mengoreksi).
- Wajib menandai "tanda tangan surat jalan sudah diterima".
- `0 ≤ tabung_terkirim ≤ kuota_tabung`. `sisa_kuota = kuota_tabung − tabung_terkirim`.
- Setelah tersimpan, status `dikonfirmasi`, tidak bisa diubah supir. Koreksi oleh admin wajib alasan (audit log).
- Bila `sisa_kuota > 0` → notifikasi database ke semua Admin ("PKL-xxx sisa 5 tabung").

Contoh: kuota 125, terkirim 120 → sisa **5**. Terkirim 130 → **ditolak**.

## 6. Pengalihan (R8–R9)

- Sumber: realisasi dengan `sisa_kuota > 0`. **Sisa tersedia** = `sisa_kuota − Σ pengalihan.jumlah_dialihkan` dari realisasi itu.
- `1 ≤ jumlah ≤ sisa tersedia`. Penerima ≠ pangkalan asal. Boleh beda area.
- Tanggal pengalihan = tanggal jadwal asal.
- Pemeriksaan batas penerima (pangkalan reguler), pada tanggal itu:
  - **Harian**: kuota_tabung penerima pada tanggal itu (0 bila tidak ada) + pengalihan masuk tanggal itu + jumlah ≤ **125**.
  - **Bulanan**: M penerima (definisi di atas, termasuk kuota tanggal itu) + jumlah ≤ **2.900**.
  - Pangkalan besar: tidak dibatasi, tetapi bila melewati batas tampil label "melampaui batas standar" dan tercatat.
- Aman → simpan pengalihan + audit log + antrekan WhatsApp `tambahan_kuota` ke penerima. Tidak aman → peringatan merah, tidak disimpan.

Contoh: asal sisa 5; penerima reguler sudah berkuota 120 hari itu, M = 2.000 → 120 + 5 = 125 ≤ 125 dan 2.005 ≤ 2.900 → **aman**.
Penerima berkuota 122 → 127 > 125 → **ditolak**.

## 7. KPI dashboard

Semua dihitung dari realisasi berstatus `dikonfirmasi`. Filter: rentang tanggal dan area.

| KPI | Rumus |
|---|---|
| Kuota terjadwal | Σ kuota_tabung yang punya jadwal pada rentang |
| Realisasi | Σ tabung_terkirim |
| Jumlah pengalihan | count(pengalihan) dan Σ jumlah_dialihkan |
| Realisasi per area | Σ tabung_terkirim dikelompokkan `pangkalan.area` |
| **Rasio ambil** (30 hari) | Σ tabung_terkirim ÷ Σ kuota_tabung per pangkalan, dalam % (1 desimal) |
| **Tidak diambil** (30 hari) | Σ (kuota_tabung − tabung_terkirim) per pangkalan pada jendela 30 hari yang sama dengan rasio ambil |
| **Hari penuh** (30 hari) | jumlah hari kirim dengan sisa_kuota = 0, ditampilkan "x dari y hari kirim" |
| **Indeks** | `indeks_bulanan.indeks` pangkalan pada bulan tanggal akhir, 6 desimal; NULL ditampilkan &mdash; |
| **Status batas** | "Lewat" bila pada jendela 30 hari ada hari dengan (terkirim + pengalihan masuk) > 125 atau bulan dengan total > 2.900; selain itu "Normal" |

Contoh: kuota 4 hari kirim [125, 125, 100, 125], terkirim [125, 120, 100, 125] → rasio ambil = 470 ÷ 475 = **98,9%**,
hari penuh = **3 dari 4**, tidak diambil = **5 tabung**.

Indeks berasal dari perhitungan otomatis tanggal 1 dari tiga bulan terakhir (lihat bagian 2a), bukan dari input data master.
Halaman KPI menampilkannya dalam satu kolom (bulan berjalan). Perubahan indeks dicatat sistem, sedangkan admin tetap dapat
menyesuaikan **usulan kuota** di halaman Pembagian Kuota dengan alasan. **Tidak ada skor atau peringkat otomatis.**

## 8. Prediksi kebutuhan (SES) dan MAPE

- **Periode**: default **bulanan** (bisa dipilih mingguan). **[KONFIRMASI ke perusahaan]**
- **Data aktual X(t)** per pangkalan per periode = Σ `tabung_terkirim` + Σ pengalihan masuk pada periode itu.
  Hanya periode yang sudah selesai (bulan berjalan tidak dipakai).
- **Minimal 3 periode**; kurang → "Data belum cukup untuk prediksi", tanpa angka.
- Rumus: F(1) = X(1); F(t+1) = α·X(t) + (1 − α)·F(t).
- MAPE = rata-rata |X(t) − F(t)| ÷ X(t) × 100% untuk t = 2..n, **lewati X(t) = 0**.
- Prediksi periode berikutnya = F(n+1), ditampilkan dibulatkan ke integer (tabung).
- **Tampilan MAPE = 2 desimal** (revisi dosen), mis. MAPE 3,5392% ditampilkan **3,54%**. Nilai 4 desimal pada tabel
  contoh di bawah adalah angka perhitungan untuk pengujian, bukan format tampilan halaman.
- **Pemilihan α**: coba 0,1; 0,2; …; 0,9 → ambil MAPE terkecil (seri: ambil α terkecil). Nilai α dipilih **otomatis oleh
  server**; pengguna tidak memilih α dan halaman hanya memakai satu tombol **Hitung Prediksi** (revisi dosen).
- **Pembanding (KPI-09)**: Moving Average 3 periode, F(t) = rata-rata X(t−3..t−1) untuk t ≥ 4, MAPE dihitung sama.
  Rumus tetap tersedia di `SesService` dan diuji, tetapi kartu pembanding **tidak ditampilkan** di halaman (revisi dosen).
- Hasil prediksi **tidak** mengubah kuota apa pun.

### Contoh (fixture test `SesServiceTest`)

X = [310, 295, 320, 305, 330, 315] (6 bulan).

| α | F(2..7) | MAPE | Prediksi F(7) |
|---|---|---|---|
| 0,1 | 310,00; 308,50; 309,65; 309,19; 311,27; **311,64** | **3,5392%** | 311,64 → 312 |
| 0,3 | 310,00; 305,50; 309,85; 308,39; 314,88; **314,91** | **3,5585%** | 314,91 → 315 |
| 0,5 | 310,00; 302,50; 311,25; 308,12; 319,06; **317,03** | 4,1042% | 317,03 → 317 |
| 0,9 | 310,00; 296,50; 317,65; 306,26; 327,63; **316,26** | 5,5554% | 316,26 → 316 |

α terbaik = **0,1** (MAPE 3,5392%). Moving Average 3 → MAPE **3,0739%**, prediksi 316,67.
(Angka MA dipakai sebagai fixture uji service, tidak ditampilkan pada halaman prediksi.)

Data X = [310, 295] → "Data belum cukup untuk prediksi".

## 9. Rekap bulanan (F-13)

CSV (pemisah `;`, UTF-8 dengan BOM agar rapi di Excel) per pangkalan untuk bulan terpilih:
`kode_pangkalan; nama; area; hari_kirim; total_kuota; total_terkirim; total_sisa; pengalihan_keluar; pengalihan_masuk; rasio_ambil_persen`.
Angka harus sama dengan KPI dashboard untuk rentang bulan yang sama.
