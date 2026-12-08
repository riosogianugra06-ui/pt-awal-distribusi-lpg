@extends('layouts.app')

@section('judul', 'Jadwal Hari Ini')
@section('tanpa_judul', '1')
@section('kelas_halaman', 'halaman-supir')

@section('content')
    <div class="phonewrap phonewrap-supir">
        <div class="phone phone-supir">
            <div class="ph">{{ __('Jadwal Hari Ini') }}</div>

            @if ($armada)
                <div class="pb info-armada">
                    <b>{{ $armada->nama_armada }} · {{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d M Y') }}</b>
                </div>
            @else
                <div class="pb info-armada" style="color:var(--mute);">
                    <b>Belum ada armada</b><br>
                    <span class="mute">Hubungi admin untuk mengarmadakan.</span>
                </div>
            @endif

            @if ($rute->isNotEmpty())
                <div class="daftar-kunjungan">
                    @foreach ($rute as $index => $jadwal)
                        @php
                            $kuota = $jadwal->kuotaHarian?->kuota_tabung ?? 0;
                            $status = $jadwal->kuotaHarian?->status_batas ?? 'aman';
                            $alamat = $jadwal->kuotaHarian?->pangkalan?->alamat;
                            $realisasi = $jadwal->realisasi;
                        @endphp
                        <div class="item">
                            <b>{{ $jadwal->urutan_kunjungan }}. {{ $jadwal->kuotaHarian?->pangkalan?->kode_pangkalan }}</b>
                            <div>{{ $jadwal->kuotaHarian?->pangkalan?->nama_pangkalan ?? '' }}</div>
                            @if ($alamat)
                                <div class="mute">{{ $alamat }}</div>
                            @endif
                            <div class="item-kuota">
                                <b>Kuota: {{ number_format($kuota, 0, ',', '.') }} tabung</b>
                            </div>
                            @if ($realisasi)
                                <div class="ok item-status">
                                    Sudah dikonfirmasi ({{ number_format($realisasi->tabung_terkirim, 0, ',', '.') }} tabung)
                                </div>
                            @else
                                <a class="btn big btn-blok" href="{{ route('supir.jadwal.show', $jadwal) }}">Konfirmasi</a>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <p class="mute pesan-kosong">Belum ada jadwal rute untuk hari ini.</p>
            @endif
        </div>
    </div>
@endsection
