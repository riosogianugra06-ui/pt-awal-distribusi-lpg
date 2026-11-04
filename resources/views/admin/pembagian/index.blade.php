@extends('layouts.app')

@section('judul', 'Pembagian Kuota ke Pangkalan')

@section('content')
    <div class="tags">
        <span class="tag">UC-04</span>
        <span class="tag">FR-03</span>
        <span class="tag">RBR R1&ndash;R6</span>
    </div>

    @if ($daftar->isEmpty())
        <x-box tipe="warn" judul="Belum ada SA aktif yang bisa dibagi">
            Input Surat Alokasi terlebih dahulu, lalu kembali ke halaman ini untuk membagi kuota ke pangkalan.
        </x-box>

        <a class="btn" href="{{ route('admin.sa.create') }}">Input SA</a>
    @else
        {{-- Data statis dari server untuk skrip halaman (tanpa inline script, sesuai CSP). --}}
        @php
            $dataPembagian = [
                'hitungUrl' => route('admin.pembagian.hitung', $pilihan),
                'totalPangkalan' => $pratinjau->totalPangkalan,
                'jumlahSa' => $pratinjau->jumlahSa,
            ];
        @endphp
        <script type="application/json" id="data-pembagian">@json($dataPembagian)</script>

        @if (session('status'))
            <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
        @endif

        @error('kuota')
            <div class="err" role="alert">{{ $message }}</div>
        @enderror

        <form id="form-pembagian" method="POST" action="{{ route('admin.pembagian.simpan', $pilihan) }}">
            @csrf

            <div class="row">
                <label class="f" for="pilih-sa">Tanggal SA
                    <select id="pilih-sa" data-url="{{ route('admin.pembagian.index') }}">
                        @foreach ($daftar as $barisSa)
                            @php
                                $hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
                            @endphp
                            <option value="{{ $barisSa->id_sa_harian }}"
                                @selected((int) $barisSa->id_sa_harian === (int) $pilihan->id_sa_harian)>
                                {{ $barisSa->tanggal->format('d.m.Y') }} &ndash;
                                {{ $hari[(int) $barisSa->tanggal->dayOfWeek] }}
                                @if ($barisSa->suratAlokasi)
                                    ({{ $barisSa->suratAlokasi->nomor_sa }})
                                @endif
                            </option>
                        @endforeach
                    </select>
                </label>

                <div class="cards" style="flex:1;margin:0">
                    <div class="stat">
                        <span>SA tanggal ini</span>
                        <b id="stat-sa">{{ number_format($pratinjau->jumlahSa, 0, ',', '.') }}</b>
                    </div>
                    <div class="stat">
                        <span>SA minggu ini</span>
                        <b id="stat-mingguan">{{ number_format($pratinjau->mingguan, 0, ',', '.') }}</b>
                    </div>
                    <div class="stat">
                        <span>Pangkalan penerima</span>
                        <b id="stat-penerima">{{ $pratinjau->penerima }} dari {{ $pratinjau->totalPangkalan }}</b>
                    </div>
                    <div class="stat {{ $pratinjau->belumTerbagi < 0 ? 'badc' : 'warnc' }}" id="stat-belum">
                        <span id="stat-belum-label">{{ $pratinjau->belumTerbagi < 0 ? 'Melebihi SA' : 'Belum terbagi' }}</span>
                        <b id="stat-belum-nilai">{{ number_format(abs($pratinjau->belumTerbagi), 0, ',', '.') }}</b>
                    </div>
                </div>
            </div>

            <div class="kontrol-pembagian">
                <button type="button" class="btn sec sm" id="pilih-semua">Pilih semua</button>
                <button type="button" class="btn sec sm" id="kosongkan">Kosongkan</button>

                <select id="filter-area" aria-label="Filter area">
                    <option value="">Semua area</option>
                    @foreach ($area as $namaArea)
                        <option value="{{ $namaArea }}">{{ $namaArea }}</option>
                    @endforeach
                </select>

                <input type="text" id="cari-pangkalan" placeholder="Cari pangkalan" aria-label="Cari pangkalan">
            </div>

            <div class="tw batasi-tinggi">
                <table id="tabel-pembagian">
                    <thead>
                    <tr>
                        <th class="c">Terima</th>
                        <th>Pangkalan</th>
                        <th class="c">Area</th>
                        <th class="c">Indeks</th>
                        <th class="c">Jatah/mgg</th>
                        <th class="c">Frek.</th>
                        <th class="c">Usulan awal</th>
                        <th class="c">Kuota akhir</th>
                        <th>Keterangan</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($pratinjau->baris as $b)
                        @php
                            $id = $b['id_pangkalan'];
                            $statusTampil = $b['status'];

                            // Status tampilan (bukan enum database) mengikuti docs/07-antarmuka.md.
                            if ($b['dicentang'] && $statusTampil === 'aman') {
                                if ($b['manual']) {
                                    $statusTampil = 'manual';
                                } elseif ($b['pangkalan_besar']) {
                                    $statusTampil = 'aman_besar';
                                }
                            }

                            $kelasBaris = trim(
                                ($b['terkunci'] ? 'terkunci ' : '').
                                ($b['status'] === 'kosong' ? 'baris-kosong' : '')
                            );
                        @endphp
                        <tr data-id="{{ $id }}"
                            data-area="{{ $b['area'] }}"
                            data-cari="{{ mb_strtolower($b['kode_pangkalan'].' '.$b['nama_pangkalan']) }}"
                            data-auto="{{ $b['usulan_auto'] ?? '' }}"
                            data-terkunci="{{ $b['terkunci'] ? '1' : '0' }}"
                            data-ada-kuota="{{ $b['ada_kuota'] ? '1' : '0' }}"
                            class="{{ $kelasBaris }}">
                            <td class="c">
                                @if ($b['terkunci'])
                                    <input type="checkbox" checked disabled aria-label="Terima {{ $b['kode_pangkalan'] }}">
                                    <input type="hidden" name="dicentang[]" value="{{ $id }}">
                                @else
                                    <input type="checkbox" name="dicentang[]" value="{{ $id }}"
                                        data-centang @checked($b['dicentang'])
                                        aria-label="Terima {{ $b['kode_pangkalan'] }}">
                                @endif
                            </td>
                            <td>
                                <b class="kode-pangkalan">{{ $b['kode_pangkalan'] }}</b>
                                <div class="mute" style="font-size:12px">{{ $b['nama_pangkalan'] }}</div>
                                @if ($b['terkunci'])
                                    <span class="pill kunci">Terkunci</span>
                                @endif
                            </td>
                            <td class="c">{{ $b['area'] }}</td>
                            <td class="c">
                                {{ $b['indeks'] === null ? '–' : number_format((float) $b['indeks'] * 100, 3, ',', '.').'%' }}
                            </td>
                            <td class="c">
                                {{ $b['jatah'] === null ? '–' : number_format($b['jatah'], 0, ',', '.') }}
                            </td>
                            <td class="c">{{ $b['frekuensi_kirim'] }}</td>
                            <td class="c">
                                @if ($b['terkunci'])
                                    <input type="number" class="usulan-input" value="{{ $b['usulan'] ?? '' }}"
                                        disabled aria-label="Usulan {{ $b['kode_pangkalan'] }}">
                                    <input type="hidden" name="usulan[{{ $id }}]" value="{{ $b['usulan'] ?? '' }}">
                                @else
                                    <input type="number"
                                        class="usulan-input {{ $b['manual'] ? 'manual' : '' }}"
                                        name="usulan[{{ $id }}]"
                                        value="{{ $b['dicentang'] ? ($b['usulan'] ?? '') : '' }}"
                                        min="0" step="1" inputmode="numeric" data-usulan
                                        placeholder="{{ $b['status'] === 'kosong' ? 'Wajib diisi' : '' }}"
                                        aria-invalid="{{ $b['status'] === 'kosong' ? 'true' : 'false' }}"
                                        aria-label="Usulan {{ $b['kode_pangkalan'] }}">
                                @endif
                            </td>
                            <td class="c">
                                <b data-kuota id="kuota-{{ $id }}">{{ number_format($b['kuota'], 0, ',', '.') }}</b>
                            </td>
                            <td data-keterangan id="ket-{{ $id }}">
                                <x-status tipe="batas" :nilai="$statusTampil" :sisa="$b['sisa_bulanan']" />
                                @if (! $b['dicentang'] && $b['ada_kuota'])
                                    <small class="mute" style="display:block;font-weight:400">
                                        Baris lama akan dihapus saat disimpan.
                                    </small>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>

            <p class="note">
                Usulan awal = ROUND(indeks &times; SA minggu) &divide; frekuensi kirim, dibulatkan ke bawah kelipatan 5.
                Admin dapat mengubahnya dengan alasan. RBR pangkalan biasa: maks. 125/hari dan 2.900/bulan;
                pangkalan besar tidak dipotong. Potongan menjadi &ldquo;belum terbagi&rdquo;.
            </p>

            <div id="kotak-alasan" class="box warn" @if (! $pratinjau->perluAlasan) hidden @endif>
                <div>
                    <span id="jumlah-manual">{{ $pratinjau->jumlahManual }}</span>
                    usulan diubah Admin. Isi alasan perubahan (wajib):
                </div>
                <input type="text" id="alasan" name="alasan" maxlength="255"
                    style="width:100%;margin-top:6px"
                    value="{{ $alasanAwal }}"
                    placeholder="Contoh: permintaan mendadak, tenggat pengiriman"
                    @if (! $pratinjau->perluAlasan) disabled @endif>
            </div>

            <div id="pesan-pembagian" role="alert"></div>

            <div class="row" style="margin-top:14px">
                <button type="button" class="btn sec" id="hitung-ulang">Hitung Ulang</button>
                <button type="submit" class="btn" id="simpan-pembagian" @disabled(! $pratinjau->bolehSimpan)>
                    Simpan Pembagian
                </button>

                @if (Route::has('admin.jadwal.index') && $pilihan && $sudahDisimpan)
                    <a class="btn sec"
                        href="{{ route('admin.jadwal.index', ['tanggal' => $pilihan->tanggal->format('Y-m-d')]) }}">
                        Lanjut ke Jadwal Rute
                    </a>
                @else
                    <button type="button" class="btn sec" disabled
                        title="{{ Route::has('admin.jadwal.index') ? 'Simpan pembagian terlebih dahulu' : 'Halaman jadwal belum tersedia' }}">
                        Lanjut ke Jadwal Rute
                    </button>
                @endif
            </div>

            <p class="note">
                Perubahan angka oleh Admin wajib diberi alasan dan tercatat pada audit log.
            </p>
        </form>
    @endif
@endsection

@section('skrip')
    <script src="{{ asset('js/pembagian-kuota.js') }}"></script>
@endsection
