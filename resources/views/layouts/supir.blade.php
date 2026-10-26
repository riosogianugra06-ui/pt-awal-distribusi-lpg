<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Jadwal Hari Ini') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div id="app">
    <header class="top">
        <b>Sistem Distribusi Kuota Gas Elpiji</b>
        <span class="who">
            {{ $namaPeran ?? 'Supir' }}
            <span aria-hidden="true">|</span>
            <form method="POST" action="{{ Route::has('logout') ? route('logout') : '#' }}" style="display:inline">
                @csrf
                <button type="submit" class="tombol-keluar">Keluar</button>
            </form>
        </span>
    </header>
    <div class="phonewrap">
        <div class="phone">
            <div class="ph">@yield('judul', 'Jadwal Hari Ini')</div>
            <div class="pb">
                @yield('content')
            </div>
        </div>
    </div>
</div>
@yield('skrip')
</body>
</html>
