<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Beranda') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-192.png') }}">
</head>
<body>
@php
    // Menu sidebar per peran, urutan sesuai docs/07-antarmuka.md.
    // 'route' memakai nama route fitur yang BELUM dibuat pada tahap fondasi ini,
    // sehingga dicek dengan Route::has() agar tidak error sebelum fitur dibuat.
    $menuPeran = [
        'admin' => [
            ['route' => 'beranda', 'label' => 'Beranda'],
            ['route' => 'admin.pangkalan.index', 'label' => 'Data Master'],
            ['route' => 'admin.sa.index', 'label' => 'Input SA'],
            ['route' => 'admin.pembagian.index', 'label' => 'Pembagian Kuota'],
            ['route' => 'admin.jadwal.index', 'label' => 'Jadwal Rute'],
            ['route' => 'admin.pengalihan.index', 'label' => 'Realisasi & Pengalihan'],
            ['route' => 'kpi.index', 'label' => 'KPI Dashboard'],
            ['route' => 'prediksi.index', 'label' => 'Prediksi Kebutuhan'],
            ['route' => 'admin.rekap.unduh', 'label' => 'Rekap Bulanan'],
        ],
        'pemilik' => [
            ['route' => 'beranda', 'label' => 'Beranda'],
            ['route' => 'kpi.index', 'label' => 'KPI Dashboard'],
            ['route' => 'prediksi.index', 'label' => 'Prediksi Kebutuhan'],
            ['route' => 'pemilik.audit.index', 'label' => 'Audit Log'],
            ['route' => 'pemilik.pengguna.index', 'label' => 'Pengguna'],
        ],
    ];
    $peran = auth()->user()->role ?? 'admin';
    $menu = $menuPeran[$peran] ?? [];
    $routeAktif = Route::currentRouteName();
    $jumlahNotif = 0;
    if ($peran === 'admin' && auth()->check()) {
        $jumlahNotif = auth()->user()->unreadNotifications()->count();
    }
    // Sorot menu juga pada sub-halaman modul yang sama (mis. admin.sa.create
    // tetap menyorot menu admin.sa.index).
    $prefixRute = static fn (?string $nama): string => $nama === null
        ? ''
        : implode('.', array_slice(explode('.', $nama), 0, 2));
@endphp
<div id="app">
    <header class="top">
        <span class="brand">
            <img src="{{ asset('images/logo-pt-awal-putih.png') }}" alt="Logo PT. Awal Sejahtera Mandiri" class="logo-top">
            <b class="nama-sistem">Sistem Distribusi Kuota Gas Elpiji</b>
        </span>
        <span class="who">
            @if ($peran === 'admin')
                <a class="bel" href="{{ route('admin.notifikasi.index') }}"
                   aria-label="Notifikasi ({{ $jumlahNotif }} belum dibaca)" title="Notifikasi"
                   style="text-decoration:none">
                    <span aria-hidden="true">&#128276;</span>
                    @if ($jumlahNotif > 0)
                        <span class="titik">{{ $jumlahNotif }}</span>
                    @endif
                </a>
            @endif
            @hasSection('lonceng')
                @yield('lonceng')
            @endif
            <span class="nama-user">{{ auth()->user()->nama ?? ucfirst($peran) }}</span>
            <span class="aksi">
                <span class="sep" aria-hidden="true">|</span>
                <a href="{{ Route::has('profil.kata-sandi') ? route('profil.kata-sandi') : '#' }}">Ganti Kata Sandi</a>
                <span class="sep" aria-hidden="true">|</span>
                <form method="POST" action="{{ Route::has('logout') ? route('logout') : '#' }}" style="display:inline">
                    @csrf
                    <button type="submit" class="linklike">Keluar</button>
                </form>
            </span>
        </span>
    </header>
    <div class="shell">
        @if (count($menu))
        <nav class="side" aria-label="Menu">
            @foreach ($menu as $item)
                @php $ada = Route::has($item['route']); @endphp
                <button type="button" data-href="{{ $ada ? route($item['route']) : '#' }}"
                    class="menu-side {{ $routeAktif === $item['route'] || $prefixRute($routeAktif) === $prefixRute($item['route']) ? 'on' : '' }}"
                    {{ $ada ? '' : 'disabled' }}>
                    {{ $item['label'] }}
                </button>
            @endforeach
        </nav>
        @endif
        <main class="main">
            @sectionMissing('tanpa_judul')
                <h1>@yield('judul', 'Beranda')</h1>
            @endif
            @yield('content')
        </main>
    </div>
</div>
<div id="toast" role="status" aria-live="polite"></div>
<dialog id="dlg">
    <p id="dlgMsg" style="margin-top:0"></p>
    <div style="display:flex;gap:8px;justify-content:flex-end">
        <button class="btn sec" id="dlgNo" type="button">Batal</button>
        <button class="btn" id="dlgYes" type="button">Ya</button>
    </div>
</dialog>
<script src="{{ asset('js/app.js') }}"></script>
@yield('skrip')
</body>
</html>
