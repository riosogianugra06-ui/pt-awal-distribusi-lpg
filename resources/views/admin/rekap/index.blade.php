@extends('layouts.app')

@section('judul', 'Rekap Bulanan')

@section('content')
    @php
        $angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');
        $namaBulan = static fn (string $bulan): string => \Illuminate\Support\Carbon::createFromFormat('!Y-m', $bulan)
            ->locale('id')
            ->translatedFormat('F Y');
    @endphp

    <p class="mute" style="margin-top:0;margin-bottom:16px">
        Pilih bulan lalu lihat atau unduh. Angka rekap sama dengan Penilaian Kinerja Pangkalan.
    </p>

    @if ($errors->any())
        <div class="box bad" role="alert">
            <div>Bulan belum valid.</div>
            <small>{{ $errors->first() }}</small>
        </div>
    @endif

    <div class="card">
        <h2 style="margin:0;color:var(--navy)">Rekap per bulan</h2>
        <p class="mute" style="margin-top:4px;margin-bottom:12px">
            Bulan berjalan masih berjalan &mdash; angkanya bisa berubah sampai akhir bulan.
        </p>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Bulan</th>
                    <th class="c">Dok SA</th>
                    <th class="r">Total SA</th>
                    <th class="r">Total kuota</th>
                    <th class="r">Terkirim</th>
                    <th class="r">Dialihkan</th>
                    <th class="r">Rasio ambil</th>
                    <th class="c">Status</th>
                    <th class="c">Aksi</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($daftarBulan as $item)
                    <tr>
                        <td>
                            <b @class(['mute' => ! $item['ada_data']])>{{ $namaBulan($item['bulan']) }}</b>
                        </td>
                        <td class="c">{{ $item['dok_sa'] }}</td>
                        @if ($item['ada_data'])
                            <td class="r">{{ $angka($item['total_sa']) }}</td>
                            <td class="r">{{ $angka($item['total_kuota']) }}</td>
                            <td class="r">{{ $angka($item['terkirim']) }}</td>
                            <td class="r">{{ $angka($item['dialihkan']) }}</td>
                            <td class="r">
                                @if ($item['rasio_ambil_persen'] === null)
                                    <span class="mute">&mdash;</span>
                                @else
                                    {{ number_format($item['rasio_ambil_persen'], 1, ',', '.') }}%
                                @endif
                            </td>
                        @else
                            @for ($i = 0; $i < 5; $i++)
                                <td class="r mute">&mdash;</td>
                            @endfor
                        @endif
                        <td class="c">
                            @if ($item['berjalan'])
                                <span class="pill warn">Berjalan</span>
                            @else
                                <span class="pill ok">Selesai</span>
                            @endif
                        </td>
                        <td class="c">
                            @if ($item['ada_data'])
                                <a class="btn sec sm" href="{{ route('admin.rekap.lihat', ['bulan' => $item['bulan']]) }}">Lihat</a>
                                <a class="btn sm" href="{{ route('admin.rekap.unduh', ['bulan' => $item['bulan']]) }}"
                                   title="Unduh rekap {{ $namaBulan($item['bulan']) }} (CSV)">&#11015; CSV</a>
                            @else
                                <span class="mute">Belum ada data</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <p class="mute" style="margin-bottom:0;margin-top:10px;font-size:13px">
            Berkas CSV memakai pemisah titik koma dan berisi kolom kode pangkalan, nama, area,
            indeks bulan, hari kirim, kuota, realisasi, sisa, pengalihan, dan rasio ambil.
        </p>
    </div>
@endsection
