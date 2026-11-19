@extends('layouts.app')

@section('judul', 'Rekap Bulanan')

@section('content')
    @php
        $namaBulan = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $bulan)
            ->locale('id')
            ->translatedFormat('F Y');
    @endphp

    <h1>Rekap Bulanan</h1>
    <p class="mute" style="margin-top:0;margin-bottom:16px">
        Unduh rekap realisasi per pangkalan dalam satu bulan. Angka rekap mengikuti
        perhitungan Penilaian Kinerja Pangkalan.
    </p>

    @if ($errors->any())
        <div class="box bad" role="alert">
            <div>Bulan belum valid.</div>
            <small>{{ $errors->first() }}</small>
        </div>
    @endif

    <div class="card" style="margin-bottom:16px">
        <form method="GET" action="{{ route('admin.rekap.index') }}" class="row" style="margin-bottom:0">
            <label class="f">Bulan
                <input type="month" name="bulan" value="{{ $bulan }}" max="{{ now()->format('Y-m') }}">
            </label>

            <button type="submit" class="btn sec">Tampilkan</button>

            <a class="btn" href="{{ route('admin.rekap.unduh', ['bulan' => $bulan]) }}">
                Unduh Rekap
            </a>

            <span class="mute" style="margin-left:auto;align-self:center">{{ $namaBulan }}</span>
        </form>
    </div>

    <div class="cards">
        <div class="stat">
            <span>Jumlah pangkalan</span>
            <b>{{ number_format($jumlahPangkalan, 0, ',', '.') }}</b>
        </div>
        <div class="stat">
            <span>Total kuota</span>
            <b>{{ number_format($ringkasan['kuota_terjadwal'], 0, ',', '.') }}</b>
        </div>
        <div class="stat">
            <span>Total terkirim</span>
            <b>{{ number_format($ringkasan['terkirim'], 0, ',', '.') }}</b>
        </div>
    </div>

    <div class="card">
        <h2 style="margin-top:0;color:var(--navy)">Pratinjau {{ $namaBulan }}</h2>
        <p class="mute" style="margin-bottom:0">
            Berkas CSV memakai pemisah titik koma, berisi kolom kode pangkalan, nama, area,
            indeks bulan, hari kirim, kuota, realisasi, sisa, pengalihan, dan rasio ambil.
        </p>
    </div>
@endsection
