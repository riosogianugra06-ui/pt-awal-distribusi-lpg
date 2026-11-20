{{--
    Layout bersama halaman error (403, 404, 419, 429, 500), berbahasa Indonesia
    dan tanpa detail teknis (lihat docs/06-keamanan.md bagian 5).
--}}
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('judul') — {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/favicon-192.png') }}">
</head>
<body>
<div id="app">
    <header class="top"><b>Sistem Distribusi Kuota Gas Elpiji</b></header>
    <div class="loginwrap">
        <div class="login" style="text-align:center">
            <h2>@yield('judul')</h2>
            <p>@yield('pesan')</p>
            <a class="btn" href="{{ url('/') }}">Kembali ke Ringkasan</a>
        </div>
    </div>
</div>
</body>
</html>
