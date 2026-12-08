# -*- coding: utf-8 -*-
"""Mengubah storyboard wireframe gaya kawan menjadi tampilan desktop.
Setiap layar memakai bingkai browser desktop, sidebar, dan area kerja lebar.
Isi layar menggunakan skenario sistem aktual dari wireframe format kawan.
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont
import buat_wireframe_format_kawan as sumber

OUT = Path('docs/ui/wireframe')
FONT = 'C:/Windows/Fonts/arial.ttf'; BOLD = 'C:/Windows/Fonts/arialbd.ttf'
DARK, MID, LINE, BG, WHITE = '#303030', '#777777', '#b8b8b8', '#ffffff', '#ffffff'


def font(size, bold=False):
    try: return ImageFont.truetype(BOLD if bold else FONT, size)
    except OSError: return ImageFont.load_default()


def text(d, xy, value, size=11, bold=False, fill=DARK, anchor='la'):
    d.text(xy, str(value), font=font(size, bold), fill=fill, anchor=anchor)


def rect(d, xy, fill=WHITE, outline=LINE, width=1):
    d.rectangle(xy, fill=fill, outline=outline, width=width)


def desktop_screen(label, render, width=720, height=480):
    """Buat satu viewport desktop: chrome atas, sidebar, area konten lebar."""
    source = Image.new('RGB', (240, 540), BG)
    sumber.phone(source, 0, 0, 240, 540, '', render)
    canvas = Image.new('RGB', (width, height), WHITE)
    d = ImageDraw.Draw(canvas)
    chrome = max(34, height // 16)
    d.rectangle((0, 0, width, chrome), fill='#f1f1f1', outline=LINE)
    dot = max(8, chrome // 3)
    for i, color in enumerate(['#777777', '#999999', '#bbbbbb']):
        d.ellipse((14+i*(dot+8), (chrome-dot)//2, 14+i*(dot+8)+dot, (chrome+dot)//2), fill=color)
    text(d, (width//2, chrome//2), label, max(11, width//55), False, MID, 'mm')
    margin = max(12, width//45)
    rect(d, (margin, chrome, width-margin, height-margin), WHITE, DARK, 1)
    # Sidebar desktop yang lebih tegas agar teks dan area kerja mudah dibaca.
    sidebar = max(105, width//6)
    d.rectangle((margin, chrome, margin+sidebar, height-margin), fill='#f0f4f9', outline=LINE)
    for i in range(7):
        yy = chrome + 24 + i*max(28, height//16)
        d.rectangle((margin+14, yy, margin+sidebar-14, yy+max(17, height//28)), fill='#d9e8f6' if i == 0 else '#f0f4f9', outline=LINE)
    canvas.paste(source, (margin+sidebar, chrome+8))
    return canvas


def board(name, screens, cols=3):
    pw, ph, gx, gy = 720, 480, 55, 72
    mx, my = 64, 54
    rows = (len(screens)+cols-1)//cols
    canvas = Image.new('RGB', (mx*2+cols*pw+(cols-1)*gx, my*2+rows*ph+(rows-1)*gy), BG)
    d = ImageDraw.Draw(canvas)
    for i, (label, render) in enumerate(screens):
        x = mx + (i % cols)*(pw+gx); y = my + (i // cols)*(ph+gy)
        text(d, (x, y-24), label, 17, True, DARK)
        canvas.paste(desktop_screen(label, render, pw, ph), (x, y))
    canvas.save(OUT/name)


def main():
    board('wireframe-desktop-01-alur-admin.png', [
        ('Login', sumber.screen_login), ('Ringkasan Hari Ini', sumber.screen_beranda),
        ('Data Master', sumber.screen_master), ('Input SA', sumber.screen_sa),
        ('Pembagian Kuota', sumber.screen_pembagian), ('Penjadwalan Rute Harian', sumber.screen_jadwal),
    ])
    board('wireframe-desktop-02-operasional.png', [
        ('Antrian WhatsApp', sumber.screen_antrian), ('Realisasi Admin', sumber.screen_realisasi),
        ('Pengalihan', sumber.screen_pengalihan), ('Kinerja Pangkalan', sumber.screen_kpi),
        ('Prediksi Kebutuhan', sumber.screen_prediksi), ('Rekap Bulanan', sumber.screen_rekap),
    ])
    board('wireframe-desktop-03-pemilik.png', [
        ('Audit Log Perubahan Data', sumber.screen_audit), ('KPI Dashboard', sumber.screen_kpi),
        ('Prediksi SES', sumber.screen_prediksi), ('Rekap Bulanan', sumber.screen_rekap),
        ('Notifikasi WhatsApp', sumber.screen_antrian), ('Pengalihan Kuota', sumber.screen_pengalihan),
    ])


if __name__ == '__main__': main()
