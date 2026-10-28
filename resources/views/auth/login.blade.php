@extends('layouts.guest')

@section('judul', 'Masuk ke Sistem')

@section('content')
    <div class="login" role="form" aria-label="Form login">
        <h2>Masuk ke Sistem</h2>
        <p>PT. Awal Sejahtera Mandiri</p>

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
    </div>
@endsection
