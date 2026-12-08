# -*- coding: utf-8 -*-
import openpyxl
import shutil

src = 'docs/TESTCASE.xlsx'
bak = 'docs/TESTCASE.xlsx.bak'
shutil.copyfile(src, bak)
print(f'Backup created at {bak}')

wb = openpyxl.load_workbook(src)
ws_f = wb['Fungsional']

# Ensure TC-001 to TC-009 are untouched
for r in range(2, 11):
    tc_id = ws_f.cell(r, 2).value
    print(f'Preserving {tc_id} at Row {r}')

# Update TC-043 (Row 44)
assert ws_f.cell(44, 2).value == 'TC-043'
ws_f.cell(44, 3).value = 'Menghitung prediksi kebutuhan bulanan periode berikutnya dengan Single Exponential Smoothing dan MAPE (FR-045; DU-175, DU-177, DU-180 – DU-181)'
ws_f.cell(44, 4).value = (
    '1. Prasyarat: data uji baseline sudah dimuat; PKL-007 memiliki realisasi selesai Agustus–Oktober 2026 berturut-turut 989, 973, dan 1.028 tabung.\n'
    '2. Login sebagai Admin (username "admin", password "admin123!").\n'
    '3. Buka menu Prediksi Kebutuhan, pilih Pangkalan "PKL-007" dan Periode data "Bulanan".\n'
    '4. Klik tombol "Hitung Prediksi".\n'
    '5. Periksa kartu "Hasil perhitungan", grafik aktual vs prediksi, dan tabel "Rincian per periode".'
)
ws_f.cell(44, 5).value = (
    'Sistem berhasil menghitung dan menampilkan prediksi kebutuhan PKL-007 untuk November 2026 sebesar 991 tabung, '
    'dengan α terbaik 0,1 dan MAPE 2,7969% (kategori Sangat baik).'
)

# Update TC-044 (Row 45)
assert ws_f.cell(45, 2).value == 'TC-044'
ws_f.cell(45, 3).value = 'Sistem memilih α terbaik secara otomatis pada periode bulanan dan mingguan (FR-046; DU-176)'
ws_f.cell(45, 4).value = (
    '1. Login sebagai Admin (username "admin", password "admin123!").\n'
    '2. Buka Prediksi Kebutuhan, pilih PKL-007, Periode "Bulanan", klik Hitung Prediksi; catat α, MAPE, dan prediksi yang tampil.\n'
    '3. Ubah Periode data menjadi "Mingguan", klik Hitung Prediksi; catat α, MAPE, dan prediksi yang tampil.\n'
    '4. Kembali ke periode "Bulanan", klik Hitung Prediksi sekali lagi.'
)
ws_f.cell(45, 5).value = (
    'Sistem berhasil memilih α terbaik secara otomatis: periode bulanan α 0,1 (MAPE 2,7969%; prediksi 991 tabung) '
    'dan periode mingguan α 0,9 (MAPE 7,5954%; prediksi 225 tabung).'
)

# Update TC-045 (Row 46)
assert ws_f.cell(46, 2).value == 'TC-045'
ws_f.cell(46, 3).value = 'Data kurang dari tiga periode tidak diprediksi dan hasil prediksi tidak mengubah kuota (FR-047; DU-178 – DU-179, DU-182)'
ws_f.cell(46, 4).value = (
    '1. Prasyarat: PKL-009 belum memiliki realisasi; catat kuota PKL-002 pada Pembagian Kuota tanggal 05.11.2026.\n'
    '2. Login sebagai Admin (username "admin", password "admin123!").\n'
    '3. Buka Prediksi Kebutuhan, pilih PKL-009 dan Periode "Bulanan", lalu klik Hitung Prediksi.\n'
    '4. Pilih PKL-007 dan Periode "Bulanan", lalu klik Hitung Prediksi.\n'
    '5. Buka Pembagian Kuota tanggal 05.11.2026 dan bandingkan kuota PKL-002 dengan catatan.\n'
    '6. Klik Keluar. Login sebagai Pemilik (username "pemilik", password "pemilik123!"). Buka Prediksi Kebutuhan, pilih PKL-007 dan Periode "Bulanan", lalu klik Hitung Prediksi.'
)
ws_f.cell(46, 5).value = (
    'Sistem berhasil menampilkan pesan "Data belum cukup untuk prediksi" untuk PKL-009, '
    'sedangkan PKL-007 tetap menghasilkan prediksi 991 tabung tanpa mengubah kuota; Pemilik memperoleh hasil yang sama.'
)

# Update Non Fungsional TC-055 (Row 10 in Non Fungsional)
ws_nf = wb['Non Fungsional']
assert ws_nf.cell(10, 2).value == 'TC-055'
ws_nf.cell(10, 4).value = (
    '1. Jalankan: php artisan test --filter=SesServiceTest\n'
    '2. Hitung manual PKL-007 dengan α terbaik 0,1: F(1)=989, F(2)=989, F(3)=0,1×973 + 0,9×989 = 987,4, '
    'F(4)=0,1×1.028 + 0,9×987,4 = 991,46 → 991 tabung; MAPE = 2,7969%. Bandingkan dengan TC-043 dan TC-044.'
)
ws_nf.cell(10, 5).value = (
    'Sistem berhasil menghasilkan prediksi 991 tabung, α 0,1, dan MAPE 2,7969% untuk PKL-007, '
    'sama dengan hitungan manual dan unit test.'
)

wb.save(src)
print('docs/TESTCASE.xlsx successfully updated!')
