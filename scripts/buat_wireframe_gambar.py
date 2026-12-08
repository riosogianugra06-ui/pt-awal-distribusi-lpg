# -*- coding: utf-8 -*-
"""Membuat wireframe PNG berdasarkan tampilan Blade aktual aplikasi.

Sumber acuan: resources/views, layouts/app.blade.php, dan public/css/app.css.
Ini bukan mockup baru; label, menu, tabel, form, dan alur mengikuti sistem.
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

OUT = Path('docs/ui/wireframe')
W, H = 1800, 1120
NAVY, NAVY2, HEAD, BG, LINE, INK, MUTE = '#17375e', '#24527f', '#d9e8f6', '#f3f6fa', '#d5dbe3', '#1d2733', '#5b6675'
WHITE, SOFT, OK, WARN, BAD = '#ffffff', '#eef3f9', '#1e7a3c', '#a86400', '#c0392b'
FONT = 'C:/Windows/Fonts/segoeui.ttf'; BOLD = 'C:/Windows/Fonts/segoeuib.ttf'

def ft(size=16, bold=False):
    try: return ImageFont.truetype(BOLD if bold else FONT, size)
    except OSError: return ImageFont.load_default()

def text(d, x, y, value, size=16, bold=False, fill=INK, anchor='la'):
    d.text((x, y), str(value), font=ft(size, bold), fill=fill, anchor=anchor)

def rect(d, xy, fill=WHITE, outline=LINE, width=1, radius=0):
    if radius: d.rounded_rectangle(xy, radius=radius, fill=fill, outline=outline, width=width)
    else: d.rectangle(xy, fill=fill, outline=outline, width=width)

def line(d, xy, fill=LINE, width=1): d.line(xy, fill=fill, width=width)

def button(d, x, y, label, width=None, primary=True):
    width = width or max(100, len(label)*9+34)
    rect(d, (x,y,x+width,y+40), NAVY if primary else WHITE, NAVY, 1, 6)
    text(d, x+width/2, y+20, label, 15, True, WHITE if primary else NAVY, 'mm')
    return width

def field(d, x, y, label, value='', width=240, select=False):
    text(d, x, y, label, 13, True, '#3a4657')
    rect(d, (x,y+8,x+width,y+46), WHITE, '#b9c3d0', 1, 6)
    text(d, x+10, y+27, value, 14, False, MUTE, 'lm')
    if select: text(d, x+width-14, y+27, '⌄', 16, True, MUTE, 'mm')

def note(d, x, y, value, width=500, kind='info'):
    color = {'info': '#eef3f9', 'ok':'#e8f5e9', 'warn':'#fff6d6', 'bad':'#fdecea'}[kind]
    border = {'info':LINE, 'ok':'#8cc593', 'warn':'#e6be5a', 'bad':'#e69a90'}[kind]
    rect(d,(x,y,x+width,y+48),color,border,1,6); text(d,x+12,y+15, value,14,False, INK); text(d,x+width-12,y+24, {'info':'i','ok':'✓','warn':'!','bad':'×'}[kind],18,True, border,'mm')

def table(d, x, y, widths, headers, rows, rh=42):
    xx=x
    for w,h in zip(widths,headers): rect(d,(xx,y,xx+w,y+rh),HEAD,NAVY,1); text(d,xx+8,y+rh/2,h,13,True,NAVY,'lm'); xx+=w
    for row in rows:
        y+=rh; xx=x
        for w,v in zip(widths,row): rect(d,(xx,y,xx+w,y+rh),WHITE,LINE,1); text(d,xx+8,y+rh/2,v,13,False,INK,'lm'); xx+=w
    return y+rh

def frame(title, role='Admin', active=None):
    im=Image.new('RGB',(W,H),BG); d=ImageDraw.Draw(im)
    rect(d,(0,0,W,64),NAVY,NAVY,1)
    logo=Path('public/images/logo-pt-awal-putih.png')
    if logo.exists():
        try:
            li=Image.open(logo).convert('RGBA'); li.thumbnail((42,42)); im.paste(li,(18,11),li)
        except Exception: pass
    text(d,70,32,'Sistem Distribusi Kuota Gas Elpiji',18,True,WHITE,'lm')
    if role=='Admin': text(d,W-300,32,'♧  Admin',14,False,WHITE,'lm')
    text(d,W-22,32,'Keluar',14,False,WHITE,'rm')
    rect(d,(0,64,224,H),'#f0f4f9',LINE,1)
    menus = ['Ringkasan Hari Ini','Data Master','Input SA','Pembagian Kuota','Jadwal Rute','Realisasi & Pengalihan','Kinerja Pangkalan','Prediksi Kebutuhan','Rekap Bulanan'] if role=='Admin' else ['Ringkasan','Kinerja Pangkalan','Prediksi Kebutuhan','Audit Log','Pengguna']
    y=104
    for m in menus:
        if m==active: rect(d,(10,y-22,214,y+20),HEAD,HEAD,1,6)
        text(d,25,y,m,14,m==active,NAVY if m==active else MUTE,'lm'); y+=43
    text(d,252,104,title,23,True,NAVY,'lm')
    return im,d

def save(im,name): OUT.mkdir(parents=True,exist_ok=True); im.save(OUT/name)

def login():
    im=Image.new('RGB',(W,H),BG); d=ImageDraw.Draw(im); rect(d,(0,0,W,64),NAVY,NAVY,1)
    text(d,70,32,'Sistem Distribusi Kuota Gas Elpiji',18,True,WHITE,'lm')
    rect(d,(590,145,1210,850),WHITE,LINE,1,10)
    logo=Path('public/images/logo-pt-awal.png')
    if logo.exists():
        try:
            li=Image.open(logo).convert('RGBA'); li.thumbnail((180,80)); im.paste(li,(710,180),li)
        except Exception: pass
    text(d,900,310,'Selamat Datang',26,True,NAVY,'mm'); text(d,900,345,'Sistem Distribusi Kuota Elpiji · PT. Awal Sejahtera Mandiri',15,False,MUTE,'mm')
    field(d,700,410,'Username','',420); field(d,700,500,'Kata sandi','',420); button(d,700,610,'Masuk',420,True)
    save(im,'01-login.png')

def admin_pages():
    im,d=frame('Ringkasan Hari Ini',active='Ringkasan Hari Ini'); text(d,252,150,'Selasa, 03 November 2026',17,True,NAVY); text(d,252,180,'SA hari ini: 3.080 tabung · 116 pangkalan',14,False,MUTE)
    steps=[('1','Input SA','Selesai','18.480'),('2','Pembagian Kuota','Sekarang','3.080'),('3','Jadwal Rute','Berikutnya','4 armada'),('4','Realisasi','Menunggu','—')]
    x=252
    for n,t,s,a in steps:
        rect(d,(x,225,x+350,355),WHITE,LINE,1,10); text(d,x+20,250,n,22,True,NAVY); text(d,x+62,250,t,16,True,NAVY); text(d,x+62,280,s,13,False,MUTE); text(d,x+62,320,a,20,True,NAVY); x+=370
    rect(d,(252,390,950,700),WHITE,LINE,1,10); text(d,275,425,'Perlu perhatian',18,True,NAVY); table(d,275,460,[460,160],['Item','Jumlah'],[['Pesan WhatsApp belum dikirim','2'],['Pangkalan memiliki sisa kuota','3'],['Realisasi belum dikonfirmasi','5']],48)
    rect(d,(980,390,1540,700),WHITE,LINE,1,10); text(d,1005,425,'Bulan ini (November 2026)',18,True,NAVY); table(d,1005,460,[300,190],['Indikator','Nilai'],[['Total SA','86.040'],['Terkirim','82.100'],['Rasio ambil','95,4%'],['Dialihkan','120']],48); save(im,'02-admin-beranda.png')
    im,d=frame('Data Master',active='Data Master');
    for i,t in enumerate(['Pangkalan','Supir','Armada','Pengambilan Awal']): button(d,252+i*150,145,t,135,i==0)
    field(d,252,220,'Cari kode/nama','',250); field(d,520,220,'Area','Semua area',180,True); button(d,720,228,'Cari',100,False); button(d,1300,145,'+ Tambah Pangkalan',210,True)
    table(d,252,325,[120,220,120,180,160,120,150,100,120,120],['Kode','Nama','Area','No. WhatsApp','Indeks terbaru','Frekuensi/minggu','Kontrak bulanan','Besar','Status','Aksi'],[['PKL-001','Pangkalan Satu','Area 1','6281234567890','0,004054','2','2.900','—','Aktif','Ubah | Hapus'],['PKL-002','Pangkalan Dua','Area 1','6281234567891','Belum ada','1','—','Besar','Aktif','Ubah | Hapus']],44); save(im,'03-admin-data-master.png')
    im,d=frame('Input SA (Surat Alokasi)',active='Input SA'); button(d,1330,105,'Input SA Baru',150,True); text(d,252,160,'Surat Alokasi aktif',18,True,NAVY); table(d,252,200,[220,120,220,150,130,120],['Nomor SA','Jenis','Masa berlaku','Total dokumen','Tanggal','Terima'],[['SA-REG-001','Reguler','03/11/2026 – 08/11/2026','18.480','01/11/2026','Admin']],44); rect(d,(252,360,1540,850),WHITE,LINE,1,10); text(d,280,395,'Input SA baru',18,True,NAVY); field(d,280,430,'Nomor SA','SA-REG-2026-11-01',260); field(d,560,430,'Jenis SA','Reguler',180,True); field(d,760,430,'Terima tanggal','01/11/2026',180); field(d,960,430,'Berlaku dari','03/11/2026',180); field(d,1160,430,'Berlaku sampai','08/11/2026',180); table(d,280,535,[100,180,120,260,250,100],['No','Tanggal','Hari','Jumlah (tabung)','Catatan','Aksi'],[['1','03/11/2026','Selasa','3.080','','Hapus'],['2','04/11/2026','Rabu','3.080','','Hapus'],['3','05/11/2026','Kamis','3.080','','Hapus']],42); text(d,280,730,'Total dihitung sistem: 9.240 tabung',15,True,NAVY); field(d,780,710,'Total pada dokumen SA','18.480',190); button(d,280,790,'+ Tambah Baris',150,False); button(d,445,790,'Simpan SA',130,True); button(d,590,790,'Lanjut: Bagi Kuota',180,False); save(im,'04-admin-input-sa.png')
    im,d=frame('Pembagian Kuota ke Pangkalan',active='Pembagian Kuota'); field(d,1250,105,'Tanggal SA','03.11.2026 – Selasa',260,True); table(d,252,180,[270,270,270,270],['SA tanggal ini','SA minggu ini','Pangkalan penerima','Belum terbagi'],[['3.080','18.480','4 dari 116','2.720']],58); button(d,252,285,'Pilih semua',130,False); button(d,392,285,'Kosongkan',130,False); field(d,540,278,'Filter area','Semua area',170,True); field(d,730,278,'Cari pangkalan','',230); table(d,252,380,[65,150,100,110,110,110,120,150,250],['Terima','Pangkalan','Area','Indeks','Jatah/mgg','Frek.','Usulan awal','Kuota akhir','Keterangan'],[['☑','PKL-001','Area 1','0,004054','75','2','25','25','Aman'],['☑','PKL-005','Area 1','0,005000','100','2','130','125','Melewati batas standar'],['☐','PKL-009','Area 2','—','—','1','—','0','Kosong']],42); note(d,252,590,'Usulan diubah Admin. Isi alasan perubahan (wajib).',520,'warn'); button(d,252,680,'Hitung Ulang',130,False); button(d,392,680,'Simpan Pembagian',170,True); save(im,'05-admin-pembagian-kuota.png')
    im,d=frame('Penjadwalan Rute Harian',active='Jadwal Rute'); field(d,252,145,'Tanggal','03 Nov 2026',180,True); field(d,450,145,'Armada','Armada 1',180,True); text(d,650,172,'Supir: Budi Santoso · Area layanan: Area 1',14,False,MUTE); button(d,252,230,'Siapkan Notifikasi WhatsApp',240,True); button(d,502,230,'Siapkan Semua Armada',190,False); button(d,702,230,'Antrian WhatsApp',160,False); note(d,252,290,'Mode manual: klik Buka WhatsApp, kirim dari WhatsApp, lalu Tandai terkirim.',700,'info'); table(d,252,390,[85,170,110,100,220,170],['Urutan','Pangkalan','Area','Kuota','Status WhatsApp','Aksi'],[['1','PKL-005 · Pangkalan Satu','Area 1','60','Belum dikirim','↑  ↓'],['2','PKL-001 · Pangkalan Dua','Area 1','100','Belum dikirim','↑  ↓']],44); button(d,252,540,'Simpan Urutan',140,True); rect(d,(252,650,1540,850), '#fff6d6','#e6be5a',1,8); text(d,275,685,'Area belum punya armada',18,True,WARN); table(d,275,720,[230,130,240,130],['Pangkalan','Kuota','Armada','Aksi'],[['PKL-009','50','Armada 2','Tugaskan']],40); save(im,'06-admin-jadwal-rute-notifikasi.png')
    im,d=frame('Antrian Notifikasi WhatsApp',active='Jadwal Rute'); table(d,252,145,[330,270,270],['Tanggal','Total pesan','Terkirim'],[['Selasa, 03 November 2026','2','0 / 2']],52); note(d,252,275,'Klik Buka WhatsApp, tekan Kirim di aplikasi, lalu kembali dan Tandai terkirim.',720,'info'); button(d,252,350,'Tandai Semua Terkirim',220,False); text(d,252,430,'Armada 1 · Supir: Budi Santoso',17,True,NAVY); table(d,252,465,[80,190,100,220,150,340],['Urutan','Pangkalan','Kuota','Nomor WhatsApp','Status','Aksi'],[['1','PKL-005','60','6281234567890','Belum dikirim','Buka WhatsApp | Tandai terkirim'],['2','PKL-001','100','6281234567891','Belum dikirim','Buka WhatsApp | Tandai terkirim']],44); text(d,252,650,'Tambahan kuota (pengalihan)',17,True,NAVY); table(d,252,685,[80,190,100,220,150,340],['Urutan','Pangkalan','Jumlah','Nomor WhatsApp','Status','Aksi'],[['1','PKL-004','5','6281234567893','Belum dikirim','Buka WhatsApp | Tandai terkirim']],44); save(im,'07-admin-antrian-whatsapp.png')

def mobile_pages():
    def mob(title):
        im=Image.new('RGB',(420,820),BG); d=ImageDraw.Draw(im); rect(d,(0,0,420,58),NAVY,NAVY,1); text(d,20,29,title,19,True,WHITE,'lm'); return im,d
    im,d=mob('Jadwal Hari Ini'); rect(d,(0,58,420,110),WHITE,LINE,1); text(d,18,84,'Armada 1 · Selasa, 03 Nov 2026',15,True,NAVY,'lm'); rect(d,(14,130,406,360),WHITE,LINE,1,8); text(d,30,160,'1. PKL-005',20,True,NAVY); text(d,30,192,'Pangkalan Satu',15); text(d,30,230,'Alamat pangkalan',13,False,MUTE); text(d,30,270,'Kuota terjadwal: 60 tabung',15,True); text(d,30,310,'Belum dikonfirmasi',14,False,WARN); button(d,30,320,'Lihat detail',352,True); rect(d,(14,380,406,590),WHITE,LINE,1,8); text(d,30,410,'2. PKL-001',20,True,NAVY); text(d,30,442,'Pangkalan Dua',15); text(d,30,480,'Kuota terjadwal: 100 tabung',15,True); text(d,30,520,'Sudah dikonfirmasi',14,False,OK); button(d,30,535,'Lihat detail',352,False); save(im,'08-supir-jadwal-360px.png')
    im,d=mob('Detail Kunjungan'); rect(d,(14,90,406,275),WHITE,LINE,1,8); text(d,30,125,'1. PKL-005',20,True,NAVY); text(d,30,158,'Pangkalan Satu',15); text(d,30,190,'Alamat pangkalan',13,False,MUTE); text(d,30,240,'Kuota terjadwal: 60 tabung',15,True); rect(d,(14,295,406,715),WHITE,LINE,1,8); text(d,30,330,'Konfirmasi realisasi',17,True,NAVY); text(d,30,380,'☐ Tanda tangan surat jalan sudah ada',14); field(d,30,430,'Tabung terkirim','',352); note(d,30,520,'Sisa kuota: dihitung otomatis oleh sistem.',352,'warn'); button(d,30,620,'Kirim Realisasi',352,True); button(d,30,670,'Kembali',352,False); save(im,'09-supir-konfirmasi-realisasi-360px.png')

def report_pages():
    im,d=frame('Realisasi dan Pengalihan Sisa Kuota',active='Realisasi & Pengalihan'); button(d,252,145,'Realisasi',120,True); button(d,382,145,'Pengalihan',130,False); field(d,540,138,'Tanggal','03 Nov 2026',190,True); table(d,252,245,[180,140,130,110,190,150,170,100],['Pangkalan','Armada / Supir','Kuota','Terkirim','Sisa','Status','Waktu','Aksi'],[['PKL-005','B 1234 ASM / Budi','60','55','5','Dikonfirmasi','03 Nov 14:20','Koreksi'],['PKL-001','B 1234 ASM / Budi','100','—','—','—','—','—']],44); save(im,'10-admin-realisasi-pengalihan.png')
    im,d=frame('Realisasi dan Pengalihan Sisa Kuota',active='Realisasi & Pengalihan'); button(d,252,145,'Realisasi',120,False); button(d,382,145,'Pengalihan',130,True); field(d,540,138,'Tanggal','03 Nov 2026',190,True); table(d,252,245,[180,120,120,120,150,180],['Pangkalan asal','Area','Kuota','Terkirim','Sisa tersedia',''],[['PKL-005 · Pangkalan Satu','Area 1','60','55','5','Pilih baris'],['PKL-002 · Pangkalan Dua','Area 1','100','100','0','']],44); rect(d,(252,450,1540,760),WHITE,LINE,1,8); text(d,275,485,'Alihkan 5 tabung dari PKL-005',18,True,NAVY); field(d,275,530,'Pangkalan penerima (boleh lintas area)','PKL-004 — Area 2',350,True); field(d,650,530,'Jumlah','5',120); field(d,790,530,'Alasan (opsional)','',350); note(d,275,630,'Penerima dan notifikasi WhatsApp tercatat otomatis.',600,'info'); button(d,275,690,'Alihkan',120,True); save(im,'11-admin-pengalihan.png')
    im,d=frame('Penilaian Kinerja Pangkalan',active='Kinerja Pangkalan'); field(d,252,145,'Dari tanggal','01/11/2026',170); field(d,440,145,'Sampai tanggal','30/11/2026',170); field(d,628,145,'Area','Semua area',170,True); button(d,816,153,'Tampilkan',120,True); text(d,980,173,'Periode: 1–30 November 2026',14,False,MUTE); table(d,252,250,[250,220,220,250],['Indikator','Nilai','Periode','Keterangan'],[['Kuota terjadwal','86.040','1–30 Nov 2026',''],['Realisasi','82.100','1–30 Nov 2026',''],['Rasio ambil keseluruhan','95,4%','30 hari terakhir',''],['Pengalihan','12 kali','120 tabung','']],44); rect(d,(252,490,1540,680),WHITE,LINE,1,8); text(d,275,525,'Realisasi per area',17,True,NAVY); table(d,275,555,[250,950],['Area','Realisasi'],[['Area 1','████████████████ 32.500 tabung'],['Area 2','███████████ 24.100 tabung'],['Area 3','████████ 18.900 tabung']],36); text(d,252,740,'Kinerja per pangkalan',17,True,NAVY); table(d,252,775,[180,120,140,220,120,130,120],['Pangkalan','Realisasi','Tidak diambil','Rasio ambil','Hari penuh','Indeks','Batas'],[['PKL-001 · Satu','2.850','120','95,9%','25/30','0,004054','Aman']],42); save(im,'12-kpi-dashboard.png')
    im,d=frame('Prediksi Kebutuhan Kuota Tabung Periode Berikutnya',active='Prediksi Kebutuhan'); field(d,252,145,'Pangkalan','PKL-007',220,True); field(d,492,145,'Periode data','Bulanan',180,True); button(d,690,153,'Hitung Prediksi',150,True); rect(d,(252,245,930,720),WHITE,LINE,1,8); text(d,275,280,'Aktual vs prediksi (tabung/bulan)',17,True,NAVY); text(d,300,360,'aktual  ───   prediksi - - -',14,False,MUTE); line(d,(300,540,870,350),NAVY,3); line(d,(300,590,870,410),WARN,2); rect(d,(970,245,1540,720),'#f6f8fb',LINE,1,8); text(d,995,280,'Hasil perhitungan',17,True,NAVY); text(d,995,335,'Prediksi November 2026',14,False,MUTE); text(d,995,375,'991 tabung',30,True,NAVY); text(d,995,440,'α = 0,1',16,False,MUTE); text(d,995,480,'MAPE 2,80%',25,True,OK); note(d,995,545,'Hasil prediksi hanya referensi dan tidak mengubah kuota.',470,'info'); text(d,252,790,'Rincian per periode',17,True,NAVY); table(d,252,825,[300,220,220],['Periode','Aktual','Prediksi'],[['Agustus 2026','989','—'],['September 2026','973','989,00'],['Oktober 2026','1.028','987,00']],40); save(im,'13-prediksi-ses.png')
    im,d=frame('Rekap Bulanan',active='Rekap Bulanan'); rect(d,(252,145,1540,220),WHITE,LINE,1,8); text(d,275,180,'Rekap per bulan',18,True,NAVY); table(d,252,260,[180,100,150,150,130,150,130],['Bulan','Dok SA','Total SA','Total kuota','Terkirim','Dialihkan','Aksi'],[['November 2026','1','18.480','18.480','17.900','120','Lihat | Unduh CSV'],['Oktober 2026','4','86.040','86.040','82.100','240','Lihat | Unduh CSV']],44); save(im,'14-rekap-bulanan.png')
    im,d=frame('Audit Log Perubahan Data',role='Pemilik',active='Audit Log'); button(d,1320,105,'Verifikasi Rantai',190,True); field(d,252,175,'Tanggal','',150); field(d,420,175,'Pengguna','Semua pengguna',200,True); field(d,640,175,'Tabel','Semua tabel',180,True); field(d,840,175,'Aksi','Semua aksi',160,True); button(d,1020,183,'Terapkan',110,True); table(d,252,290,[60,180,190,170,500,270,220],['No','Waktu','Pengguna','Tabel','Aksi','Nilai Lama → Baru','Alasan'],[['12','12 Okt 08:01','Admin','Kuota harian','Ubah','130 → 125','Maksimal 125/hari'],['13','12 Okt 14:42','Admin','Pengalihan','Tambah','5 tabung','Sisa kuota']],44); note(d,252,500,'Rantai valid: seluruh catatan cocok.',620,'ok'); text(d,252,590,'Hash ditampilkan ringkas pada kolom tersendiri dalam tabel audit.',14,False,MUTE); save(im,'15-pemilik-audit-log.png')

def main(): login(); admin_pages(); mobile_pages(); report_pages()
if __name__=='__main__': main()
