@extends('errors.layout')

@section('judul', '429 — Terlalu Banyak Permintaan')

@php
    // Nilai dari penangan exception (61 detik) dipakai apa adanya. Pembacaan
    // header exception hanya jika cadangan saat view dirender langsung oleh Laravel.
    if (! isset($detik)) {
        $detik = 60;
        if (isset($exception) && method_exists($exception, 'getHeaders')) {
            $headers = $exception->getHeaders();
            if (isset($headers['Retry-After'])) {
                $detik = max(1, (int) $headers['Retry-After']);
            }
        }
    }
@endphp

@section('pesan')
    <span id="pesan-throttle">Terlalu banyak percobaan dalam waktu singkat.<br>Silakan tunggu <b id="countdown-timer" data-detik="{{ $detik }}">{{ $detik }}</b> detik sebelum mencoba login kembali.</span>
@endsection

@section('tombol')
    <a class="btn" id="btn-kembali" href="{{ route('login') }}">Kembali ke Halaman Login</a>
@endsection

@section('skrip')
    <script src="{{ asset('js/throttle-countdown.js') }}"></script>
@endsection
