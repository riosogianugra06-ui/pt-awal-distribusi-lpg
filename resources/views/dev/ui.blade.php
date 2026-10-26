{{--
    Halaman pembanding komponen Blade vs prototipe. Hanya aktif di APP_ENV=local
    (lihat routes/web.php). Dipakai untuk mencocokkan tampilan dengan
    docs/ui/screenshot/*.png sebelum fitur dibangun di atasnya.
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Contoh Komponen UI — Dev</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div id="app">
    <header class="top"><b>Sistem Distribusi Kuota Gas Elpiji</b><span class="who">Dev <span aria-hidden="true">|</span> <a href="#">Keluar</a></span></header>
    <div class="shell">
        <nav class="side" aria-label="Menu">
            <button type="button" class="on">Contoh Komponen</button>
        </nav>
        <main class="main">
            <h1>Contoh Komponen UI</h1>
            <p class="mute" style="margin-top:0">Halaman ini hanya tampil saat <code>APP_ENV=local</code>. Dipakai membandingkan
                komponen Blade dengan <code>docs/ui/prototipe.html</code> dan <code>docs/ui/screenshot/*.png</code>.</p>

            <h2 style="color:var(--navy);font-size:18px">x-stat</h2>
            <div class="cards">
                <x-stat label="SA tanggal ini" value="3.080" />
                <x-stat label="Belum terbagi" value="2.700" variant="warn" />
                <x-stat label="Melampaui batas" value="1" variant="bad" />
            </div>

            <h2 style="color:var(--navy);font-size:18px">x-status (teks)</h2>
            <p>
                <x-status tipe="batas" nilai="aman" /> ·
                <x-status tipe="batas" nilai="dipotong_harian" /> ·
                <x-status tipe="batas" nilai="dipotong_bulanan" :sisa="40" /> ·
                <x-status tipe="batas" nilai="melampaui_standar" /> ·
                <x-status tipe="batas" nilai="tidak_dicentang" />
            </p>

            <h2 style="color:var(--navy);font-size:18px">x-status (pill)</h2>
            <p>
                <x-status tipe="kirim" nilai="terkirim" bentuk="pill" />
                <x-status tipe="kirim" nilai="menunggu" bentuk="pill" />
                <x-status tipe="kirim" nilai="gagal" bentuk="pill" />
            </p>

            <h2 style="color:var(--navy);font-size:18px">x-box</h2>
            <x-box tipe="ok" judul="Rantai valid: seluruh 128 catatan cocok.">Diperiksa 26 Oktober 2026, 09.00 WIB</x-box>
            <x-box tipe="warn" judul="Data belum cukup untuk prediksi">Minimal 3 periode diperlukan.</x-box>
            <x-box tipe="bad" judul="Rantai terputus pada baris #5: hash tidak cocok.">Segera hubungi Pemilik.</x-box>

            <h2 style="color:var(--navy);font-size:18px">x-tabel / x-tabel-kosong</h2>
            <x-tabel>
                <x-slot:head>
                    <th>Kode</th><th>Area</th><th class="c">Indeks</th><th class="r">Kuota</th>
                </x-slot:head>
                <tr>
                    <td><b>PKL-001</b></td><td>A</td><td class="c">0,004054</td><td class="r">25</td>
                </tr>
                <tr>
                    <td><b>PKL-002</b></td><td>A</td><td class="c">0,021200</td><td class="r">125</td>
                </tr>
            </x-tabel>
            <div style="height:14px"></div>
            <x-tabel>
                <x-slot:head>
                    <th>Kode</th><th>Area</th>
                </x-slot:head>
                <x-tabel-kosong :kolom="2" pesan="Tidak ada pangkalan pada filter ini." />
            </x-tabel>

            <h2 style="color:var(--navy);font-size:18px">x-dialog-alasan</h2>
            <button class="btn sec" type="button" id="bukaDialogContoh">Buka contoh dialog alasan</button>
            <x-dialog-alasan id="dlgContoh" judul="Ubah indeks pangkalan" action="#" method="PUT">
                <p class="note" style="margin:4px 0 0">Perubahan indeks akan tercatat di audit log.</p>
            </x-dialog-alasan>
        </main>
    </div>
</div>
<div id="toast" role="status" aria-live="polite"></div>
<dialog id="dlg"><p id="dlgMsg" style="margin-top:0"></p><div style="display:flex;gap:8px;justify-content:flex-end"><button class="btn sec" id="dlgNo" type="button">Batal</button><button class="btn" id="dlgYes" type="button">Ya</button></div></dialog>
<script src="{{ asset('js/app.js') }}"></script>
<script src="{{ asset('js/dev-ui.js') }}"></script>
</body>
</html>
