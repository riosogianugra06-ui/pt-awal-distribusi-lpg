@extends('layouts.app')

@section('judul', 'Detail Kunjungan')
@section('tanpa_judul', '1')
@section('kelas_halaman', 'halaman-supir')

@section('content')
    <div class="phonewrap phonewrap-supir">
        <div class="phone phone-supir phone-supir-detail">
            <div class="ph">{{ __('Detail Kunjungan') }}</div>

            @if ($jadwal)
                @php
                    $pangkalan = $jadwal->kuotaHarian?->pangkalan;
                    $kuota = (int) ($jadwal->kuotaHarian?->kuota_tabung ?? 0);
                    $realisasi = $jadwal->realisasi;
                @endphp

                <div class="detail-isi">
                    <section class="detail-info" aria-label="Informasi kunjungan">
                        <div class="pb">
                            <b class="judul-pangkalan">{{ $jadwal->urutan_kunjungan }}. {{ $pangkalan?->kode_pangkalan }}</b>
                            @if ($pangkalan?->nama_pangkalan)
                                <div>{{ $pangkalan->nama_pangkalan }}</div>
                            @endif
                            @if ($pangkalan?->alamat)
                                <div class="mute">{{ $pangkalan->alamat }}</div>
                            @endif
                        </div>
                        <div class="pb">
                            <b>Kuota terjadwal: {{ number_format($kuota, 0, ',', '.') }} tabung</b>
                        </div>
                    </section>

                    <section class="detail-aksi" aria-label="Konfirmasi realisasi">
                        @if (session('status'))
                            <div class="pb" style="padding-top:0">
                                <div class="box ok" role="status" style="margin:0">
                                    <div>{{ session('status') }}</div>
                                </div>
                            </div>
                        @endif

                        @if ($realisasi)
                            <div class="pb">
                                <div class="box ok" role="status" style="margin:0 0 12px">
                                    <div>Sudah dikonfirmasi</div>
                                    <small>Realisasi tidak dapat diubah oleh supir. Koreksi dilakukan Admin.</small>
                                </div>
                                <b>Tabung terkirim: {{ number_format($realisasi->tabung_terkirim, 0, ',', '.') }} tabung</b><br>
                                <span class="mute">Sisa kuota: {{ number_format($realisasi->sisa_kuota, 0, ',', '.') }} tabung</span>
                            </div>
                        @else
                            <form id="form-konfirmasi-realisasi" method="POST"
                                action="{{ route('supir.konfirmasi.store', $jadwal) }}"
                                data-kuota="{{ $kuota }}">
                                @csrf

                                <div class="pb">
                                    <label class="chk">
                                        <input type="checkbox" id="ttd_surat_jalan" name="ttd_surat_jalan"
                                            value="1" required @checked(old('ttd_surat_jalan'))>
                                        <span>Tanda tangan surat jalan sudah ada</span>
                                    </label>

                                    <label class="f" for="tabung_terkirim">Tabung terkirim
                                        <input type="number" id="tabung_terkirim" name="terkirim"
                                            inputmode="numeric" min="0" max="{{ $kuota }}"
                                            value="{{ old('terkirim') }}" placeholder="0">
                                    </label>

                                    @error('ttd_surat_jalan')
                                        <div class="err" role="alert" style="margin-top:8px">{{ $message }}</div>
                                    @enderror
                                    @error('terkirim')
                                        <div class="err" role="alert" style="margin-top:8px">{{ $message }}</div>
                                    @enderror

                                    <div class="box warn" style="margin:12px 0 6px">
                                        <div>Sisa kuota: <span id="sisa-kuota">-</span> tabung</div>
                                        <small>Dihitung otomatis oleh sistem</small>
                                    </div>
                                    <p class="note" id="pesan-nilai" hidden></p>

                                    <button type="submit" class="btn big btn-blok" id="kirim-realisasi" disabled>
                                        Kirim Realisasi
                                    </button>
                                    <a class="btn sec big btn-blok btn-blok-garis" href="{{ route('supir.jadwal') }}">
                                        Kembali
                                    </a>
                                </div>
                            </form>
                        @endif

                        @if ($realisasi)
                            <div class="pb" style="padding-top:0">
                                <a class="btn sec big btn-blok" href="{{ route('supir.jadwal') }}">
                                    Kembali
                                </a>
                            </div>
                        @endif
                    </section>
                </div>
            @else
                <p class="mute pesan-kosong">Data tidak ditemukan.</p>
            @endif
        </div>
    </div>
@endsection

@section('skrip')
    <script src="{{ asset('js/konfirmasi.js') }}"></script>
@endsection
