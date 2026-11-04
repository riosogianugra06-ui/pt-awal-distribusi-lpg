@extends('layouts.app')

@section('judul', 'Detail SA '.$sa->nomor_sa)

@section('content')
    <div class="tags">
        <span class="tag">UC-03</span>
        <span class="tag">FR-03</span>
    </div>

    {{-- Data statis dari server untuk skrip halaman (tanpa inline script, sesuai CSP). --}}
    <script type="application/json" id="data-sa-detail">@json(['maks' => $maksHarian])</script>

    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    @error('jumlah_tabung')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror

    <div class="card" style="margin-bottom:14px">
        <div class="grid2">
            <div>
                <label class="f">Nomor SA</label>
                <p style="margin:4px 0 12px"><b>{{ $sa->nomor_sa }}</b></p>

                <label class="f">Jenis SA</label>
                <p style="margin:4px 0 12px">{{ $sa->jenis_sa }}</p>

                <label class="f">Masa berlaku</label>
                <p style="margin:4px 0 12px">
                    {{ $sa->periode_awal->format('d.m.Y') }} &ndash; {{ $sa->periode_akhir->format('d.m.Y') }}
                </p>
            </div>
            <div>
                <label class="f">Total pada dokumen SA</label>
                <p style="margin:4px 0 12px"><b>{{ number_format($sa->total_alokasi, 0, ',', '.') }} tabung</b></p>

                <label class="f">Jumlah baris tanggal</label>
                <p style="margin:4px 0 12px">{{ $sa->saHarian->count() }}</p>

                <label class="f">Diinput oleh</label>
                <p style="margin:4px 0 12px">
                    {{ $sa->user->nama ?? '-' }} pada {{ $sa->tanggal_terima->format('d.m.Y') }}
                </p>
            </div>
        </div>
    </div>

    @if ($selisih === 0)
        <x-box tipe="ok" judul="Total baris harian cocok dengan total dokumen SA">
            {{ number_format($totalHarian, 0, ',', '.') }} tabung pada {{ $sa->saHarian->count() }} tanggal.
        </x-box>
    @else
        <x-box tipe="warn" judul="Total baris harian berbeda dengan total dokumen SA">
            Total harian {{ number_format($totalHarian, 0, ',', '.') }} tabung, total dokumen
            {{ number_format($sa->total_alokasi, 0, ',', '.') }} tabung
            (selisih {{ number_format(abs($selisih), 0, ',', '.') }} tabung).
        </x-box>
    @endif

    <div class="tw">
        <table>
            <thead>
            <tr>
                <th class="c">No</th>
                <th>Tanggal</th>
                <th>Hari</th>
                <th class="r">Jumlah SA</th>
                <th>Catatan</th>
                <th class="r">Sudah dibagi</th>
                <th class="r">Sisa belum terbagi</th>
                <th>Aksi</th>
            </tr>
            </thead>
            <tbody>
            @foreach ($sa->saHarian as $i => $baris)
                @php
                    $sudahDibagi = (int) ($terbagi[$baris->id_sa_harian] ?? 0);
                    $sisa = (int) $baris->jumlah_tabung - $sudahDibagi;
                @endphp
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $baris->tanggal->format('d.m.Y') }}</td>
                    <td class="{{ $baris->tanggal->dayOfWeek === 0 ? 'bad' : '' }}">
                        {{ ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][$baris->tanggal->dayOfWeek] }}
                    </td>
                    <td class="r">{{ number_format($baris->jumlah_tabung, 0, ',', '.') }}</td>
                    <td>
                        @if ($baris->keterangan)
                            <span class="bad">{{ $baris->keterangan }}</span>
                        @else
                            <span class="mute">&ndash;</span>
                        @endif
                    </td>
                    <td class="r">{{ number_format($sudahDibagi, 0, ',', '.') }}</td>
                    <td class="r {{ $sisa < 0 ? 'bad' : '' }}">{{ number_format($sisa, 0, ',', '.') }}</td>
                    <td>
                        <button type="button" class="link" data-buka="dlg-sa-{{ $baris->id_sa_harian }}">
                            Tambah jumlah
                        </button>

                        @if (Route::has('admin.pembagian.index'))
                            <a class="link" href="{{ route('admin.pembagian.index', ['sa_harian' => $baris->id_sa_harian]) }}">
                                Bagi kuota
                            </a>
                        @endif

                        <x-dialog-alasan
                            :id="'dlg-sa-'.$baris->id_sa_harian"
                            :judul="'Ubah jumlah SA '.$baris->tanggal->format('d.m.Y')"
                            :action="route('admin.sa.harian.update', $baris)"
                            method="PUT">
                            <label class="f">Jumlah baru (tabung)
                                <input type="number" name="jumlah_tabung" class="jml-ubah" min="0"
                                    max="{{ $maksHarian }}" step="1"
                                    value="{{ $baris->jumlah_tabung }}" data-lama="{{ $baris->jumlah_tabung }}" required>
                            </label>
                            <div class="ringkas-ubah" data-ringkas>
                                <div>Nilai lama:
                                    <b>{{ number_format($baris->jumlah_tabung, 0, ',', '.') }}</b> tabung</div>
                                <div>Nilai baru:
                                    <b data-nilai-baru>{{ number_format($baris->jumlah_tabung, 0, ',', '.') }}</b> tabung</div>
                                <div>Selisih: <b data-selisih>0</b> tabung</div>
                            </div>
                            <p class="note" data-pesan-ubah hidden></p>
                            <p class="note" style="margin-top:8px">
                                Sudah dibagi ke pangkalan: {{ number_format($sudahDibagi, 0, ',', '.') }} tabung.
                                Jumlah baru tidak boleh lebih kecil dari angka ini.
                            </p>
                        </x-dialog-alasan>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <p class="note">
        SA tidak direvisi, hanya ditambah. Perubahan jumlah pada satu tanggal wajib disertai alasan dan
        dicatat pada audit log (nilai lama, nilai baru, alasan). Total pada dokumen SA ikut berubah
        sebesar selisihnya.
    </p>

    <div class="row" style="margin-top:14px">
        <a class="btn sec" href="{{ route('admin.sa.index') }}">Kembali ke daftar SA</a>
        <a class="btn sec" href="{{ route('admin.sa.create') }}">Input SA Baru</a>
        @php
            $saHarianLanjut = $sa->saHarian->first(static fn ($baris) => $baris->tanggal->isToday())
                ?? $sa->saHarian->first();
        @endphp
        @if (Route::has('admin.pembagian.index') && $saHarianLanjut)
            <a class="btn" href="{{ route('admin.pembagian.index', ['sa_harian' => $saHarianLanjut->id_sa_harian]) }}">
                Lanjut: Bagi Kuota
            </a>
        @endif
    </div>
@endsection

@section('skrip')
    <script src="{{ asset('js/sa-detail.js') }}"></script>
@endsection
