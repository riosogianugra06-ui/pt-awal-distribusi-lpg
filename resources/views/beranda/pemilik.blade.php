@extends('layouts.app')

@section('judul', 'Ringkasan')

@section('content')
    <div class="cards">
        <div class="stat"><span>Realisasi hari ini</span><b>{{ number_format($realisasiHariIni, 0, ',', '.') }}</b></div>
        <div class="stat"><span>Tidak diambil bulan ini</span><b>{{ number_format($tidakDiambilBulanIni, 0, ',', '.') }}</b></div>
        <div class="stat @if ($lewatBatas > 0) warnc @endif"><span>Pangkalan lewat batas (30 hari)</span><b>{{ number_format($lewatBatas, 0, ',', '.') }}</b></div>
        <div class="stat"><span>Catatan audit log</span><b>{{ number_format($jumlahAudit, 0, ',', '.') }}</b></div>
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
