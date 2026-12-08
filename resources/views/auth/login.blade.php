@extends('layouts.guest')

@section('judul', 'Masuk')

@section('content')
    <div class="login" role="form" aria-label="Form login">
        <img src="{{ asset('images/logo-pt-awal.png') }}" alt="Logo PT. Awal Sejahtera Mandiri" class="logo-login">
        <h2>Selamat Datang</h2>
        <p>Sistem Distribusi Kuota Elpiji · PT. Awal Sejahtera Mandiri</p>

        @if (!empty($detikTersisa) && $detikTersisa > 0)
            <div class="box warn" id="box-throttle" role="status" style="margin-bottom:16px">
                <div>Terlalu banyak percobaan masuk. Silakan tunggu <b id="countdown-login" data-detik="{{ $detikTersisa }}">{{ $detikTersisa }}</b> detik sebelum mencoba lagi.</div>
            </div>
        @endif

        @if ($errors->any())
            <div class="err" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf
            <label class="f">Username
                <input type="text" name="username" value="{{ old('username') }}" required autofocus autocomplete="username">
            </label>
            <label class="f">Kata sandi
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <button class="btn" type="submit" id="btn-submit-login">Masuk</button>
        </form>
    </div>
@endsection

@section('skrip')
    @if (!empty($detikTersisa) && $detikTersisa > 0)
        <script src="{{ asset('js/throttle-countdown.js') }}"></script>
    @endif
@endsection
