# -*- coding: utf-8 -*-
"""Membuat PDF dokumentasi wireframe sistem PT. Awal Sejahtera Mandiri."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

ROOT = Path(__file__).resolve().parents[1]
WIRE = ROOT / 'docs' / 'ui' / 'wireframe'
OUTPUT = WIRE / 'wireframe-sistem-distribusi-kuota.pdf'

PAGE_W, PAGE_H = 3508, 2480
NAVY = '#17375e'
INK = '#1d2733'
MUTE = '#5b6675'
BG = '#f3f6fa'
WHITE = '#ffffff'
LINE = '#d5dbe3'
FONT = 'C:/Windows/Fonts/segoeui.ttf'
BOLD = 'C:/Windows/Fonts/segoeuib.ttf'

SCREENS = [
    ('01 — Masuk ke Sistem', '01-login.png', 'Akses awal pengguna menggunakan username dan kata sandi.'),
    ('02 — Beranda Admin', '02-admin-beranda.png', 'Ringkasan pekerjaan harian, progres alur kerja, dan perhatian operasional.'),
    ('03 — Data Master', '03-admin-data-master.png', 'Pengelolaan pangkalan, supir, armada, dan pengambilan awal.'),
    ('04 — Input Surat Alokasi', '04-admin-input-sa.png', 'Pencatatan surat alokasi beserta rincian jumlah tabung per tanggal.'),
    ('05 — Pembagian Kuota', '05-admin-pembagian-kuota.png', 'Perhitungan dan penyimpanan pembagian kuota ke pangkalan.'),
    ('06 — Jadwal Rute dan Notifikasi', '06-admin-jadwal-rute-notifikasi.png', 'Penjadwalan rute armada dan persiapan notifikasi WhatsApp.'),
    ('07 — Antrian WhatsApp Manual', '07-admin-antrian-whatsapp.png', 'Antrian pesan yang dikirim manual melalui WhatsApp.'),
    ('08 — Jadwal Supir', '08-supir-jadwal-360px.png', 'Tampilan mobile supir untuk melihat kunjungan hari ini.'),
    ('09 — Konfirmasi Realisasi Supir', '09-supir-konfirmasi-realisasi-360px.png', 'Form mobile untuk mencatat tabung terkirim dan tanda tangan surat jalan.'),
    ('10 — Realisasi dan Pengalihan', '10-admin-realisasi-pengalihan.png', 'Pemantauan realisasi distribusi dan sisa kuota.'),
    ('11 — Form Pengalihan Kuota', '11-admin-pengalihan.png', 'Pengalihan sisa kuota dari pangkalan sumber ke penerima.'),
    ('12 — KPI Dashboard', '12-kpi-dashboard.png', 'Penilaian kinerja pangkalan berdasarkan periode dan area.'),
    ('13 — Prediksi Kebutuhan SES', '13-prediksi-ses.png', 'Prediksi kebutuhan kuota periode berikutnya sebagai referensi.'),
    ('14 — Rekap Bulanan', '14-rekap-bulanan.png', 'Rekap dokumen SA, kuota, pengiriman, dan pengalihan per bulan.'),
    ('15 — Audit Log Pemilik', '15-pemilik-audit-log.png', 'Pemeriksaan perubahan data dan verifikasi rantai audit.'),
]

BOARDS = [
    ('Lampiran A — Alur Admin', 'wireframe-desktop-01-alur-admin.png'),
    ('Lampiran B — Operasional', 'wireframe-desktop-02-operasional.png'),
    ('Lampiran C — Tampilan Pemilik', 'wireframe-desktop-03-pemilik.png'),
]


def font(size, bold=False):
    try:
        return ImageFont.truetype(BOLD if bold else FONT, size)
    except OSError:
        return ImageFont.load_default()


def text(draw, xy, value, size=36, bold=False, fill=INK, anchor='la'):
    draw.text(xy, str(value), font=font(size, bold), fill=fill, anchor=anchor)


def new_page():
    return Image.new('RGB', (PAGE_W, PAGE_H), BG)


def header(draw, title, subtitle=''):
    draw.rectangle((0, 0, PAGE_W, 210), fill=NAVY)
    text(draw, (150, 76), title, 54, True, WHITE, 'lm')
    if subtitle:
        text(draw, (150, 145), subtitle, 26, False, '#d9e8f6', 'lm')


def footer(draw, number):
    draw.line((150, PAGE_H - 125, PAGE_W - 150, PAGE_H - 125), fill=LINE, width=3)
    text(draw, (150, PAGE_H - 75), 'PT. Awal Sejahtera Mandiri · Wireframe Sistem Distribusi Kuota Gas Elpiji', 22, False, MUTE, 'lm')
    text(draw, (PAGE_W - 150, PAGE_H - 75), f'{number}', 22, True, MUTE, 'rm')


def fit_image(image, box_w, box_h):
    image = image.convert('RGB')
    ratio = min(box_w / image.width, box_h / image.height)
    size = (max(1, int(image.width * ratio)), max(1, int(image.height * ratio)))
    return image.resize(size, Image.Resampling.LANCZOS)


def cover():
    page = new_page()
    draw = ImageDraw.Draw(page)
    draw.rectangle((0, 0, PAGE_W, PAGE_H), fill=WHITE)
    draw.rectangle((0, 0, PAGE_W, 430), fill=NAVY)
    text(draw, (180, 150), 'DOKUMENTASI WIREFRAME', 42, True, '#d9e8f6', 'lm')
    text(draw, (180, 650), 'Sistem Distribusi Kuota', 92, True, NAVY, 'lm')
    text(draw, (180, 770), 'Gas Elpiji', 92, True, NAVY, 'lm')
    text(draw, (180, 950), 'PT. Awal Sejahtera Mandiri', 42, False, MUTE, 'lm')
    draw.rounded_rectangle((180, 1180, 3328, 1700), radius=26, fill=BG, outline=LINE, width=3)
    text(draw, (260, 1280), 'Isi dokumen', 38, True, NAVY, 'lm')
    items = ['Wireframe detail 15 layar utama', 'Alur admin, operasional, supir, dan pemilik', 'Lampiran papan wireframe desktop']
    for i, item in enumerate(items):
        text(draw, (300, 1400 + i * 85), f'•  {item}', 32, False, INK, 'lm')
    text(draw, (180, 2140), 'Dokumen rancangan antarmuka · Bahasa Indonesia', 28, False, MUTE, 'lm')
    return page


def contents(page_number):
    page = new_page()
    draw = ImageDraw.Draw(page)
    header(draw, 'Daftar Isi', 'Struktur isi dokumentasi wireframe')
    text(draw, (180, 350), 'Wireframe detail', 38, True, NAVY, 'lm')
    for i, (title, _, _) in enumerate(SCREENS, 1):
        y = 420 + (i - 1) * 78
        text(draw, (220, y), title, 28, False, INK, 'lm')
        text(draw, (3000, y), str(i + 2), 28, True, MUTE, 'rm')
        draw.line((220, y + 38, 3000, y + 38), fill=LINE, width=2)
    text(draw, (180, 1740), 'Lampiran papan wireframe desktop', 38, True, NAVY, 'lm')
    for i, (title, _) in enumerate(BOARDS, 1):
        y = 1810 + (i - 1) * 78
        text(draw, (220, y), title, 28, False, INK, 'lm')
        text(draw, (3000, y), str(len(SCREENS) + 3 + i), 28, True, MUTE, 'rm')
    footer(draw, page_number)
    return page


def screen_page(title, filename, description, page_number):
    page = new_page()
    draw = ImageDraw.Draw(page)
    header(draw, title, description)
    source = Image.open(WIRE / filename)
    # Area gambar sengaja lebar agar wireframe desktop tetap mudah dibaca.
    fitted = fit_image(source, PAGE_W - 300, PAGE_H - 500)
    x = (PAGE_W - fitted.width) // 2
    y = 285 + (PAGE_H - 500 - fitted.height) // 2
    page.paste(fitted, (x, y))
    footer(draw, page_number)
    return page


def board_page(title, filename, page_number):
    page = new_page()
    draw = ImageDraw.Draw(page)
    header(draw, title, 'Ringkasan beberapa layar dalam satu papan wireframe')
    source = Image.open(WIRE / filename)
    fitted = fit_image(source, PAGE_W - 260, PAGE_H - 500)
    x = (PAGE_W - fitted.width) // 2
    y = 285 + (PAGE_H - 500 - fitted.height) // 2
    page.paste(fitted, (x, y))
    footer(draw, page_number)
    return page


def main():
    pages = [cover(), contents(2)]
    for number, (title, filename, description) in enumerate(SCREENS, 3):
        pages.append(screen_page(title, filename, description, number))
    start = 3 + len(SCREENS)
    for offset, (title, filename) in enumerate(BOARDS):
        pages.append(board_page(title, filename, start + offset))
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    pages[0].save(OUTPUT, 'PDF', resolution=150.0, save_all=True, append_images=pages[1:])
    print(f'PDF berhasil dibuat: {OUTPUT}')


if __name__ == '__main__':
    main()
