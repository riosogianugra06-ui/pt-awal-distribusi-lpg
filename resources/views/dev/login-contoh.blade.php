{{--
    Contoh sementara untuk membandingkan layouts/guest dengan docs/ui/screenshot/01-login.png.
    Hanya aktif di APP_ENV=local (lihat routes/web.php). Bukan halaman login sungguhan.
--}}
@extends('layouts.guest')

@section('judul', 'Masuk ke Sistem')

@section('content')
    <div class="login" role="form" aria-label="Form login">
        <h2>Masuk ke Sistem</h2>
        <p>PT. Awal Sejahtera Mandiri</p>
        <label class="f">Username
            <input type="text" required autofocus>
        </label>
        <label class="f">Kata sandi
            <input type="password" required>
        </label>
        <button class="btn" type="button">Masuk</button>
    </div>
@endsection
