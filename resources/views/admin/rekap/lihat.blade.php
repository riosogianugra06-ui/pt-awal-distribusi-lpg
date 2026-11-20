@extends('layouts.app')

@section('judul', 'Rekap Bulanan')

@section('content')
    @php
        $angka = static fn (int $nilai): string => number_format($nilai, 0, ',', '.');
        $persen = static fn (?float $nilai): string => $nilai === null ? '—' : number_format($nilai, 1, ',', '.').'%';
        $namaBulan = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $bulan)
            ->locale('id')
            ->translatedFormat('F Y');
    @endphp

    <div class="row" style="align-items:center;margin-bottom:12px">
        <a class="btn sec sm" href="{{ route('admin.rekap.index') }}">&lsaquo; Semua bulan</a>
        <h2 style="margin:0;color:var(--navy)">{{ $namaBulan }}</h2>
        @if ($berjalan)
            <span class="pill warn">Berjalan</span>
        @else
            <span class="pill ok">Selesai</span>
        @endif
        <a class="btn sm" style="margin-left:auto" href="{{ route('admin.rekap.unduh', ['bulan' => $bulan]) }}">&#11015; Unduh CSV</a>
    </div>

    @if ($berjalan)
        <p class="mute" style="margin-top:0">Bulan ini masih berjalan &mdash; angkanya bisa berubah sampai akhir bulan.</p>
    @endif

    <div class="tw">
        <table>
            <thead>
            <tr>
                <th>Pangkalan</th>
                <th class="c">Indeks</th>
                <th class="c">Hari kirim</th>
                <th class="r">Kuota</th>
                <th class="r">Terkirim</th>
                <th class="r">Tidak diambil</th>
                <th class="r">Dialihkan keluar</th>
                <th class="r">Pengalihan masuk</th>
                <th class="r">Rasio ambil</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($pangkalan as $item)
                <tr>
                    <td class="kpi-pangkalan">
                        <b>{{ $item['kode_pangkalan'] }}</b>
                        <small>{{ $item['nama_pangkalan'] }} &middot; {{ $item['area'] }}</small>
                    </td>
                    <td class="c">
                        @if ($item['indeks_bulan'] === null)
                            <span class="mute">&mdash;</span>
                        @else
                            {{ number_format((float) $item['indeks_bulan'], 6, ',', '.') }}
                        @endif
                    </td>
                    <td class="c">{{ $item['hari_kirim'] }}</td>
                    <td class="r">{{ $angka($item['total_kuota']) }}</td>
                    <td class="r">{{ $angka($item['total_terkirim']) }}</td>
                    <td class="r">{{ $angka($item['total_sisa']) }}</td>
                    <td class="r">{{ $angka($item['pengalihan_keluar']) }}</td>
                    <td class="r">{{ $angka($item['pengalihan_masuk']) }}</td>
                    <td class="r">{{ $persen($item['rasio_ambil_persen']) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="9" class="mute">Belum ada data pada bulan ini.</td>
                </tr>
            @endforelse
            </tbody>
            @if ($pangkalan->total() > 0)
                <tfoot>
                <tr class="baris-total">
                    <td><b>Total {{ $angka($pangkalan->total()) }} pangkalan</b></td>
                    <td class="c mute">&mdash;</td>
                    <td class="c mute">&mdash;</td>
                    <td class="r">{{ $angka($total['total_kuota']) }}</td>
                    <td class="r">{{ $angka($total['total_terkirim']) }}</td>
                    <td class="r">{{ $angka($total['total_sisa']) }}</td>
                    <td class="r">{{ $angka($total['pengalihan_keluar']) }}</td>
                    <td class="r">{{ $angka($total['pengalihan_masuk']) }}</td>
                    <td class="r">{{ $persen($total['rasio_ambil_persen']) }}</td>
                </tr>
                </tfoot>
            @endif
        </table>
    </div>

    @if ($pangkalan->hasPages())
        <div class="row" style="margin-top:10px;margin-bottom:0;align-items:center">
            @if ($pangkalan->onFirstPage())
                <button type="button" class="btn sec sm" disabled>&lsaquo; Sebelumnya</button>
            @else
                <a class="btn sec sm" href="{{ $pangkalan->previousPageUrl() }}">&lsaquo; Sebelumnya</a>
            @endif

            <span class="mute">
                Halaman {{ $pangkalan->currentPage() }} dari {{ $pangkalan->lastPage() }}
                &middot; {{ $angka($pangkalan->total()) }} pangkalan
            </span>

            @if ($pangkalan->hasMorePages())
                <a class="btn sec sm" href="{{ $pangkalan->nextPageUrl() }}">Berikutnya &rsaquo;</a>
            @else
                <button type="button" class="btn sec sm" disabled>Berikutnya &rsaquo;</button>
            @endif
        </div>
    @endif
@endsection
