{{--
    Contoh sementara untuk membandingkan layouts/app (topbar + sidebar) dengan
    docs/ui/screenshot/02-admin-beranda.png. Hanya aktif di APP_ENV=local.
    Menu sidebar dipaksa daftar tetap (bukan dari auth()->user()) agar bisa dibuka tanpa login.
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Beranda — Dev</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div id="app">
    <header class="top">
        <b>Sistem Distribusi Kuota Gas Elpiji</b>
        <span class="who">Admin <span aria-hidden="true">|</span> <a href="#">Keluar</a></span>
    </header>
    <div class="shell">
        <nav class="side" aria-label="Menu">
            <button type="button" class="on">Beranda</button>
            <button type="button">Data Master</button>
            <button type="button">Input SA</button>
            <button type="button">Pembagian Kuota</button>
            <button type="button">Jadwal Rute</button>
            <button type="button">Realisasi & Pengalihan</button>
            <button type="button">KPI Dashboard</button>
            <button type="button">Prediksi Kebutuhan</button>
        </nav>
        <main class="main">
            <h1>Beranda</h1>
            <p class="mute" style="margin-top:0">Alur kerja harian Admin mengikuti flowmap usulan. Klik langkah untuk membuka layarnya.</p>
            <div class="steps">
                <button type="button"><b>Input SA</b><small>Masukkan SA mingguan per tanggal dan cocokkan total.</small></button>
                <button type="button"><b>Pembagian Kuota</b><small>Centang pangkalan peminta, tinjau usulan RBR.</small></button>
                <button type="button"><b>Jadwal Rute</b><small>Atur urutan dan kirim notifikasi WhatsApp.</small></button>
                <button type="button"><b>Supir Konfirmasi</b><small>Supir melaporkan realisasi di ponsel (lihat sebagai Supir).</small></button>
                <button type="button"><b>Pengalihan Sisa</b><small>Alihkan sisa kuota dengan pemeriksaan batas.</small></button>
                <button type="button"><b>KPI &amp; Prediksi</b><small>Pantau kinerja dan indeks pangkalan.</small></button>
            </div>
            <p class="note">Data Master (116 pangkalan, 4 area) dikelola dari menu Data Master. Perubahan data tersimpan di memori selama halaman terbuka.</p>
        </main>
    </div>
</div>
</body>
</html>
