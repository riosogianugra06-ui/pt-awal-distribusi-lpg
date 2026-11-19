@extends('layouts.app')

@section('judul', 'Beranda')

@section('content')
    <p class="mute" style="margin-top:0">Pilih langkah kerja hari ini untuk membuka halamannya.</p>
    <div class="steps">
        <button type="button" data-href="{{ Route::has('admin.sa.index') ? route('admin.sa.index') : '#' }}" class="menu-side">
            <b>Input SA</b><small>Masukkan SA mingguan per tanggal dan cocokkan total.</small>
        </button>
        <button type="button" data-href="{{ Route::has('admin.pembagian.index') ? route('admin.pembagian.index') : '#' }}" class="menu-side">
            <b>Pembagian Kuota</b><small>Centang pangkalan peminta, tinjau usulan RBR.</small>
        </button>
        <button type="button" data-href="{{ Route::has('admin.jadwal.index') ? route('admin.jadwal.index') : '#' }}" class="menu-side">
            <b>Jadwal Rute</b><small>Atur urutan dan kirim notifikasi WhatsApp.</small>
        </button>
        <button type="button" data-href="{{ Route::has('admin.pengalihan.index') ? route('admin.pengalihan.index') : '#' }}" class="menu-side">
            <b>Realisasi &amp; Pengalihan</b><small>Catat realisasi dan alihkan sisa kuota dengan pemeriksaan batas.</small>
        </button>
        <button type="button" data-href="{{ Route::has('kpi.index') ? route('kpi.index') : '#' }}" class="menu-side">
            <b>Kinerja &amp; Prediksi</b><small>Pantau kinerja dan indeks pangkalan.</small>
        </button>
    </div>
    @if(($jumlahPangkalan ?? 0) > 0)
        <p class="note">Saat ini terdapat {{ number_format($jumlahPangkalan, 0, ',', '.') }} pangkalan aktif di {{ $jumlahArea }} area. Kelola datanya melalui menu Data Master.</p>
    @else
        <p class="note">Belum ada data pangkalan. Tambahkan melalui menu Data Master.</p>
    @endif
@endsection
