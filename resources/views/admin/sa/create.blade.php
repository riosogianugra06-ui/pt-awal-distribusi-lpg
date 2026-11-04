@extends('layouts.app')

@section('judul', 'Input SA (Surat Alokasi)')

@section('content')
    <div class="tags">
        <span class="tag">UC-03</span>
        <span class="tag">FR-03</span>
    </div>

    {{-- Data statis dari server untuk skrip halaman (tanpa inline script, sesuai CSP). --}}
    <script type="application/json" id="data-input-sa">@json(['maks' => $maksHarian])</script>

    <form method="POST" action="{{ route('admin.sa.store') }}" id="form-sa">
        @csrf

        <div class="row">
            <label class="f">Nomor SA
                <input type="text" name="nomor_sa" id="nomor_sa" value="{{ old('nomor_sa') }}" size="12" required>
            </label>
            @error('nomor_sa')<div class="err" role="alert">{{ $message }}</div>@enderror

            <label class="f">Jenis SA
                <select name="jenis_sa" id="jenis_sa" required>
                    <option value="">&mdash; Pilih jenis SA &mdash;</option>
                    @foreach (['Reguler', 'Tambahan', 'Lainnya'] as $jenis)
                        <option value="{{ $jenis }}" @selected(old('jenis_sa') === $jenis)>{{ $jenis }}</option>
                    @endforeach
                </select>
            </label>
            @error('jenis_sa')<div class="err" role="alert">{{ $message }}</div>@enderror

            <label class="f">Terima tanggal
                <input type="date" name="tanggal_terima" id="tanggal_terima"
                    value="{{ old('tanggal_terima', now()->format('Y-m-d')) }}" required>
            </label>
            @error('tanggal_terima')<div class="err" role="alert">{{ $message }}</div>@enderror
        </div>

        <div class="row">
            <label class="f">Berlaku dari
                <input type="date" name="periode_awal" id="periode_awal"
                    value="{{ old('periode_awal', $periodeAwal) }}" required>
            </label>
            @error('periode_awal')<div class="err" role="alert">{{ $message }}</div>@enderror

            <label class="f">Berlaku sampai
                <input type="date" name="periode_akhir" id="periode_akhir"
                    value="{{ old('periode_akhir', $periodeAkhir) }}" required>
            </label>
            @error('periode_akhir')<div class="err" role="alert">{{ $message }}</div>@enderror
        </div>

        @if ($rentangTerlaluPanjang)
            <x-box tipe="warn" judul="Rentang masa berlaku terlalu panjang">
                Maksimal {{ 62 }} hari per SA. Perpendek masa berlaku, lalu tambah baris manual bila perlu.
            </x-box>
        @endif

        <div id="pesan-baris"></div>

        @error('tanggal')
            <div class="err" role="alert">{{ $message }}</div>
        @enderror
        @error('jumlah')
            <div class="err" role="alert">{{ $message }}</div>
        @enderror
        @if ($errors->has('tanggal.*') || $errors->has('jumlah.*') || $errors->has('keterangan.*'))
            <div class="box bad" role="alert">
                <div>Periksa kembali baris berikut:</div>
                <ul style="margin:6px 0 0;padding-left:18px;font-weight:400">
                    @foreach ($errors->get('tanggal.*') as $pesan)
                        @foreach ($pesan as $teks)
                            <li>{{ $teks }}</li>
                        @endforeach
                    @endforeach
                    @foreach ($errors->get('jumlah.*') as $pesan)
                        @foreach ($pesan as $teks)
                            <li>{{ $teks }}</li>
                        @endforeach
                    @endforeach
                    @foreach ($errors->get('keterangan.*') as $pesan)
                        @foreach ($pesan as $teks)
                            <li>{{ $teks }}</li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="tw">
            <table id="tabel-sa">
                <thead>
                <tr>
                    <th class="c">No</th>
                    <th>Tanggal</th>
                    <th>Hari</th>
                    <th class="r">Jumlah (tabung)</th>
                    <th>Catatan</th>
                    <th>Aksi</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($baris as $i => $b)
                    <tr>
                        <td class="c nomor">{{ $i + 1 }}</td>
                        <td>
                            <input type="date" name="tanggal[]" class="tgl" value="{{ $b['tanggal'] }}"
                                min="{{ $periodeAwal }}" max="{{ $periodeAkhir }}" required>
                        </td>
                        <td class="hari">{{ $b['hari'] }}</td>
                        <td class="r">
                            <input type="number" name="jumlah[]" class="jml" min="0" max="{{ $maksHarian }}" step="1"
                                value="{{ $b['jumlah'] }}" style="width:110px;text-align:right" required>
                        </td>
                        <td>
                            <input type="text" name="keterangan[]" class="ket{{ $b['keterangan'] !== '' ? ' bad' : '' }}"
                                value="{{ $b['keterangan'] }}" size="28" maxlength="100">
                        </td>
                        <td><button type="button" class="link red hapus">Hapus</button></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <template id="baris-baru">
            <tr>
                <td class="c nomor"></td>
                <td>
                    <input type="date" name="tanggal[]" class="tgl" required>
                </td>
                <td class="hari">-</td>
                <td class="r">
                    <input type="number" name="jumlah[]" class="jml" min="0" max="{{ $maksHarian }}" step="1" value="0"
                        style="width:110px;text-align:right" required>
                </td>
                <td>
                    <input type="text" name="keterangan[]" class="ket" size="28" maxlength="100">
                </td>
                <td><button type="button" class="link red hapus">Hapus</button></td>
            </tr>
        </template>

        <div class="row" style="margin-top:14px">
            <div>
                <span class="mute" style="font-size:13px">Total dihitung sistem</span><br>
                <b id="total-sistem" style="font-size:20px;color:var(--navy)">0 tabung</b>
            </div>
            <label class="f">Total pada dokumen SA
                <input type="number" name="total_alokasi" id="total-dokumen" min="0" step="1"
                    value="{{ old('total_alokasi') }}" style="width:130px" required>
            </label>
        </div>

        @error('total_alokasi')
            <div class="err" role="alert">{{ $message }}</div>
        @enderror

        <div id="kotak-total" class="box warn" role="status">
            <div>Isi total pada dokumen SA untuk mencocokkan.</div>
        </div>

        <div class="row">
            <button type="button" class="btn sec" id="tambah-baris">+ Tambah Baris</button>
            <button type="submit" class="btn" id="simpan" disabled>Simpan SA</button>
            @if (Route::has('admin.pembagian.index'))
                <a class="btn sec" id="lanjut-bagi" href="{{ route('admin.pembagian.index') }}">Lanjut: Bagi Kuota</a>
            @else
                <button type="button" class="btn sec" id="lanjut-bagi" disabled
                    title="Halaman Pembagian Kuota belum tersedia">Lanjut: Bagi Kuota</button>
            @endif
        </div>

        <p class="note">
            Jumlah pada SA adalah total untuk agen per tanggal, bukan per pangkalan. SA terbit mingguan,
            tidak direvisi (hanya ditambah). Tanggal Minggu tidak tercantum pada SA; hari libur mengikuti
            angka pada SA (0). Jumlah per tanggal maksimal {{ number_format($maksHarian, 0, ',', '.') }} tabung.
        </p>
        <p class="note">
            Tombol Simpan SA nonaktif selama total yang dihitung sistem belum sama dengan total pada dokumen SA.
        </p>
    </form>
@endsection

@section('skrip')
    <script src="{{ asset('js/input-sa.js') }}"></script>
@endsection
