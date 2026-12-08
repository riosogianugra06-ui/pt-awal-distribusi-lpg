# -*- coding: utf-8 -*-
"""Rapikan kolom EXPECTED RESULT di docs/TESTCASE.xlsx.

Revisi dosen: Expected Result berisi hasil akhir yang diharapkan, bukan
kumpulan langkah pemeriksaan atau detail antarmuka. Seluruh angka diambil
dari isi test case yang sudah ada; tidak ada aturan bisnis baru.

Jalankan: python scripts/rapikan_expected_result.py
"""

import openpyxl

HASIL = {
    # ----- Fungsional (TC-001 s.d. TC-046) -----
    "TC-001": "Sistem berhasil memasukkan Admin ke Ringkasan Hari Ini, Pemilik ke Ringkasan, dan Supir ke Jadwal Hari Ini dengan menu sesuai peran (Supir tanpa menu samping).",
    "TC-002": "Sistem berhasil menolak password salah, username tidak terdaftar, dan akun nonaktif dengan pesan \"Username atau kata sandi salah\", serta menahan kolom kosong di /login.",
    "TC-003": "Sistem berhasil membatasi percobaan login ke-6 dalam satu menit dengan halaman 429 dan mengizinkan login setelah 61 detik.",
    "TC-004": "Sistem berhasil menolak ketiga akses lintas peran dengan halaman 403 tanpa menampilkan data, sedangkan Admin tetap dapat membuka Data Master.",
    "TC-005": "Sistem berhasil mengalihkan pengguna yang sudah keluar ke /login tanpa menampilkan halaman pangkalan.",
    "TC-006": "Sistem berhasil menolak password lama salah, password 7 karakter, kolom kosong, dan konfirmasi berbeda, lalu menyimpan password \"Gas20261\" yang dapat dipakai login sebelum dikembalikan ke \"admin123!\".",
    "TC-007": "Sistem berhasil membuat akun admin3 dengan kata sandi sementara 10 karakter, menolak username ganda dan format salah, mengunci akun saat nonaktif, serta mengizinkan login setelah diaktifkan dan direset.",
    "TC-008": "Sistem berhasil menyimpan PKL-117 dengan No. WhatsApp 6281234567890, Indeks \"Belum ada\", dan frekuensi 3, serta menolak kode ganda, WhatsApp tidak valid, dan format kode PK-01.",
    "TC-009": "Sistem berhasil menyimpan SA-REG-2026-11-03, memperbarui frekuensi kirim yang tetap hanya-baca (1–7), menolak penanda pangkalan besar tanpa alasan, dan mencatat perubahan di audit log.",
    "TC-010": "Sistem berhasil menampilkan 25 baris di halaman 1 dari 117 data, 17 baris di halaman 5, hanya PKL-005 untuk pencarian \"PKL-005\", pesan \"Tidak ada data pangkalan.\" untuk \"PKL-999\", dan 29 data Area 3 dalam 2 halaman.",
    "TC-011": "Sistem berhasil menonaktifkan PKL-116 (tidak dihapus permanen) dan menghilangkannya dari Pembagian Kuota 30.10.2026 yang tersisa 50 penerima.",
    "TC-012": "Sistem berhasil menyimpan supir5 dan supir6, mengizinkan supir5 login ke Jadwal Hari Ini, serta menolak username ganda, format username salah, sandi 7 karakter, nama kosong, dan telepon tidak valid.",
    "TC-013": "Sistem berhasil menyimpan Armada 5 untuk supir5, menghapus Armada 6, dan menolak nopol ganda serta kapasitas −1; supir5 tidak lagi muncul pada pilihan supir.",
    "TC-014": "Sistem berhasil menyimpan SA-REG-2026-11-01 dengan total 18.480 yang cocok dan membuat tanggal 02.11–07.11.2026 tersedia pada Pembagian Kuota.",
    "TC-015": "Sistem berhasil menolak SA-REG-2026-11-04 karena selisih 180 tabung (atau 1 tabung), dengan tombol Simpan SA nonaktif dan SA tidak muncul pada daftar.",
    "TC-016": "Sistem berhasil menolak seluruh input SA tidak valid (jumlah non-angka, negatif, desimal, tanggal di luar periode, nomor ganda, dan jumlah di atas 20.000) tanpa menyimpan SA.",
    "TC-017": "Sistem berhasil mengubah jumlah SA 03.11.2026 menjadi 3.200 (total 18.600), menyimpan pembagian 04.11.2026 sebesar 150 tabung, menolak penurunan di bawah kuota, dan mencatat setiap perubahan di audit log.",
    "TC-018": "Sistem berhasil menghasilkan usulan hanya untuk 57 pangkalan yang dicentang, satu pangkalan bila hanya PKL-001 dicentang, dan pesan \"Pilih minimal satu pangkalan\" bila tanpa centang.",
    "TC-019": "Sistem berhasil menghitung usulan awal PKL-001 35 tabung dan PKL-005 45 tabung dari SA minggu 18.600, serta memberi keterangan \"Indeks kosong: isi usulan manual\" untuk PKL-009.",
    "TC-020": "Sistem berhasil menyimpan SA dengan jumlah 0 pada 14.11.2026, menghasilkan kuota 0 untuk seluruh 116 pangkalan, dan tidak menampilkan tanggal Minggu 08.11.2026.",
    "TC-021": "Sistem berhasil mempertahankan usulan 124 dan 125 serta memotong usulan 126 menjadi kuota akhir 125 dengan keterangan \"Dipotong batas 125/hari\".",
    "TC-022": "Sistem berhasil membatasi kuota PKL-002 menjadi 100, 99, 40, dan 0 tabung untuk sisa jatah M 2.800, 2.801, 2.860, dan 2.900, lalu mengembalikan data 04.11.2026 ke 35 dan 115 tabung.",
    "TC-023": "Sistem berhasil menyimpan kuota PKL-003 sebesar 140 tabung tanpa dipotong, berstatus \"Besar: melampaui batas standar\", dan tercatat di audit log.",
    "TC-024": "Sistem berhasil mengizinkan simpan pada total 3.080 yang sama dengan SA dan menolak total 3.081 serta 3.100 dengan kartu \"Melebihi SA\" dan tombol Simpan nonaktif.",
    "TC-025": "Sistem berhasil menyimpan pembagian 175 tabung (PKL-001 50 dan PKL-005 125 yang dipotong) setelah alasan diisi, menolak usulan negatif, dan mencatat alasan di audit log.",
    "TC-026": "Sistem berhasil mengunci ke-50 pangkalan penerima 30.10.2026 sehingga kuota PKL-002 tetap 125 tabung dan tidak dapat diubah.",
    "TC-027": "Sistem berhasil menyimpan pembagian 360 tabung untuk 4 pangkalan, menyusun rute otomatis per area, menyimpan urutan PKL-005 lalu PKL-001, dan menolak penugasan ulang kuota yang sudah terjadwal.",
    "TC-028": "Sistem berhasil mengantrekan notifikasi WhatsApp untuk 2 jadwal Armada 1 dengan status Menunggu.",
    "TC-029": "Sistem berhasil mengantrekan ulang notifikasi PKL-005 yang gagal dan mengubah statusnya menjadi Menunggu.",
    "TC-030": "Sistem berhasil menampilkan jadwal supir1 (PKL-005 60 dan PKL-001 100 tabung), jadwal supir2 (PKL-002 120 tabung), dan menolak akses supir1 ke jadwal supir2 dengan 403.",
    "TC-031": "Sistem berhasil menyimpan realisasi PKL-001 85 tabung (sisa 15), PKL-005 60 (sisa 0), dan PKL-002 0 (sisa 120), serta menolak jumlah di atas kuota dan konfirmasi tanpa tanda tangan.",
    "TC-032": "Sistem berhasil mengoreksi realisasi PKL-001 menjadi 90 tabung dengan alasan sehingga sisa 10 dan status Dikoreksi, serta menolak koreksi tanpa alasan atau di atas kuota.",
    "TC-033": "Sistem berhasil menampilkan 2 notifikasi belum dibaca di lonceng, menandai notifikasi yang diklik sebagai dibaca, dan mengirimkannya ke seluruh Admin aktif.",
    "TC-034": "Sistem berhasil menerima pengalihan 1–10 tabung dari PKL-001 ke PKL-004 lintas area serta menolak jumlah 0 dan 11, penerima sama dengan asal, dan pangkalan nonaktif.",
    "TC-035": "Sistem berhasil mengizinkan pengalihan 5 tabung ke PKL-002 (tepat 125), menolak 6 tabung (126), dan mengecualikan PKL-003 dari batas standar.",
    "TC-036": "Sistem berhasil menyimpan pengalihan 10 tabung ke PKL-004, mengurangi sisa PKL-001 menjadi 0, dan mengantrekan notifikasi WhatsApp dengan catatan audit log.",
    "TC-037": "Sistem berhasil menampilkan catatan audit lengkap untuk sembilan tabel dengan nilai lama → baru dan alasan, termasuk koreksi Realisasi 85 → 90 tabung.",
    "TC-038": "Sistem berhasil menampilkan nomor urut berurutan dan hash pada setiap baris serta menyatakan \"Rantai valid: seluruh N catatan cocok.\"",
    "TC-039": "Sistem berhasil menyajikan audit log hanya-baca untuk Pemilik dengan 50 baris per halaman dan filter pengguna, aksi, serta tabel yang sesuai.",
    "TC-040": "Sistem berhasil menampilkan ringkasan Oktober 2026 (kuota 86.040, realisasi 84.980, rasio 98,8%, pengalihan 186 kali/1.060 tabung), rincian per area, angka 0 untuk periode kosong, dan hasil yang sama untuk Pemilik.",
    "TC-041": "Sistem berhasil menampilkan PKL-001 (447; 3; 99,3%; 12/13), PKL-006 (631; 0; 100,0%; 13/13), urutan rasio terendah dengan PKL-022 91,9% teratas, tanpa kolom skor atau peringkat.",
    "TC-042": "Sistem berhasil menampilkan indeks PKL-001 0,005691 setelah hitung ulang, PKL-009 \"Belum ada\", dan filter \"Lewat batas saja\" hanya menampilkan PKL-003.",
    "TC-043": "Sistem berhasil menghitung dan menampilkan prediksi kebutuhan PKL-007 untuk November 2026 sebesar 991 tabung, dengan α terbaik 0,1 dan MAPE 2,7969% (kategori Sangat baik).",
    "TC-044": "Sistem berhasil memilih α terbaik secara otomatis: periode bulanan α 0,1 (MAPE 2,7969%; prediksi 991 tabung) dan periode mingguan α 0,9 (MAPE 7,5954%; prediksi 225 tabung).",
    "TC-045": "Sistem berhasil menampilkan pesan \"Data belum cukup untuk prediksi\" untuk PKL-009, sedangkan PKL-007 tetap menghasilkan prediksi 991 tabung tanpa mengubah kuota; Pemilik memperoleh hasil yang sama.",
    "TC-046": "Sistem berhasil menyediakan rekap Agustus–Oktober 2026 dan mengunduh CSV Oktober dengan 115 baris, total kuota 86.040, dan total terkirim 84.980.",

    # ----- Nonfungsional (TC-047 s.d. TC-091) -----
    "TC-047": "Sistem berhasil mendeteksi setiap perubahan langsung pada audit log dengan pesan \"Rantai terputus pada baris #N\" dan kembali menyatakan \"Rantai valid\" setelah data dikembalikan.",
    "TC-048": "Sistem berhasil menulis nomor urut dan hash terakhir ke audit-anchor.log dan verifikasi menyatakan \"Rantai valid (N baris)\".",
    "TC-049": "Sistem berhasil memuat Ringkasan Hari Ini dan Kinerja Pangkalan ≤ 3 detik serta menyelesaikan Hitung Ulang 116 pangkalan dan unduh rekap ≤ 10 detik.",
    "TC-050": "Sistem berhasil menyimpan password sebagai bcrypt $2y$12$ tanpa plaintext di log, menolak seluruh akses lintas peran dengan 403, dan mengalihkan tamu ke halaman login.",
    "TC-051": "Sistem berhasil menolak POST tanpa CSRF (419) dan GET ubah/hapus/keluar (405), menampilkan XSS sebagai teks, serta menolak input SQL tanpa perubahan data.",
    "TC-052": "Sistem berhasil mengirim header CSP, X-Frame-Options DENY, X-Content-Type-Options nosniff, dan Referrer-Policy same-origin, serta mengalihkan HTTP ke HTTPS dengan cookie Secure dan HttpOnly di produksi.",
    "TC-053": "Sistem berhasil mendeteksi 100% manipulasi audit beserta nomor baris, menolak update dan delete pada model audit, dan seluruh test terkait lolos.",
    "TC-054": "Sistem berhasil menghasilkan kuota akhir yang sama dengan hitungan manual pada seluruh kasus uji (jumlah 380, terpotong 65, belum terbagi 2.700).",
    "TC-055": "Sistem berhasil menghasilkan prediksi 991 tabung, α 0,1, dan MAPE 2,7969% untuk PKL-007, sama dengan hitungan manual dan unit test.",
    "TC-056": "Sistem berhasil mengirim ≥ 95% notifikasi jadwal dengan retry maksimal 3 kali dan memulihkan cadangan harian hingga verifikasi menyatakan \"Rantai valid\".",
    "TC-057": "Sistem berhasil menjalankan TC-001, TC-018, dan TC-031 di Chrome, Edge, dan Firefox dengan scrollWidth ≤ 360 pada layar Supir.",
    "TC-058": "Sistem berhasil menyelesaikan konfirmasi realisasi satu pangkalan ≤ 1 menit dengan teks berbahasa Indonesia dan setiap warna status disertai teks.",
    "TC-059": "Sistem berhasil menjalankan seluruh test otomatis tanpa kegagalan, memenuhi RTM, dan berjalan di PHP 8.3 + MySQL/MariaDB tanpa build front-end.",
    "TC-060": "Sistem berhasil memuat halaman login dengan rata-rata ≤ 2 detik tanpa permintaan gagal selain favicon.",
    "TC-061": "Sistem berhasil memuat Ringkasan Hari Ini dengan rata-rata ≤ 3 detik dan kartu serta grafik tampil tanpa error.",
    "TC-062": "Sistem berhasil memuat Kinerja Pangkalan satu bulan dengan rata-rata ≤ 3 detik dan tabel serta ringkasan area tampil lengkap.",
    "TC-063": "Sistem berhasil menyelesaikan Hitung Ulang 116 pangkalan ≤ 10 detik dan memberikan usulan kepada seluruh pangkalan tanpa timeout atau error 500.",
    "TC-064": "Sistem berhasil mengunduh CSV 115 pangkalan ≤ 10 detik dengan berkas tidak kosong.",
    "TC-065": "Sistem berhasil menyimpan password dengan hash $2y$12$ dan tidak menyimpan plaintext di tabel users maupun log.",
    "TC-066": "Sistem berhasil mengganti session ID setelah login dan menolak cookie lama setelah logout dengan alihan ke /login.",
    "TC-067": "Sistem berhasil memberikan cookie sesi HttpOnly, SameSite=Lax, dan Secure di lingkungan produksi HTTPS.",
    "TC-068": "Sistem berhasil membatasi login ke-6 dalam satu menit dengan status 429 dan mengizinkan login setelah 61 detik.",
    "TC-069": "Sistem berhasil menolak POST tanpa token CSRF dengan status 419 tanpa menyimpan PKL-130.",
    "TC-070": "Sistem berhasil menampilkan payload XSS sebagai teks pada kolom pencarian tanpa pop-up alert(1) atau error JavaScript.",
    "TC-071": "Sistem berhasil menyimpan nama pangkalan berisi skrip sebagai teks dan menampilkannya tanpa pop-up.",
    "TC-072": "Sistem berhasil menolak kedua percobaan SQL injection pada login dengan pesan \"Username atau kata sandi salah\" tanpa error SQL.",
    "TC-073": "Sistem berhasil menampilkan hasil aman \"Tidak ada data pangkalan.\" untuk input SQL pada pencarian tanpa error atau perubahan data.",
    "TC-074": "Sistem berhasil menolak akses jadwal supir lain dengan 403 dan menampilkan 404 untuk ID yang tidak ada.",
    "TC-075": "Sistem berhasil mengabaikan field role dan status yang dikirim lewat POST sehingga tidak ada akun yang berubah peran atau status.",
    "TC-076": "Sistem berhasil mengirim CSP, X-Frame-Options DENY, X-Content-Type-Options nosniff, Referrer-Policy same-origin, dan Permissions-Policy pada respons.",
    "TC-077": "Sistem berhasil membatasi retry WhatsApp maksimal 3 kali dan menetapkan status gagal dengan respons terakhir tercatat di respons_gateway.",
    "TC-078": "Sistem berhasil mempertahankan status gagal dan jumlah percobaan 3 tanpa retry tanpa batas.",
    "TC-079": "Sistem berhasil mencatat job gagal di failed_jobs dan memindahkannya kembali ke antrean melalui queue:retry all.",
    "TC-080": "Sistem berhasil menyediakan cadangan harian dan memulihkannya hingga audit:verify menyatakan \"Rantai valid\".",
    "TC-081": "Sistem berhasil menggagalkan simpan secara transaksional sehingga tidak ada kuota_harian setengah tersimpan maupun audit log yatim.",
    "TC-082": "Sistem berhasil menjalankan TC-001, TC-018, dan TC-031 di ketiga browser tanpa error JavaScript yang menghentikan fungsi.",
    "TC-083": "Sistem berhasil menampilkan halaman Supir pada lebar 360 piksel dengan scrollWidth ≤ 360 dan tanpa scroll horizontal.",
    "TC-084": "Sistem berhasil menampilkan layout responsif pada 768, 1024, dan 1440 piksel tanpa elemen terpotong atau tumpang tindih.",
    "TC-085": "Sistem berhasil menyediakan label pada setiap input, urutan Tab logis, fokus terlihat, kontras minimal 4,5:1, dan status yang tidak hanya mengandalkan warna.",
    "TC-086": "Sistem berhasil menyelesaikan konfirmasi realisasi Supir ≤ 1 menit dengan pesan berhasil tampil.",
    "TC-087": "Sistem berhasil menampilkan pesan kesalahan berbahasa Indonesia yang menyebut kolom atau penyebab tanpa stack trace, dengan halaman 404/403/419/429/500 berpesan ramah.",
    "TC-088": "Sistem berhasil meminta konfirmasi, tidak mengubah data saat Batal, dan menjalankan penghapusan serta menampilkan pesan hasil saat Ya dipilih.",
    "TC-089": "Sistem berhasil menjalankan seluruh test otomatis dengan exit code 0 tanpa test gagal atau error.",
    "TC-090": "Sistem berhasil menempatkan seluruh logika bisnis di app/Services dan membatasi controller pada validasi, query, serta pemanggilan service.",
    "TC-091": "Sistem berhasil berjalan di PHP 8.3 + MySQL/MariaDB tanpa build front-end dengan login, aset dari public/, cron aktif, dan tanpa error 500.",
}


def main():
    path = "docs/TESTCASE.xlsx"
    wb = openpyxl.load_workbook(path)

    ditemukan = set()
    for ws in wb.worksheets:
        for baris in range(2, ws.max_row + 1):
            tc = ws.cell(baris, 2).value
            if tc is None:
                continue
            if tc not in HASIL:
                raise AssertionError(f"Belum ada hasil akhir untuk {tc}")
            if tc in ditemukan:
                raise AssertionError(f"TC ganda: {tc}")
            ditemukan.add(tc)
            ws.cell(baris, 5).value = HASIL[tc]

    assert ditemukan == set(HASIL), (
        f"Jumlah TC di berkas {len(ditemukan)} tidak sama dengan pemetaan {len(HASIL)}"
    )
    assert len(HASIL) == 91, f"Jumlah hasil akhir harus 91, ditemukan {len(HASIL)}"

    wb.save(path)
    print(f"Expected Result {len(HASIL)} test case berhasil dirapikan di {path}")


if __name__ == "__main__":
    main()
