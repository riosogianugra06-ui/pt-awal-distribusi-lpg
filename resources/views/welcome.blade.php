<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<div id="app">
    <header class="top"><b>Sistem Distribusi Kuota Gas Elpiji</b></header>
    <div class="loginwrap">
        <div class="login" style="text-align:center">
            <h2>{{ config('app.name') }}</h2>
            <p>Silakan masuk untuk menggunakan sistem.</p>
            <a class="btn" href="{{ route('login') }}">Masuk</a>
        </div>
    </div>
</div>
</body>
</html>
