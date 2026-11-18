@extends('layouts.app')

@section('judul', 'Jadwal Hari Ini')
@section('tanpa_judul', '1')

@section('content')
    <div class="phonewrap">
        <div class="phone">
            <div class="ph">{{ __('Jadwal Hari Ini') }}</div>

            @if ($armada)
                <div class="pb">
                    <b>{{ $armada->nama_armada }} · {{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d M Y') }}</b>
                    <div style="height:10px"></div>
                </div>
            @else
                <div class="pb" style="color:var(--mute);">
                    <b>Belum ada armada</b><br>
                    <span class="mute">Hubungi admin untuk mengarmadakan.</span>
                </div>
            @endif

            @if ($rute->isNotEmpty())
                {{-- Judul h2 dihapus karena sudah ada header navy .ph di atas --}}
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
                        <div style="margin-top:6px;">
                            <b>Kuota: {{ number_format($kuota, 0, ',', '.') }} tabung</b>
                        </div>
                        @if ($realisasi)
                            <div class="ok" style="margin-top:6px">
                                Sudah dikonfirmasi ({{ number_format($realisasi->tabung_terkirim, 0, ',', '.') }} tabung)
                            </div>
                        @else
                            <a class="btn big" href="{{ route('supir.jadwal.show', $jadwal) }}" style="width:100%;margin-top:6px;min-height:44px;display:flex;align-items:center;justify-content:center;text-decoration:none">Konfirmasi</a>
                        @endif
                    </div>
                @endforeach
            @else
                <p class="mute" style="margin-top:20px;">Belum ada jadwal rute untuk hari ini.</p>
            @endif

            <div class="big" style="margin-top:20px;">
                <p class="note">
                    Rute dan kuota hanya milik supir yang masuk.
                </p>
            </div>
        </div>
    </div>
@endsection