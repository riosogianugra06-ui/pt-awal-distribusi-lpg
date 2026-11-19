@extends('layouts.app')

@section('judul', 'Beranda')

@section('content')
    <div class="cards">
        <div class="stat"><span>Realisasi hari ini</span><b>-</b></div>
        <div class="stat"><span>Sisa kuota</span><b>-</b></div>
        <div class="stat"><span>Pangkalan melampaui batas standar</span><b>-</b></div>
        <div class="stat"><span>Catatan audit log</span><b>-</b></div>
    </div>
    <div class="steps">
        <button type="button" data-href="{{ Route::has('kpi.index') ? route('kpi.index') : '#' }}" class="menu-side">
            <b>Kinerja Pangkalan</b><small>Rasio ambil, hari penuh, indeks, status batas.</small>
        </button>
        <button type="button" data-href="{{ Route::has('prediksi.index') ? route('prediksi.index') : '#' }}" class="menu-side">
            <b>Prediksi Kebutuhan</b><small>SES dan MAPE sebagai referensi.</small>
        </button>
        <button type="button" data-href="{{ Route::has('pemilik.audit.index') ? route('pemilik.audit.index') : '#' }}" class="menu-side">
            <b>Audit Log</b><small>Telusuri perubahan dan verifikasi rantai.</small>
        </button>
    </div>
@endsection
