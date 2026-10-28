@extends('layouts.app')

@section('judul', 'Ganti Kata Sandi')

@section('content')
    <div class="card" style="max-width:420px">
        @if (session('status'))
            <div class="box ok"><b>{{ session('status') }}</b></div>
        @endif

        <form method="POST" action="{{ route('profil.kata-sandi') }}">
            @csrf
            @method('PUT')
            <label class="f">Kata sandi lama
                <input type="password" name="kata_sandi_lama" required autocomplete="current-password">
            </label>
            @error('kata_sandi_lama')
                <div class="bad">{{ $message }}</div>
            @enderror

            <label class="f">Kata sandi baru
                <input type="password" name="kata_sandi_baru" required minlength="8" autocomplete="new-password">
            </label>
            @error('kata_sandi_baru')
                <div class="bad">{{ $message }}</div>
            @enderror

            <label class="f">Konfirmasi kata sandi baru
                <input type="password" name="kata_sandi_baru_confirmation" required minlength="8" autocomplete="new-password">
            </label>

            <button class="btn" type="submit">Simpan</button>
        </form>
    </div>
@endsection
