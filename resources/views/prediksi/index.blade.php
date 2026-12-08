@extends('layouts.app')

@section('judul', 'Prediksi Kebutuhan Kuota Tabung Periode Berikutnya')

@section('content')
    @php
        $angka = static fn (int|float $nilai): string => number_format((float) $nilai, 0, ',', '.');
        $desimal = static fn (float $nilai, int $digit): string => str_replace('.', ',', sprintf('%.'.$digit.'f', $nilai));
    @endphp

    <form method="GET" action="{{ route('prediksi.index') }}" class="row">
        <label class="f" for="pangkalan">Pangkalan
            <select id="pangkalan" name="pangkalan">
                @forelse ($daftarPangkalan as $pangkalan)
                    <option value="{{ $pangkalan->id_pangkalan }}"
                        @selected($pilihan !== null && (int) $pilihan->id_pangkalan === (int) $pangkalan->id_pangkalan)>
                        {{ $pangkalan->kode_pangkalan }}
                    </option>
                @empty
                    <option value="">Belum ada pangkalan aktif</option>
                @endforelse
            </select>
            @error('pangkalan')
                <span class="bad" style="font-size:12px">{{ $message }}</span>
            @enderror
        </label>

        <label class="f" for="periode">Periode data
            <select id="periode" name="periode">
                <option value="bulanan" @selected($periode === 'bulanan')>Bulanan</option>
                <option value="mingguan" @selected($periode === 'mingguan')>Mingguan</option>
            </select>
            @error('periode')
                <span class="bad" style="font-size:12px">{{ $message }}</span>
            @enderror
        </label>

        <button class="btn" type="submit">Hitung Prediksi</button>
    </form>

    @if ($pilihan === null)
        <x-box tipe="warn" judul="Belum ada pangkalan aktif">
            Tambahkan pangkalan terlebih dahulu pada menu Data Master.
        </x-box>
    @elseif (! $cukup)
        <x-box tipe="warn" judul="Data belum cukup untuk prediksi">
            Minimal tiga periode realisasi yang sudah selesai.
            Angka prediksi tidak ditampilkan.
        </x-box>
    @else
        @php
            $kelasKategori = match ($hasil['kategori']) {
                'Sangat baik', 'Baik' => 'ok',
                'Cukup' => 'warn',
                default => 'bad',
            };
        @endphp

        <div class="grid2">
            <div class="card">
                <b style="color:var(--navy)">Aktual vs prediksi (tabung/{{ $periode === 'bulanan' ? 'bulan' : 'minggu' }})</b>
                <div class="legend" aria-label="Legenda grafik">
                    <span><i></i>Aktual</span>
                    <span><i class="p"></i>Prediksi</span>
                </div>

                <svg viewBox="0 0 {{ $grafik['lebar'] }} {{ $grafik['tinggi'] }}" width="100%"
                    role="img" aria-label="Grafik aktual dan prediksi kebutuhan tabung">
                    @foreach ($grafik['grid'] as $garis)
                        <line x1="{{ $grafik['kiri'] }}" x2="{{ $grafik['kanan_x'] }}"
                            y1="{{ $garis['y'] }}" y2="{{ $garis['y'] }}" stroke="#e1e6ed" />
                        <text x="{{ $grafik['kiri'] - 6 }}" y="{{ $garis['y'] + 4 }}" font-size="11"
                            text-anchor="end" fill="#5b6675">{{ $garis['label'] }}</text>
                    @endforeach

                    <polyline points="{{ $grafik['aktual_points'] }}" fill="none"
                        stroke="#17375e" stroke-width="2.4" />
                    <polyline points="{{ $grafik['prediksi_points'] }}" fill="none"
                        stroke="#d98a00" stroke-width="2.4" stroke-dasharray="6 4" />

                    {{-- Titik prediksi di tiap periode agar posisinya mudah dibaca. --}}
                    @foreach ($grafik['prediksi_titik'] as $titik)
                        <circle cx="{{ $titik['x'] }}" cy="{{ $titik['y'] }}" r="3.4"
                            fill="#d98a00" stroke="#fff" stroke-width="1.4" />
                    @endforeach

                    @foreach ($grafik['aktual_titik'] as $titik)
                        <circle cx="{{ $titik['x'] }}" cy="{{ $titik['y'] }}" r="3.6" fill="#17375e" />
                    @endforeach

                    @foreach ($grafik['label_x'] as $label)
                        <text x="{{ $label['x'] }}" y="{{ $grafik['tinggi'] - 10 }}" font-size="11"
                            text-anchor="middle" fill="#5b6675">{{ $label['teks'] }}</text>
                    @endforeach

                    <circle cx="{{ $grafik['titik_prediksi']['x'] }}" cy="{{ $grafik['titik_prediksi']['y'] }}"
                        r="6" fill="#d98a00" stroke="#fff" stroke-width="2" />
                </svg>
            </div>

            <div class="card" style="background:#f6f8fb">
                <b style="color:var(--navy);font-size:16px">Hasil perhitungan</b>

                <div class="mute" style="margin-top:12px">Prediksi {{ $labelPeriodeBerikut }}</div>
                <div style="font-size:30px;font-weight:700;color:var(--navy)">
                    {{ $angka(round($hasil['prediksi'])) }} tabung
                </div>

                <div class="mute" style="margin-top:12px">&alpha; = {{ $desimal($alpha, 1) }}</div>
                <div style="font-size:26px;font-weight:700;color:var(--ok)">
                    {{ $desimal($hasil['mape'], 2) }}%
                </div>
                <span class="pill {{ $kelasKategori }}">{{ $hasil['kategori'] }}</span>

                <p class="note">Hasil prediksi hanya referensi dan tidak mengubah kuota.</p>
            </div>
        </div>

        <div class="card" style="margin-top:16px">
            <b style="color:var(--navy)">Rincian per periode</b>
            <div class="tw" style="margin-top:8px">
                <table>
                    <thead>
                        <tr>
                            <th>Periode</th>
                            <th class="c">Aktual</th>
                            <th class="c">Prediksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($deret as $indeks => $baris)
                            @php
                                $t = $indeks + 1;
                                $aktual = (int) $baris['total'];
                                $prediksi = $hasil['f'][$t];
                            @endphp
                            <tr>
                                <td>{{ $baris['label'] }}</td>
                                <td class="c">{{ $angka($aktual) }}</td>
                                <td class="c">{{ $desimal($prediksi, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    @endif
@endsection
