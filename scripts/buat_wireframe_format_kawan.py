# -*- coding: utf-8 -*-
"""Storyboard wireframe bergaya referensi: beberapa layar ponsel dalam satu papan.
Isi layar mengikuti Blade aktual aplikasi, bukan desain fitur baru.
"""
from pathlib import Path
from PIL import Image, ImageDraw, ImageFont

OUT = Path('docs/ui/wireframe')
BG, WHITE, DARK, MID, LINE, LIGHT = '#ffffff', '#ffffff', '#303030', '#777777', '#b8b8b8', '#eeeeee'
FONT = 'C:/Windows/Fonts/arial.ttf'; BOLD = 'C:/Windows/Fonts/arialbd.ttf'


def font(size, bold=False):
    try: return ImageFont.truetype(BOLD if bold else FONT, size)
    except OSError: return ImageFont.load_default()


def text(d, x, y, value, size=10, bold=False, fill=DARK, anchor='la'):
    d.text((x, y), str(value), font=font(size, bold), fill=fill, anchor=anchor)


def rect(d, xy, fill=WHITE, outline=LINE, width=1):
    d.rectangle(xy, fill=fill, outline=outline, width=width)


def line(d, xy, fill=LINE, width=1):
    d.line(xy, fill=fill, width=width)


def field(d, x, y, w, label, value=''):
    text(d, x, y, label, 8, True)
    rect(d, (x, y + 8, x + w, y + 28), WHITE, LINE, 1)
    if value: text(d, x + 5, y + 18, value, 8, False, MID, 'lm')


def button(d, x, y, w, label, dark=True):
    rect(d, (x, y, x+w, y+22), DARK if dark else WHITE, DARK, 1)
    text(d, x+w/2, y+11, label, 8, True, WHITE if dark else DARK, 'mm')


def title(d, x, y, value):
    text(d, x, y, value, 9, True, DARK)


def phone(canvas, x, y, w, h, label, draw_screen):
    d = ImageDraw.Draw(canvas)
    title(d, x, y-18, label)
    # Bingkai ponsel dan status bar seperti contoh.
    rect(d, (x, y, x+w, y+h), WHITE, DARK, 1)
    text(d, x+7, y+10, '6:39', 6, False, MID)
    text(d, x+w-43, y+10, '◦◦◦  ▰', 6, False, MID)
    line(d, (x, y+21, x+w, y+21), LINE, 1)
    draw_screen(d, x, y+22, w, h-22)


def header(d, x, y, w, label=''):
    line(d, (x, y+24, x+w, y+24), DARK, 1)
    text(d, x+10, y+13, '‹', 18, False, DARK, 'mm')
    text(d, x+w/2, y+13, label, 9, False, MID, 'mm')
    text(d, x+w-10, y+13, '×', 14, False, DARK, 'mm')


def bottom(d, x, y, w, labels=('Beranda','Jadwal','Notifikasi')):
    line(d, (x, y, x+w, y), LINE, 1)
    step = w/len(labels)
    for i, label in enumerate(labels):
        text(d, x+step*i+step/2, y+13, label, 6, False, MID, 'mm')


def screen_login(d,x,y,w,h):
    text(d,x+w/2,y+45,'Selamat Datang',13,False,MID,'mm'); text(d,x+w/2,y+63,'PT. Awal Sejahtera Mandiri',7,False,MID,'mm')
    button(d,x+15,y+82,w-30,'Masuk',True); field(d,x+15,y+125,w-30,'Username'); field(d,x+15,y+165,w-30,'Kata sandi'); button(d,x+15,y+210,w-30,'Masuk',True); button(d,x+15,y+240,w-30,'Buat akun',False)
    text(d,x+w/2,y+280,'Sistem menggunakan username dan kata sandi.',7,False,MID,'mm')


def screen_beranda(d,x,y,w,h):
    header(d,x,y,w,'Ringkasan Hari Ini'); text(d,x+10,y+42,'Selasa, 03 November 2026',8,True); text(d,x+10,y+58,'SA hari ini: 3.080 tabung · 116 pangkalan',7,False,MID)
    for i,(a,b) in enumerate([('Input SA','Selesai'),('Pembagian Kuota','Sekarang'),('Jadwal Rute','Berikutnya'),('Realisasi','Menunggu')]):
        yy=y+82+i*46; rect(d,(x+10,yy,x+w-10,yy+36),WHITE,LINE,1); text(d,x+18,yy+12,str(i+1),10,True); text(d,x+38,yy+12,a,8,True); text(d,x+38,yy+26,b,7,False,MID)
    text(d,x+10,y+285,'Perlu perhatian',9,True); line(d,(x+10,y+298,x+w-10,y+298)); text(d,x+15,y+315,'2 pesan WhatsApp belum dikirim',7); text(d,x+15,y+333,'3 pangkalan memiliki sisa kuota',7); bottom(d,x,y+h-35,w)


def screen_master(d,x,y,w,h):
    header(d,x,y,w,'Data Master');
    for i,t in enumerate(['Pangkalan','Supir','Armada','Pengambilan']):
        xx=x+8+i*(w-16)/4; rect(d,(xx,y+34,xx+(w-16)/4-3,y+52),DARK if i==0 else WHITE,DARK,1); text(d,xx+(w-16)/8,y+43,t,6,True,WHITE if i==0 else DARK,'mm')
    field(d,x+10,y+70,w-20,'Cari kode/nama','PKL-'); field(d,x+10,y+110,w-20,'Area','Semua area'); button(d,x+10,y+150,w-20,'Cari',False)
    text(d,x+10,y+190,'Kode       Nama pangkalan',7,True); line(d,(x+10,y+200,x+w-10,y+200));
    for i in range(4):
        yy=y+215+i*42; text(d,x+10,yy,f'PKL-00{i+1}',7,True); text(d,x+65,yy,'Pangkalan '+str(i+1),7); text(d,x+10,yy+14,'Area '+str((i%2)+1)+'   08xxxxxxxxxx',6,False,MID); line(d,(x+10,yy+25,x+w-10,yy+25))


def screen_sa(d,x,y,w,h):
    header(d,x,y,w,'Input SA (Surat Alokasi)'); field(d,x+10,y+40,w-20,'Nomor SA','SA-REG-2026-11-01'); field(d,x+10,y+80,w-20,'Jenis SA','Reguler'); field(d,x+10,y+120,w-20,'Terima tanggal','01/11/2026'); field(d,x+10,y+160,w-20,'Berlaku dari / sampai','03/11/2026 — 08/11/2026');
    text(d,x+10,y+210,'No   Tanggal       Hari       Jumlah (tabung)',7,True); line(d,(x+10,y+220,x+w-10,y+220));
    for i in range(4):
        yy=y+235+i*30; text(d,x+10,yy,str(i+1),7); text(d,x+35,yy,'0'+str(3+i)+'/11/2026',7); text(d,x+105,yy,['Selasa','Rabu','Kamis','Jumat'][i],7); text(d,x+160,yy,'3.080',7); line(d,(x+10,yy+12,x+w-10,yy+12))
    text(d,x+10,y+375,'Total dihitung sistem: 12.320 tabung',8,True); button(d,x+10,y+405,w-20,'Simpan SA',True)


def screen_pembagian(d,x,y,w,h):
    header(d,x,y,w,'Pembagian Kuota'); field(d,x+10,y+40,w-20,'Tanggal SA','03.11.2026 — Selasa');
    for i,(a,b) in enumerate([('SA hari ini','3.080'),('Penerima','4 / 116'),('Belum terbagi','2.720')]):
        xx=x+10+i*(w-20)/3; rect(d,(xx,y+85,xx+(w-20)/3-5,y+130),WHITE,LINE,1); text(d,xx+5,y+100,a,6,False,MID); text(d,xx+5,y+119,b,9,True)
    text(d,x+10,y+155,'Terima  Pangkalan  Indeks   Usulan   Kuota akhir',6,True); line(d,(x+10,y+164,x+w-10,y+164));
    for i in range(5):
        yy=y+180+i*34; text(d,x+10,yy,'☑' if i<3 else '☐',8); text(d,x+35,yy,'PKL-00'+str(i+1),7); text(d,x+98,yy,'0,004054',6); text(d,x+160,yy,'25',7); text(d,x+205,yy,'25',7); line(d,(x+10,yy+14,x+w-10,yy+14))
    note='Usulan manual wajib diberi alasan.'; rect(d,(x+10,y+365,x+w-10,y+397),LIGHT,LIGHT,1); text(d,x+16,y+381,note,7,False,DARK,'lm'); button(d,x+10,y+415,w-20,'Simpan Pembagian',True)


def screen_jadwal(d,x,y,w,h):
    header(d,x,y,w,'Penjadwalan Rute Harian'); field(d,x+10,y+40,w-20,'Tanggal','03 Nov 2026'); field(d,x+10,y+80,w-20,'Armada','Armada 1'); text(d,x+10,y+143,'Supir: Budi Santoso · Area layanan: Area 1',7,False,MID); button(d,x+10,y+165,w-20,'Siapkan Notifikasi WhatsApp',True); button(d,x+10,y+195,w-20,'Antrian WhatsApp',False); text(d,x+10,y+240,'Urutan   Pangkalan          Kuota   Status WA',7,True); line(d,(x+10,y+250,x+w-10,y+250));
    for i in range(3):
        yy=y+267+i*38; text(d,x+10,yy,str(i+1),7); text(d,x+35,yy,'PKL-00'+str(i+5),7,True); text(d,x+150,yy,'60',7); text(d,x+180,yy,'Belum dikirim',6,False,MID); line(d,(x+10,yy+14,x+w-10,yy+14))
    text(d,x+10,y+390,'Area belum punya armada',8,True); text(d,x+10,y+408,'Pilih armada lalu Tugaskan.',7,False,MID)


def screen_antrian(d,x,y,w,h):
    header(d,x,y,w,'Antrian Notifikasi WhatsApp');
    for i,(a,b) in enumerate([('Tanggal','03 Nov 2026'),('Pesan','2'),('Terkirim','0 / 2')]):
        xx=x+10+i*(w-20)/3; text(d,xx,y+45,a,6,False,MID); text(d,xx,y+62,b,9,True)
    rect(d,(x+10,y+84,x+w-10,y+124),LIGHT,LIGHT,1); text(d,x+16,y+104,'Buka WhatsApp → Kirim → Tandai terkirim',7,False,DARK,'lm'); button(d,x+10,y+140,w-20,'Tandai Semua Terkirim',False); text(d,x+10,y+190,'Armada 1 · Supir: Budi Santoso',8,True); text(d,x+10,y+220,'PKL-005   60   Belum dikirim',7); button(d,x+10,y+235,w-20,'Buka WhatsApp',False); text(d,x+10,y+280,'PKL-001   100  Belum dikirim',7); button(d,x+10,y+295,w-20,'Buka WhatsApp',False); text(d,x+10,y+345,'Tambahan kuota (pengalihan)',8,True); text(d,x+10,y+375,'PKL-004   5   Belum dikirim',7)


def screen_supir(d,x,y,w,h):
    header(d,x,y,w,'Jadwal Hari Ini'); text(d,x+10,y+45,'Armada 1 · Selasa, 03 Nov 2026',8,True); 
    for i,(code,name,q,status) in enumerate([('PKL-005','Pangkalan Satu','60','Belum dikonfirmasi'),('PKL-001','Pangkalan Dua','100','Sudah dikonfirmasi')]):
        yy=y+75+i*160; rect(d,(x+10,yy,x+w-10,yy+135),WHITE,LINE,1); text(d,x+20,yy+20,f'{i+1}. {code}',10,True); text(d,x+20,yy+42,name,8); text(d,x+20,yy+70,'Kuota terjadwal: '+q+' tabung',8,True); text(d,x+20,yy+90,status,7,False,MID); button(d,x+20,yy+103,w-40,'Lihat detail',False)


def screen_realisasi(d,x,y,w,h):
    header(d,x,y,w,'Detail Kunjungan'); text(d,x+10,y+48,'1. PKL-005',11,True); text(d,x+10,y+68,'Pangkalan Satu',8); text(d,x+10,y+94,'Kuota terjadwal: 60 tabung',8,True); line(d,(x+10,y+112,x+w-10,y+112)); text(d,x+10,y+140,'☐ Tanda tangan surat jalan sudah ada',7); field(d,x+10,y+175,w-20,'Tabung terkirim','55'); rect(d,(x+10,y+235,x+w-10,y+270),LIGHT,LIGHT,1); text(d,x+16,y+252,'Sisa kuota: dihitung otomatis oleh sistem',7,False,DARK,'lm'); button(d,x+10,y+300,w-20,'Kirim Realisasi',True); button(d,x+10,y+335,w-20,'Kembali',False)


def screen_pengalihan(d,x,y,w,h):
    header(d,x,y,w,'Pengalihan'); field(d,x+10,y+40,w-20,'Tanggal','03 Nov 2026'); text(d,x+10,y+100,'Pangkalan asal      Kuota  Terkirim  Sisa tersedia',6,True); line(d,(x+10,y+110,x+w-10,y+110)); text(d,x+10,y+130,'PKL-005 · Area 1       60       55          5',7); line(d,(x+10,y+145,x+w-10,y+145)); text(d,x+10,y+180,'Alihkan 5 tabung dari PKL-005',9,True); field(d,x+10,y+215,w-20,'Pangkalan penerima','PKL-004 — Area 2'); field(d,x+10,y+255,w-20,'Jumlah','5'); field(d,x+10,y+295,w-20,'Alasan (opsional)',''); button(d,x+10,y+350,w-20,'Alihkan',True); text(d,x+10,y+395,'Penerima dan notifikasi WhatsApp tercatat otomatis.',7,False,MID)


def screen_kpi(d,x,y,w,h):
    header(d,x,y,w,'Penilaian Kinerja Pangkalan'); field(d,x+10,y+40,w-20,'Dari / Sampai','01/11/2026 — 30/11/2026'); field(d,x+10,y+80,w-20,'Area','Semua area'); button(d,x+10,y+120,w-20,'Tampilkan',False); text(d,x+10,y+175,'Kuota terjadwal     86.040',8,True); text(d,x+10,y+200,'Realisasi             82.100',8,True); text(d,x+10,y+225,'Rasio ambil          95,4%',8,True); text(d,x+10,y+270,'Realisasi per area',9,True); line(d,(x+15,y+300,x+w-15,y+250),DARK,2); line(d,(x+15,y+330,x+w-15,y+285),DARK,2); text(d,x+10,y+375,'Kinerja per pangkalan',9,True); text(d,x+10,y+400,'PKL-001  |  2.850  |  95,9%  |  Aman',7); text(d,x+10,y+430,'PKL-002  |  2.600  |  88,4%  |  Lewat',7)


def screen_prediksi(d,x,y,w,h):
    header(d,x,y,w,'Prediksi Kebutuhan'); field(d,x+10,y+40,w-20,'Pangkalan','PKL-007'); field(d,x+10,y+80,w-20,'Periode data','Bulanan'); button(d,x+10,y+120,w-20,'Hitung Prediksi',True); text(d,x+10,y+175,'Aktual vs prediksi',9,True); line(d,(x+15,y+310,x+w-15,y+220),DARK,2); line(d,(x+15,y+285,x+w-15,y+250),MID,2); rect(d,(x+10,y+335,x+w-10,y+455),LIGHT,LIGHT,1); text(d,x+20,y+360,'Hasil perhitungan',9,True); text(d,x+20,y+390,'Prediksi: 991 tabung',9,True); text(d,x+20,y+415,'α = 0,1   MAPE = 2,80%',8,False,MID); text(d,x+10,y+490,'Rincian per periode',9,True); text(d,x+10,y+520,'Agustus 2026   989   —',7); text(d,x+10,y+545,'September 2026  973   989',7)


def screen_rekap(d,x,y,w,h):
    header(d,x,y,w,'Rekap Bulanan'); text(d,x+10,y+50,'Rekap per bulan',10,True); line(d,(x+10,y+65,x+w-10,y+65));
    for i,(bulan,sa,kuota,kirim) in enumerate([('November 2026','1','18.480','17.900'),('Oktober 2026','4','86.040','82.100')]):
        yy=y+90+i*105; text(d,x+10,yy,bulan,8,True); text(d,x+10,yy+23,'Dok SA: '+sa+'   Total SA: '+kuota,7); text(d,x+10,yy+42,'Terkirim: '+kirim+'   Dialihkan: 120',7); button(d,x+10,yy+63,w-20,'Lihat     Unduh CSV',False)


def screen_audit(d,x,y,w,h):
    header(d,x,y,w,'Audit Log Perubahan Data'); button(d,x+10,y+40,w-20,'Verifikasi Rantai',True); field(d,x+10,y+85,w-20,'Filter','Tanggal · Pengguna · Tabel · Aksi'); text(d,x+10,y+145,'No  Waktu       Pengguna  Tabel',6,True); line(d,(x+10,y+155,x+w-10,y+155));
    for i in range(4):
        yy=y+175+i*55; text(d,x+10,yy,str(12+i),7); text(d,x+35,yy,'12 Okt 08:01',6); text(d,x+105,yy,'Admin',7); text(d,x+10,yy+18,'Ubah · Kuota harian',7); text(d,x+10,yy+34,'130 → 125 · Maksimal 125/hari',6,False,MID); line(d,(x+10,yy+43,x+w-10,yy+43))
    rect(d,(x+10,y+410,x+w-10,y+445),LIGHT,LIGHT,1); text(d,x+18,y+428,'Rantai valid: seluruh catatan cocok.',7,True,DARK,'lm')


def board(name, screens, cols=6):
    pw, ph, gapx, gapy = 240, 540, 38, 80
    marginx, marginy = 42, 55
    rows=(len(screens)+cols-1)//cols
    canvas=Image.new('RGB',(marginx*2+cols*pw+(cols-1)*gapx, marginy*2+rows*ph+(rows-1)*gapy),BG)
    for i,(label,fn) in enumerate(screens):
        x=marginx+(i%cols)*(pw+gapx); y=marginy+(i//cols)*(ph+gapy); phone(canvas,x,y,pw,ph,label,fn)
    canvas.save(OUT/name)


def main():
    board('wireframe-kawan-01-alur-admin.png', [('Initial login',screen_login),('Home / Ringkasan',screen_beranda),('Data Master',screen_master),('Input SA',screen_sa),('Pembagian Kuota',screen_pembagian),('Jadwal Rute',screen_jadwal)])
    board('wireframe-kawan-02-operasional.png', [('Antrian WhatsApp',screen_antrian),('Jadwal Supir',screen_supir),('Detail & Realisasi',screen_realisasi),('Realisasi Admin',screen_realisasi),('Pengalihan',screen_pengalihan),('KPI Dashboard',screen_kpi)])
    board('wireframe-kawan-03-laporan-pemilik.png', [('Prediksi SES',screen_prediksi),('Rekap Bulanan',screen_rekap),('Audit Log',screen_audit),('Kinerja Pangkalan',screen_kpi),('Ringkasan Pemilik',screen_kpi),('Verifikasi Audit',screen_audit)])

if __name__ == '__main__': main()
