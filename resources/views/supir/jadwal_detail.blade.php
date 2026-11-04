@extends('layouts.app')

@section('judul', 'Detail Kunjungan')
@section('tanpa_judul', '1')

@section('content')
    <div class="phonewrap">
        <div class="phone">
            <div class="ph">{{ __('Detail Kunjungan') }}</div>

            @if ($jadwal)
                @php($pangkalan = $jadwal->kuotaHarian?->pangkalan)
                <div class="pb">
                    <b style="font-size:17px">{{ $jadwal->urutan_kunjungan }}. {{ $pangkalan?->kode_pangkalan }}</b><br>
                    {{-- Menyembunyikan nama pangkalan jika kosong --}}
                    @if ($pangkalan?->nama_pangkalan)
                        <span>{{ $pangkalan?->nama_pangkalan }}</span><br>
                    @endif
                    {{-- Menyembunyikan alamat jika kosong --}}
                    @if ($pangkalan?->alamat)
                        <span class="mute">{{ $pangkalan->alamat }}</span>
                    @endif
                </div>
                <div class="pb">
                    <b>Kuota terjadwal: {{ number_format($jadwal->kuotaHarian?->kuota_tabung ?? 0, 0, ',', '.') }} tabung</b>
                </div>
                <div class="pb" style="margin-top:12px;">
                    {{-- Tombol Konfirmasi non-aktif hingga Prompt 3.2 --}}
                    <button class="btn big" style="width:100%;min-height:44px" disabled>
                        {{ __('Konfirmasi') }}
                    </button>
                    <p class="note">Form konfirmasi realisasi tersedia pada tahap berikutnya.</p>
                    <a class="btn sec big" href="{{ route('supir.jadwal') }}"
                       style="width:100%;min-height:44px;display:flex;align-items:center;justify-content:center;text-decoration:none;margin-top:8px">
                        {{ __('Kembali') }}
                    </a>
                </div>
            @else
                <p class="mute">Data tidak ditemukan.</p>
            @endif
        </div>
    </div>
@endsection