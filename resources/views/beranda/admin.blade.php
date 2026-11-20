@extends('layouts.app')

@section('judul', 'Ringkasan Hari Ini')

@section('content')
    @php
        $hari = $ringkasan['tanggal']->copy()->locale('id');
        $angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');
        $bulan = $ringkasan['bulan_ini'];
    @endphp

    <div class="ringkasan-atas">
        <p class="mute">
            Ikuti langkah dari kiri ke kanan. Langkah yang perlu dikerjakan sekarang diberi bingkai tebal.
        </p>
        <div class="ringkasan-tanggal">
            <b>{{ $hari->translatedFormat('l, j F Y') }}</b>
            @if ($ringkasan['hari_kirim'])
                <span>SA hari ini: {{ $angka($ringkasan['sa_hari_ini']) }} tabung &middot; {{ $angka($ringkasan['jumlah_pangkalan']) }} pangkalan</span>
            @else
                <span>Hari ini tidak ada SA (bukan hari kirim).</span>
            @endif
        </div>
    </div>

    <div class="ringkasan-langkah">
        @foreach ($ringkasan['langkah'] as $langkah)
            <a href="{{ $langkah['url'] }}" class="ringkasan-kartu {{ $langkah['status'] }}"
               @if ($langkah['status'] === 'sekarang') aria-current="step" @endif>
                <span class="ringkasan-nomor">
                    @if ($langkah['status'] === 'selesai')
                        <svg viewBox="0 0 16 16" width="12" height="12" aria-hidden="true"><path d="M3 8.5l3 3 7-7" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        <span class="sr">Langkah {{ $langkah['nomor'] }} selesai</span>
                    @else
                        {{ $langkah['nomor'] }}
                    @endif
                </span>
                <b class="ringkasan-judul">{{ $langkah['judul'] }}</b>
                <small class="ringkasan-ket">{{ $langkah['keterangan'] }}</small>
                <span class="ringkasan-angka">{{ $langkah['angka'] }} <small>{{ $langkah['satuan'] }}</small></span>
                @if ($langkah['pill'] !== null)
                    <span class="pill {{ $langkah['pill']['kelas'] }}">{{ $langkah['pill']['teks'] }}</span>
                @endif
                @if ($langkah['status'] === 'sekarang')
                    <span class="btn sm ringkasan-aksi">Lanjutkan &rarr;</span>
                @elseif ($langkah['status'] === 'info')
                    <span class="btn sec sm ringkasan-aksi">Buka</span>
                @endif
            </a>
        @endforeach
    </div>

    <div class="ringkasan-bawah">
        <div class="card">
            <h2 class="ringkasan-h2">Perlu perhatian</h2>
            <p class="mute ringkasan-sub">Hal yang perlu ditindaklanjuti dari hari ini dan 7 hari terakhir.</p>

            @forelse ($ringkasan['perhatian'] as $item)
                <div class="ringkasan-perhatian">
                    <span class="ringkasan-titik {{ $item['warna'] }}" aria-hidden="true"></span>
                    <div>
                        <b>{{ $item['judul'] }}</b>
                        <small>{{ $item['keterangan'] }}</small>
                    </div>
                    <a href="{{ $item['url'] }}">{{ $item['tautan'] }}</a>
                </div>
            @empty
                <p class="ok" style="margin:6px 0 0">Tidak ada yang perlu perhatian.</p>
            @endforelse
        </div>

        <div class="card">
            <h2 class="ringkasan-h2">Bulan ini ({{ $hari->translatedFormat('F Y') }})</h2>
            <p class="mute ringkasan-sub">Angka sama dengan Kinerja Pangkalan dan Rekap Bulanan.</p>

            @if ($bulan !== null && $bulan['ada_data'])
                <div class="ringkasan-mini">
                    <div><span>Total SA</span><b>{{ $angka($bulan['total_sa']) }}</b></div>
                    <div><span>Terkirim</span><b>{{ $angka($bulan['terkirim']) }}</b></div>
                    <div>
                        <span>Rasio ambil</span>
                        <b>{{ $bulan['rasio_ambil_persen'] === null ? '—' : number_format($bulan['rasio_ambil_persen'], 1, ',', '.').'%' }}</b>
                    </div>
                    <div><span>Dialihkan</span><b>{{ $angka($bulan['dialihkan']) }}</b></div>
                </div>
            @else
                <p class="mute" style="margin:6px 0 0">Belum ada data bulan ini.</p>
            @endif
        </div>
    </div>

    @if ($jumlahPangkalanAktif > 0)
        <p class="note">Saat ini terdapat {{ $angka($jumlahPangkalanAktif) }} pangkalan aktif di {{ $jumlahArea }} area. Kelola datanya melalui menu Data Master.</p>
    @else
        <p class="note">Belum ada data pangkalan. Tambahkan melalui menu Data Master.</p>
    @endif
@endsection
