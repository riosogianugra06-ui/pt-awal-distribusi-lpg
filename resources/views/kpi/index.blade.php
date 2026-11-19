@extends('layouts.app')

@section('judul', 'Penilaian Kinerja Pangkalan')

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
        if ($urut !== 'kode') {
            $parameterDasar['urut'] = $urut;
        }
        if ($batas !== 'semua') {
            $parameterDasar['batas'] = $batas;
        }

        $urlHalaman = static fn (int $halaman): string => route('kpi.index', array_merge($parameterDasar, [
            'page' => $halaman,
        ]));

        $periodeTeks = $dari->format('Y-m') === $sampai->format('Y-m')
            ? 'Periode: '.$dari->day.'–'.$sampai->translatedFormat('j F Y')
            : 'Periode: '.$dari->translatedFormat('j F Y').' – '.$sampai->translatedFormat('j F Y');

        $rasioKeseluruhan = $ringkasan['kuota_terjadwal'] > 0
            ? round(($ringkasan['terkirim'] / $ringkasan['kuota_terjadwal']) * 100, 1)
            : null;

        $totalRealisasiArea = (int) $per_area->sum(static fn (array $baris): int => $baris['terkirim']);
        $maksRealisasiArea = max(1, (int) $per_area->max(static fn (array $baris): int => $baris['terkirim']));
    @endphp

    <p class="mute" style="margin-top:0;margin-bottom:16px">
        Pemantauan distribusi dan pengambilan kuota setiap pangkalan. Hanya data, tanpa skor atau peringkat otomatis.
    </p>

    @if ($errors->any())
        <div class="box bad" role="alert">
            <div>Filter belum valid.</div>
            <small>{{ $errors->first() }}</small>
        </div>
    @endif

    <div class="card" style="margin-bottom:16px">
        <form method="GET" action="{{ route('kpi.index') }}" class="row" role="search" style="margin-bottom:0">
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

            @if ($cari !== null)
                <input type="hidden" name="q" value="{{ $cari }}">
            @endif
            @if ($urut !== 'kode')
                <input type="hidden" name="urut" value="{{ $urut }}">
            @endif
            @if ($batas !== 'semua')
                <input type="hidden" name="batas" value="{{ $batas }}">
            @endif

            <button type="submit" class="btn">Tampilkan</button>

            <span class="mute" style="margin-left:auto;align-self:center">{{ $periodeTeks }}</span>
        </form>
    </div>

    <div class="cards kpi-ringkas">
        <div class="stat">
            <span>Kuota terjadwal</span>
            <b>{{ number_format($ringkasan['kuota_terjadwal'], 0, ',', '.') }}</b>
            <small class="mute">Tabung yang memiliki jadwal pada periode</small>
        </div>
        <div class="stat">
            <span>Realisasi</span>
            <b>{{ number_format($ringkasan['terkirim'], 0, ',', '.') }}</b>
            <small class="mute">Tabung terkirim dan dikonfirmasi</small>
        </div>
        <div class="stat">
            <span>Rasio ambil keseluruhan</span>
            <b>
                @if ($rasioKeseluruhan === null)
                    &mdash;
                @else
                    {{ number_format($rasioKeseluruhan, 1, ',', '.') }}%
                @endif
            </b>
            <small class="mute">Realisasi &divide; kuota terjadwal</small>
        </div>
        <div class="stat">
            <span>Sisa kuota</span>
            <b>{{ number_format($ringkasan['sisa'], 0, ',', '.') }}</b>
            <small class="mute">Tabung yang belum terkirim</small>
        </div>
        <div class="stat">
            <span>Pengalihan</span>
            <b>{{ number_format($ringkasan['pengalihan_jumlah'], 0, ',', '.') }} kali</b>
            <small class="mute">{{ number_format($ringkasan['pengalihan_total'], 0, ',', '.') }} tabung dialihkan</small>
        </div>
    </div>

    <div class="card" style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:12px">
            <b style="color:var(--navy)">Realisasi per area</b>
            <small class="mute">{{ $periodeTeks }}</small>
        </div>

        @if ($per_area->isEmpty())
            <p class="mute" style="margin-bottom:0">Belum ada area pangkalan.</p>
        @else
            <div class="kpi-area-grid">
                @foreach ($per_area as $baris)
                    @php
                        $lebarArea = $maksRealisasiArea > 0
                            ? ($baris['terkirim'] / $maksRealisasiArea) * 100
                            : 0;
                        $persenArea = $totalRealisasiArea > 0
                            ? ($baris['terkirim'] / $totalRealisasiArea) * 100
                            : 0;
                    @endphp
                    <div class="kpi-area-item">
                        <b>{{ $baris['area'] }}</b>
                        <div class="kpi-bar-track"
                            role="img"
                            aria-label="Realisasi {{ $baris['area'] }} sebesar {{ number_format($baris['terkirim'], 0, ',', '.') }} tabung">
                            <span class="kpi-bar-fill" style="width: {{ number_format($lebarArea, 2, '.', '') }}%"></span>
                        </div>
                        <small>{{ number_format($baris['terkirim'], 0, ',', '.') }} tabung &middot; {{ number_format($persenArea, 0, ',', '.') }}%</small>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:baseline;gap:12px;flex-wrap:wrap;margin-bottom:10px">
            <b style="color:var(--navy)">Kinerja per pangkalan</b>
            <small class="mute">
                {{ $hariRasio }} hari terakhir s.d. {{ $sampai->translatedFormat('j F Y') }}
                &middot; indeks otomatis ({{ $bulanIndeks }} bulan sebelumnya)
            </small>
        </div>

        <form method="GET" action="{{ route('kpi.index') }}" class="row" role="search"
            style="margin-top:0;margin-bottom:10px">
            <input type="hidden" name="dari" value="{{ $dari->toDateString() }}">
            <input type="hidden" name="sampai" value="{{ $sampai->toDateString() }}">
            @if ($area !== null)
                <input type="hidden" name="area" value="{{ $area }}">
            @endif

            <label class="f" style="flex:1;min-width:170px">Cari pangkalan
                <input type="text" name="q" value="{{ $cari }}" placeholder="Kode atau nama" autocomplete="off">
            </label>

            <label class="f">Urutkan
                <select name="urut">
                    <option value="kode" @selected($urut === 'kode')>Kode pangkalan</option>
                    <option value="rasio" @selected($urut === 'rasio')>Rasio ambil terendah</option>
                    <option value="selisih" @selected($urut === 'selisih')>Selisih indeks terbesar</option>
                </select>
            </label>

            <label class="f">Batas
                <select name="batas">
                    <option value="semua" @selected($batas === 'semua')>Semua</option>
                    <option value="lewat" @selected($batas === 'lewat')>Lewat batas saja</option>
                </select>
            </label>

            <button type="submit" class="btn sec sm">Terapkan</button>
        </form>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Pangkalan</th>
                    <th class="c">Realisasi</th>
                    <th>Rasio ambil</th>
                    <th class="c">Hari penuh</th>
                    <th class="c">Indeks bulan ini</th>
                    <th class="c">Bulan lalu</th>
                    <th class="c">Batas</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($pangkalan as $item)
                    <tr>
                        <td class="kpi-pangkalan">
                            <b>{{ $item['kode_pangkalan'] }}</b>
                            <small>{{ $item['nama_pangkalan'] }} &middot; {{ $item['area'] }}</small>
                        </td>
                        <td class="c">{{ number_format($item['realisasi'], 0, ',', '.') }}</td>
                        <td>
                            @if ($item['rasio_ambil'] === null)
                                <span class="mute">&mdash;</span>
                            @else
                                @php
                                    $lebarRasio = min(100, max(0, (float) $item['rasio_ambil']));
                                @endphp
                                <div class="kpi-rasio">
                                    <span class="kpi-bar-track">
                                        <span class="kpi-bar-fill" style="width: {{ number_format($lebarRasio, 1, '.', '') }}%"></span>
                                    </span>
                                    <span class="kpi-rasio-nilai">{{ number_format($item['rasio_ambil'], 1, ',', '.') }}%</span>
                                </div>
                            @endif
                        </td>
                        <td class="c" title="{{ $item['teks_hari_penuh'] }}">{{ $item['hari_penuh'] }}/{{ $item['hari_kirim'] }}</td>
                        <td class="c">
                            @if ($item['indeks_bulan_ini'] === null)
                                <span class="mute">&mdash;</span>
                            @else
                                <div class="kpi-saran">
                                    <div>{{ number_format($item['indeks_bulan_ini'], 6, ',', '.') }}</div>
                                    @if ($item['arah_indeks'] === 'naik')
                                        <small class="ok">▲ {{ number_format($item['selisih_indeks_persen'] ?? 0, 1, ',', '.') }}%</small>
                                    @elseif ($item['arah_indeks'] === 'turun')
                                        <small class="bad">▼ {{ number_format($item['selisih_indeks_persen'] ?? 0, 1, ',', '.') }}%</small>
                                    @elseif ($item['arah_indeks'] === 'sama')
                                        <small class="mute">≈ sama</small>
                                    @else
                                        <small class="mute">&mdash;</small>
                                    @endif
                                </div>
                            @endif
                        </td>
                        <td class="c">
                            @if ($item['indeks_bulan_lalu'] === null)
                                <span class="mute">&mdash;</span>
                            @else
                                {{ number_format($item['indeks_bulan_lalu'], 6, ',', '.') }}
                            @endif
                        </td>
                        <td class="c">
                            <span class="pill {{ $item['status'] === 'Lewat' ? 'warn' : 'ok' }}">
                                {{ $item['status'] }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="mute">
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

    <p class="note">
        Kartu ringkasan mengikuti periode filter. Rasio ambil = realisasi &divide; kuota pada {{ $hariRasio }} hari terakhir.
        Hari penuh = jumlah hari kirim dengan sisa kuota nol, ditampilkan sebagai x/y hari kirim. Indeks bulan ini dan
        bulan lalu berasal dari perhitungan otomatis tanggal 1: pengambilan pangkalan &divide; total pengambilan semua
        pangkalan aktif pada {{ $bulanIndeks }} bulan kalender sebelumnya. Indeks ini dipakai RBR sebagai dasar usulan
        kuota; admin tetap dapat menyesuaikan usulan di halaman Pembagian Kuota. Tanda ▲/▼/≈ membandingkan indeks bulan
        ini dengan bulan lalu, dengan ≈ bila selisih relatif di bawah
        {{ number_format($ambangSaran, 0, ',', '.') }}%. Status &ldquo;Lewat&rdquo; = ada hari dengan (terkirim + pengalihan
        masuk) &gt; {{ number_format($batasHarian, 0, ',', '.') }} tabung atau bulan &gt;
        {{ number_format($batasBulanan, 0, ',', '.') }} tabung. Sumber indeks: realisasi berstatus
        dikonfirmasi/dikoreksi, atau data Pengambilan Awal bila bulan tersebut belum punya realisasi sistem.
        Hanya data, bukan skor atau peringkat otomatis.
    </p>
@endsection
