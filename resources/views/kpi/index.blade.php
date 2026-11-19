@extends('layouts.app')

@section('judul', 'KPI Dashboard')

@section('content')
    @php
        $parameterDasar = [
            'dari' => $dari->toDateString(),
            'sampai' => $sampai->toDateString(),
        ];
        if ($area !== null) {
            $parameterDasar['area'] = $area;
        }
        if ($cari !== null) {
            $parameterDasar['q'] = $cari;
        }

        $urlHalaman = static fn (int $halaman): string => route('kpi.index', array_merge($parameterDasar, [
            'page' => $halaman,
        ]));

        $nilaiMaksGrafik = max(1, (int) $per_area->max(static fn (array $baris): int => $baris['terkirim']));
        $jumlahBatang = max(1, $per_area->count());
        $lebarGrafik = 300;
        $ruangBatang = $lebarGrafik - 30;
        $jarakBatang = $ruangBatang / $jumlahBatang;
        $lebarBatang = min(42, max(12, $jarakBatang * 0.68));
    @endphp

    @if ($errors->any())
        <div class="box bad" role="alert">
            <div>Filter belum valid.</div>
            <small>{{ $errors->first() }}</small>
        </div>
    @endif

    <form method="GET" action="{{ route('kpi.index') }}" class="row" role="search">
        <label class="f">Dari tanggal
            <input type="date" name="dari" value="{{ $dari->toDateString() }}">
        </label>

        <label class="f">Sampai tanggal
            <input type="date" name="sampai" value="{{ $sampai->toDateString() }}">
        </label>

        <label class="f">Area
            <select name="area">
                <option value="">Semua area</option>
                @foreach ($daftar_area as $pilihanArea)
                    <option value="{{ $pilihanArea }}" @selected($area === $pilihanArea)>{{ $pilihanArea }}</option>
                @endforeach
            </select>
        </label>

        <button type="submit" class="btn">Tampilkan</button>
    </form>

    <div class="cards">
        <div class="stat">
            <span>Kuota terjadwal</span>
            <b>{{ number_format($ringkasan['kuota_terjadwal'], 0, ',', '.') }}</b>
        </div>
        <div class="stat">
            <span>Realisasi</span>
            <b>{{ number_format($ringkasan['terkirim'], 0, ',', '.') }}</b>
        </div>
        <div class="stat">
            <span>Sisa kuota</span>
            <b>{{ number_format($ringkasan['sisa'], 0, ',', '.') }}</b>
        </div>
        <div class="stat">
            <span>Pengalihan</span>
            <b>{{ number_format($ringkasan['pengalihan_jumlah'], 0, ',', '.') }} kali</b>
            <small class="mute">{{ number_format($ringkasan['pengalihan_total'], 0, ',', '.') }} tabung</small>
        </div>
    </div>

    <div class="grid2">
        <div class="card">
            <b style="color:var(--navy)">Realisasi per area (tabung)</b>

            @if ($per_area->isEmpty())
                <p class="mute" style="margin-bottom:0">Belum ada area pangkalan.</p>
            @else
                <svg viewBox="0 0 300 220" width="100%" role="img"
                    aria-label="Diagram batang realisasi per area">
                    <line x1="24" y1="190" x2="290" y2="190" stroke="#8a97a8"></line>
                    @foreach ($per_area as $indeks => $baris)
                        @php
                            $tinggi = $nilaiMaksGrafik > 0
                                ? 150 * $baris['terkirim'] / $nilaiMaksGrafik
                                : 0;
                            $x = 24 + ($indeks * $jarakBatang) + (($jarakBatang - $lebarBatang) / 2);
                            $terpilih = $area === null || $area === $baris['area'];
                        @endphp
                        <rect x="{{ number_format($x, 2, '.', '') }}"
                            y="{{ number_format(190 - $tinggi, 2, '.', '') }}"
                            width="{{ number_format($lebarBatang, 2, '.', '') }}"
                            height="{{ number_format($tinggi, 2, '.', '') }}"
                            fill="{{ $terpilih ? '#5885be' : '#c9d6e6' }}"
                            stroke="#17375e"></rect>
                        <text x="{{ number_format($x + ($lebarBatang / 2), 2, '.', '') }}"
                            y="{{ number_format(182 - $tinggi, 2, '.', '') }}"
                            font-size="12" text-anchor="middle">{{ number_format($baris['terkirim'], 0, ',', '.') }}</text>
                        <text x="{{ number_format($x + ($lebarBatang / 2), 2, '.', '') }}"
                            y="208" font-size="12" text-anchor="middle">{{ $baris['area'] }}</text>
                    @endforeach
                </svg>
            @endif
        </div>

        <div class="card">
            <b style="color:var(--navy)">Tingkat pengambilan per pangkalan ({{ $hariRasio }} hari)</b>

            <form method="GET" action="{{ route('kpi.index') }}" class="row" role="search"
                style="margin-top:10px;margin-bottom:8px">
                <input type="hidden" name="dari" value="{{ $dari->toDateString() }}">
                <input type="hidden" name="sampai" value="{{ $sampai->toDateString() }}">
                @if ($area !== null)
                    <input type="hidden" name="area" value="{{ $area }}">
                @endif

                <label class="f" style="flex:1;min-width:150px">Cari pangkalan
                    <input type="text" name="q" value="{{ $cari }}" placeholder="Kode atau nama"
                        autocomplete="off">
                </label>
                <button type="submit" class="btn sec sm">Cari</button>
                @if ($cari !== null)
                    <a class="btn sec sm" href="{{ route('kpi.index', $parameterDasar) }}">Bersihkan</a>
                @endif
            </form>

            <div class="tw">
                <table>
                    <thead>
                    <tr>
                        <th>Pangkalan</th>
                        <th class="c">Realisasi</th>
                        <th class="c">Rasio ambil</th>
                        <th class="c">Hari penuh</th>
                        <th class="c">Indeks saat ini</th>
                        <th class="c">Indeks saran</th>
                        <th class="c">Batas</th>
                        @if ($isAdmin)
                            <th class="c">Aksi</th>
                        @endif
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($pangkalan as $item)
                        <tr>
                            <td>
                                <b>{{ $item['kode_pangkalan'] }}</b>
                                <br><small class="mute">{{ $item['nama_pangkalan'] }}</small>
                            </td>
                            <td class="c">{{ number_format($item['realisasi'], 0, ',', '.') }}</td>
                            <td class="c">
                                @if ($item['rasio_ambil'] === null)
                                    <span class="mute">&mdash;</span>
                                @else
                                    {{ number_format($item['rasio_ambil'], 1, ',', '.') }}%
                                @endif
                            </td>
                            <td class="c">{{ $item['teks_hari_penuh'] }}</td>
                            <td class="c">
                                @if ($item['indeks'] === null)
                                    <span class="warn">kosong</span>
                                @else
                                    {{ number_format($item['indeks'], 6, ',', '.') }}
                                @endif
                            </td>
                            <td class="c">
                                @if ($item['indeks_saran'] === null)
                                    <span class="mute">&mdash;</span>
                                @else
                                    {{ number_format($item['indeks_saran'], 6, ',', '.') }}
                                @endif
                            </td>
                            <td class="c">
                                <span class="pill {{ $item['status'] === 'Lewat' ? 'warn' : 'ok' }}">
                                    {{ $item['status'] }}
                                </span>
                            </td>
                            @if ($isAdmin)
                                <td class="c">
                                    @if ($item['indeks_saran'] !== null)
                                        <a class="btn sec sm"
                                            href="{{ route('admin.pangkalan.index', [
                                                'tab' => 'pangkalan',
                                                'ubah' => $item['id_pangkalan'],
                                                'indeks' => number_format($item['indeks_saran'], 6, ',', ''),
                                            ]) }}">
                                            Pakai indeks saran
                                        </a>
                                    @else
                                        <span class="mute">&mdash;</span>
                                    @endif
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ $isAdmin ? 8 : 7 }}" class="mute">
                                Tidak ada pangkalan yang cocok dengan filter.
                            </td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            @if ($pangkalan->hasPages())
                <div class="row" style="margin-top:10px;margin-bottom:0;align-items:center">
                    @if ($pangkalan->onFirstPage())
                        <button type="button" class="btn sec sm" disabled>&lsaquo; Sebelumnya</button>
                    @else
                        <a class="btn sec sm" href="{{ $urlHalaman($pangkalan->currentPage() - 1) }}">&lsaquo; Sebelumnya</a>
                    @endif

                    <span class="mute">
                        Halaman {{ $pangkalan->currentPage() }} dari {{ $pangkalan->lastPage() }}
                        &middot; {{ number_format($pangkalan->total(), 0, ',', '.') }} pangkalan
                    </span>

                    @if ($pangkalan->hasMorePages())
                        <a class="btn sec sm" href="{{ $urlHalaman($pangkalan->currentPage() + 1) }}">Berikutnya &rsaquo;</a>
                    @else
                        <button type="button" class="btn sec sm" disabled>Berikutnya &rsaquo;</button>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <p class="note">
        Rasio ambil = realisasi &divide; kuota pada {{ $hariRasio }} hari terakhir. Hari penuh = hari kirim dengan sisa kuota nol.
        Indeks saran = realisasi pangkalan &divide; total realisasi semua pangkalan ({{ $bulanIndeks }} bulan terakhir), ditampilkan
        berdampingan dengan indeks data master. Status &ldquo;Lewat&rdquo; = ada hari dengan (terkirim + pengalihan
        masuk) &gt; {{ number_format($batasHarian, 0, ',', '.') }} tabung atau bulan &gt; {{ number_format($batasBulanan, 0, ',', '.') }} tabung. Sumber: realisasi berstatus dikonfirmasi/dikoreksi.
        Hanya data, bukan skor atau peringkat otomatis.
    </p>
@endsection
