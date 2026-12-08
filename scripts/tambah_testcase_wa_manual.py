# -*- coding: utf-8 -*-
"""Menambahkan test case WhatsApp manual (mode wa.me) ke docs/TESTCASE.xlsx.

Hanya MENAMBAH dua baris di akhir sheet Fungsional: TC-092 dan TC-093.
Tidak mengubah satu pun TC lama (TC-001 – TC-091) karena fitur lain tidak berubah.

Jalur: python scripts/tambah_testcase_wa_manual.py
"""
import math
import os
import shutil

import openpyxl
from openpyxl.utils import get_column_letter

SRC = 'docs/TESTCASE.xlsx'
BAK = 'docs/TESTCASE.xlsx.bak'

# Isi asli TC yang pernah keliru diubah: penjaga agar berkas tidak dalam keadaan salah.
PENJAGA = {
    'Fungsional': {
        29: ('TC-028', 'Kirim notifikasi WhatsApp jadwal ke pangkalan pada rute (FR-028; DU-125)'),
        30: ('TC-029', 'Pesan gagal kirim dapat dikirim ulang (FR-029; DU-126 – DU-128)'),
        37: ('TC-036', 'Simpan pengalihan, kurangi sisa asal, dan kirim WhatsApp tambahan kuota ke penerima (FR-036; DU-143)'),
    },
    'Non Fungsional': {
        11: ('TC-056', 'Keandalan WhatsApp dan cadangan basis data (NFR-012 – NFR-013)'),
    },
}


def tinggi_baris(teks, lebar, tinggi_per_baris=15, tambahan=8):
    """Perkiraan tinggi baris agar teks panjang (wrap) tidak terpotong."""
    baris = 0
    for potong in str(teks).split('\n'):
        baris += max(1, math.ceil(len(potong) / lebar))
    return baris * tinggi_per_baris + tambahan


def salin_gaya(sumber, tujuan):
    """Menyalin gaya sel A..G (tuple 7 sel) ke baris tujuan."""
    for asal, tuju in zip(sumber, tujuan):
        tuju._style = asal._style


def tambah(wb, berkas='docs/TESTCASE.xlsx'):
    ws = wb['Fungsional']

    # 1. Penjaga: TC lama harus utuh.
    for lembar, baris_list in PENJAGA.items():
        sheet = wb[lembar]
        for r, (tc_id, ringkas) in baris_list.items():
            assert sheet.cell(r, 2).value == tc_id, f'{lembar} baris {r} bukan {tc_id}'
            assert sheet.cell(r, 3).value == ringkas, f'{tc_id} berubah: {sheet.cell(r, 3).value!r}'

    # 2. Jangan menambah dua kali.
    tc_ada = {
        str(ws.cell(r, 2).value).strip()
        for r in range(2, ws.max_row + 1)
        if ws.cell(r, 2).value
    }
    assert 'TC-092' not in tc_ada, 'TC-092 sudah ada, tidak menambah lagi'
    assert 'TC-093' not in tc_ada, 'TC-093 sudah ada, tidak menambah lagi'
    assert ws.cell(ws.max_row, 2).value == 'TC-046', 'baris terakhir Fungsional bukan TC-046'

    if not os.path.exists(BAK):
        shutil.copyfile(SRC, BAK)
        print(f'Backup: {BAK}')
    else:
        print(f'Backup sudah ada, tidak ditimpa: {BAK}')

    baru = [
        (
            'NOTIFIKASI WHATSAPP',
            'TC-092',
            'Menyiapkan notifikasi WhatsApp jadwal pada mode manual tanpa gateway dan membuka tautan wa.me '
            'yang sudah terisi (FR-028; DU-125)',
            '1. Prasyarat: TC-027 selesai; berkas .env berisi WA_MODE=manual, lalu jalankan php artisan config:cache.\n'
            '2. Login sebagai Admin (username "admin", password "admin123!").\n'
            '3. Buka menu Jadwal Rute tanggal H, lalu pilih Armada 1.\n'
            '4. Periksa tombol pada armada tersebut bertuliskan "Siapkan Notifikasi WhatsApp" (bukan "Kirim Notifikasi").\n'
            '5. Klik "Siapkan Notifikasi WhatsApp", lalu klik "Ya" pada konfirmasi.\n'
            '6. Periksa sistem mengarahkan ke halaman Antrian Notifikasi WhatsApp dengan kartu Tanggal, Total pesan "2", dan Terkirim "0 / 2".\n'
            '7. Periksa baris PKL-005 dan PKL-001 berstatus "Belum dikirim" dengan nomor WhatsApp tujuan berawalan 62.\n'
            '8. Buka "Lihat pesan" pada salah satu baris dan periksa isinya memuat kode pangkalan, jumlah tabung, nomor polisi, dan nama supir.\n'
            '9. Klik "Buka WhatsApp" pada baris PKL-005.\n'
            '10. Periksa tab baru membuka alamat https://wa.me/62...?text= dengan nomor tujuan dan pesan yang sudah terisi.\n'
            '11. Tutup tab WhatsApp, lalu buka kembali Jadwal Rute tanggal H dan periksa kolom Status WhatsApp.',
            'Sistem berhasil menyiapkan 2 pesan tanpa memanggil gateway atau API dan tanpa membuat job antrean; '
            'pesan tampil di Antrian Notifikasi WhatsApp berstatus "Belum dikirim" dengan isi lengkap, '
            'serta tautan wa.me yang membuka nomor dan pesan siap kirim.',
            'Belum diuji',
            'Belum diuji',
        ),
        (
            'NOTIFIKASI WHATSAPP',
            'TC-093',
            'Menandai notifikasi WhatsApp terkirim secara satuan dan massal, termasuk tambahan kuota pengalihan, '
            'beserta catatan audit log (FR-028, FR-036; DU-125, DU-143)',
            '1. Prasyarat: TC-092 selesai; sisa tersedia PKL-001 = 10; berkas .env berisi WA_MODE=manual.\n'
            '2. Login sebagai Admin (username "admin", password "admin123!").\n'
            '3. Buka Antrian Notifikasi WhatsApp tanggal H, klik "Tandai terkirim" pada baris PKL-005, lalu klik "Ya".\n'
            '4. Periksa status PKL-005 berubah menjadi "Terkirim" dengan waktu kirim, sedangkan PKL-001 tetap "Belum dikirim".\n'
            '5. Klik "Tandai terkirim" pada PKL-005 sekali lagi, lalu periksa jumlah catatan audit notifikasi tersebut tidak bertambah.\n'
            '6. Klik "Tandai Semua Terkirim", lalu klik "Ya"; periksa kartu Terkirim menjadi "2 / 2" dan tombol "Tandai Semua Terkirim" tidak tampil lagi.\n'
            '7. Buka tab Pengalihan tanggal H, klik sumber PKL-001, pilih penerima PKL-004, isi Jumlah "10" dan alasan "sisa PKL-001 untuk PKL-004", klik "Alihkan", lalu klik "Ya".\n'
            '8. Periksa Riwayat pengalihan menampilkan status WhatsApp "Belum dikirim", klik "Buka WhatsApp", lalu klik "Tandai terkirim".\n'
            '9. Buka Jadwal Rute tanggal H, klik tautan "Antrian WhatsApp", lalu periksa bagian "Tambahan kuota (pengalihan)" berstatus "Terkirim".\n'
            '10. Klik Keluar. Login sebagai Pemilik (username "pemilik", password "pemilik123!"). Buka Audit Log, pilih Tabel "Notifikasi WA" lalu Tabel "Pengalihan", klik Terapkan.',
            'Sistem berhasil mengubah status notifikasi menjadi "Terkirim" beserta waktu kirim, baik satuan maupun massal, '
            'tanpa menambah catatan audit saat penandaan diulang; notifikasi tambahan kuota dari pengalihan ikut tampil '
            'di antrian dan dapat ditandai terkirim; seluruh perubahan tercatat pada audit log.',
            'Belum diuji',
            'Belum diuji',
        ),
    ]

    baris_terakhir = ws.max_row
    gaya = [ws.cell(baris_terakhir, k) for k in range(1, 8)]

    for offset, data in enumerate(baru, start=1):
        r = baris_terakhir + offset
        salin_gaya(gaya, ws[r])
        for k, nilai in enumerate(data, start=1):
            ws.cell(r, k).value = nilai
        ws.row_dimensions[r].height = tinggi_baris(data[3], 68)

    # Perluas area autofilter agar baris baru ikut tersaring.
    if ws.auto_filter.ref:
        ws.auto_filter.ref = f'A1:G{baris_terakhir + len(baru)}'

    return baris_terakhir + len(baru)


if __name__ == '__main__':
    wb = openpyxl.load_workbook(SRC)
    akhir = tambah(wb)
    wb.save(SRC)
    print(f'docs/TESTCASE.xlsx: TC-092 dan TC-093 ditambahkan (baris 48–{akhir}).')
