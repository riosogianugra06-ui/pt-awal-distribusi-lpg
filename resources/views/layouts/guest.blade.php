<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul', 'Masuk ke Sistem') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-192.png') }}">
</head>
<body>
<div id="app">
    <header class="top"><span class="brand"><img src="{{ asset('images/logo-pt-awal-putih.png') }}" alt="Logo PT. Awal Sejahtera Mandiri" class="logo-top"><b class="nama-sistem">Sistem Distribusi Kuota Gas Elpiji</b></span></header>
    <div class="loginwrap">
        @yield('content')
    </div>
</div>
@yield('skrip')
</body>
</html>
