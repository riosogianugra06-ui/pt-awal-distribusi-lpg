@extends('layouts.guest')

@section('judul', 'Masuk')

@section('content')
    <div class="login" role="form" aria-label="Form login">
        <img src="{{ asset('images/logo-pt-awal.png') }}" alt="Logo PT. Awal Sejahtera Mandiri" class="logo-login">
        <h2>Selamat Datang</h2>
        <p>Sistem Distribusi Kuota Elpiji · PT. Awal Sejahtera Mandiri</p>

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
            <button class="btn" type="submit">Masuk</button>
        </form>
        <p class="note" style="margin:14px 0 0">Gunakan akun yang diberikan oleh admin.</p>
    </div>
@endsection
