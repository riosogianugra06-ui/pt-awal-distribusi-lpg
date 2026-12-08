# -*- coding: utf-8 -*-
"""Membuat PDF landscape berisi 4 wireframe hitam-putih pada setiap halaman."""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont, ImageOps

ROOT = Path(__file__).resolve().parents[1]
WIRE = ROOT / 'docs' / 'ui' / 'wireframe'
OUTPUT = WIRE / 'wireframe-hitam-putih-4-tampilan-per-halaman.pdf'

# A4 landscape pada resolusi yang nyaman untuk dicetak.
PAGE_W, PAGE_H = 3508, 2480
MARGIN = 110
GAP = 55
CARD_W = (PAGE_W - 2 * MARGIN - GAP) // 2
CARD_H = (PAGE_H - 2 * MARGIN - GAP) // 2
FONT = 'C:/Windows/Fonts/arial.ttf'
BOLD = 'C:/Windows/Fonts/arialbd.ttf'

SCREENS = [
    ('01 — Masuk ke Sistem', '01-login.png'),
    ('02 — Beranda Admin', '02-admin-beranda.png'),
    ('03 — Data Master', '03-admin-data-master.png'),
    ('04 — Input Surat Alokasi', '04-admin-input-sa.png'),
    ('05 — Pembagian Kuota', '05-admin-pembagian-kuota.png'),
    ('06 — Jadwal Rute dan Notifikasi', '06-admin-jadwal-rute-notifikasi.png'),
    ('07 — Antrian WhatsApp Manual', '07-admin-antrian-whatsapp.png'),
    ('08 — Jadwal Supir', '08-supir-jadwal-360px.png'),
    ('09 — Konfirmasi Realisasi Supir', '09-supir-konfirmasi-realisasi-360px.png'),
    ('10 — Realisasi dan Pengalihan', '10-admin-realisasi-pengalihan.png'),
    ('11 — Form Pengalihan Kuota', '11-admin-pengalihan.png'),
    ('12 — KPI Dashboard', '12-kpi-dashboard.png'),
    ('13 — Prediksi Kebutuhan SES', '13-prediksi-ses.png'),
    ('14 — Rekap Bulanan', '14-rekap-bulanan.png'),
    ('15 — Audit Log Pemilik', '15-pemilik-audit-log.png'),
]


def font(size, bold=False):
    try:
        return ImageFont.truetype(BOLD if bold else FONT, size)
    except OSError:
        return ImageFont.load_default()


def fit(image, width, height):
    image = ImageOps.grayscale(image).convert('RGB')
    ratio = min(width / image.width, height / image.height)
    size = (max(1, int(image.width * ratio)), max(1, int(image.height * ratio)))
    return image.resize(size, Image.Resampling.LANCZOS)


def add_wireframe(page, x, y, title, filename):
    draw = ImageDraw.Draw(page)
    draw.rounded_rectangle((x, y, x + CARD_W, y + CARD_H), radius=18, fill='white', outline='black', width=4)
    draw.text((x + 24, y + 22), title, font=font(28, True), fill='black')
    source = Image.open(WIRE / filename)
    image = fit(source, CARD_W - 48, CARD_H - 100)
    ix = x + (CARD_W - image.width) // 2
    iy = y + 72 + (CARD_H - 72 - image.height) // 2
    page.paste(image, (ix, iy))


def make_page(items, page_number):
    page = Image.new('RGB', (PAGE_W, PAGE_H), 'white')
    positions = [
        (MARGIN, MARGIN),
        (MARGIN + CARD_W + GAP, MARGIN),
        (MARGIN, MARGIN + CARD_H + GAP),
        (MARGIN + CARD_W + GAP, MARGIN + CARD_H + GAP),
    ]
    for (title, filename), (x, y) in zip(items, positions):
        add_wireframe(page, x, y, title, filename)
    draw = ImageDraw.Draw(page)
    draw.text((PAGE_W - MARGIN, PAGE_H - 40), f'Halaman {page_number}', font=font(22), fill='black', anchor='rs')
    return page


def main():
    pages = []
    for start in range(0, len(SCREENS), 4):
        pages.append(make_page(SCREENS[start:start + 4], len(pages) + 1))
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    pages[0].save(OUTPUT, 'PDF', resolution=150.0, save_all=True, append_images=pages[1:])
    print(f'PDF berhasil dibuat: {OUTPUT}')
    print(f'Jumlah halaman: {len(pages)}')


if __name__ == '__main__':
    main()
