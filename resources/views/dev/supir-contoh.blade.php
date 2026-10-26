{{--
    Contoh sementara untuk membandingkan layouts/supir dengan
    docs/ui/screenshot/07-supir-jadwal-hari-ini-360px.png. Hanya aktif di APP_ENV=local.
--}}
@extends('layouts.supir')

@section('judul', 'Jadwal Hari Ini')

@section('content')
    <b>Armada 1 · Senin, 12 Okt 2026</b>
    <div style="height:10px"></div>
    <div class="item">
        <b>1. PKL-001</b>
        <div class="mute">Kuota 100 tabung</div>
        <div class="ok">✓ Terkonfirmasi (100)</div>
    </div>
    <div class="item">
        <b>2. PKL-002</b>
        <div class="mute">Kuota 125 tabung</div>
        <button class="btn sm" type="button">Konfirmasi</button>
    </div>
    <div class="item">
        <b>3. PKL-007</b>
        <div class="mute">Kuota 90 tabung</div>
        <button class="btn sm" type="button">Konfirmasi</button>
    </div>
    <div class="item">
        <b>4. PKL-011</b>
        <div class="mute">Kuota 110 tabung</div>
        <button class="btn sm" type="button">Konfirmasi</button>
    </div>
    <p class="note">Rute dan kuota hanya milik supir yang masuk. Layar dirancang satu kolom dan terbaca pada lebar 360 piksel.</p>
@endsection
