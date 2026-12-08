@extends('layouts.app')

@section('judul', 'Realisasi dan Pengalihan Sisa Kuota')

@section('content')
    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    @error('jumlah')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror
    @error('notifikasi')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror

    <div class="tabs" role="tablist">
        <a class="{{ $tab === 'realisasi' ? 'on' : '' }}"
            href="{{ route('admin.pengalihan.index', ['tanggal' => $tanggal, 'tab' => 'realisasi']) }}"
            role="tab">
            Realisasi
        </a>
        <a class="{{ $tab === 'pengalihan' ? 'on' : '' }}"
            href="{{ route('admin.pengalihan.index', ['tanggal' => $tanggal, 'tab' => 'pengalihan']) }}"
            role="tab">
            Pengalihan
        </a>
    </div>

    <form method="GET" action="{{ route('admin.pengalihan.index') }}" class="row">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label class="f">Tanggal
            <select name="tanggal" data-filter-tanggal>
                @foreach ($opsiTanggal as $opsi)
                    <option value="{{ $opsi }}" @selected($opsi === $tanggal)>
                        {{ \Illuminate\Support\Carbon::parse($opsi)->locale('id')->translatedFormat('d M Y') }}
                    </option>
                @endforeach
            </select>
        </label>
        <noscript><button type="submit" class="btn sec">Tampilkan</button></noscript>
    </form>

    @if ($tab === 'realisasi')
        <div class="card">
            <h2 style="margin-top:0;color:var(--navy)">Daftar realisasi</h2>
            @include('admin.pengalihan._realisasi')
        </div>
    @else
        @php
            $totalKuota = (int) $daftarSisa->sum('kuota');
            $totalTerkirim = (int) $daftarSisa->sum('terkirim');
            $totalSisa = (int) $daftarSisa->sum('sisa_tersedia');
            $totalDialihkan = (int) $daftarPengalihan->sum('jumlah_dialihkan');
        @endphp

        <div class="cards">
            <div class="stat"><span>Kuota terjadwal</span><b>{{ number_format($totalKuota, 0, ',', '.') }}</b></div>
            <div class="stat"><span>Terkirim</span><b>{{ number_format($totalTerkirim, 0, ',', '.') }}</b></div>
            <div class="stat warnc"><span>Sisa tersedia</span><b>{{ number_format($totalSisa, 0, ',', '.') }}</b></div>
            <div class="stat"><span>Sudah dialihkan</span><b>{{ number_format($totalDialihkan, 0, ',', '.') }}</b></div>
        </div>

        <div class="mute" style="font-weight:600;margin-bottom:8px">
            Sisa kuota tanggal {{ \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('d M Y') }}
        </div>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Pangkalan asal</th>
                    <th class="c">Area</th>
                    <th class="c">Kuota</th>
                    <th class="c">Terkirim</th>
                    <th class="c">Sisa</th>
                    <th class="c">Sisa tersedia</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($daftarSisa as $baris)
                    @php
                        $sumber = $baris['pangkalan'];
                        $dipilih = $sumberAwal !== null
                            && (int) $sumberAwal['realisasi']->id_realisasi === (int) $baris['realisasi']->id_realisasi;
                    @endphp
                    <tr class="click {{ $dipilih ? 'sel' : '' }}"
                        data-sumber
                        data-id-realisasi="{{ $baris['realisasi']->id_realisasi }}"
                        data-id-pangkalan="{{ $sumber->id_pangkalan }}"
                        data-kode="{{ $sumber->kode_pangkalan }}"
                        data-sisa="{{ $baris['sisa_tersedia'] }}">
                        <td>
                            <b>{{ $sumber->kode_pangkalan }}</b>
                            <div class="mute" style="font-size:12px">{{ $sumber->nama_pangkalan }}</div>
                        </td>
                        <td class="c">{{ $sumber->area }}</td>
                        <td class="c">{{ number_format($baris['kuota'], 0, ',', '.') }}</td>
                        <td class="c">{{ number_format($baris['terkirim'], 0, ',', '.') }}</td>
                        <td class="c {{ $baris['sisa_kuota'] > 0 ? 'warn' : '' }}">
                            {{ number_format($baris['sisa_kuota'], 0, ',', '.') }}
                        </td>
                        <td class="c {{ $baris['sisa_tersedia'] > 0 ? 'warn' : 'mute' }}">
                            {{ number_format($baris['sisa_tersedia'], 0, ',', '.') }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="mute">Belum ada realisasi pada tanggal ini.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($sumberAwal !== null && $sumberAwal['sisa_tersedia'] > 0 && $tujuanAwal !== null)
            @php
                $kelasCek = $cekAwal['aman']
                    ? 'ok'
                    : ($cekAwal['pangkalan_besar'] ? 'warn' : 'bad');
            @endphp
            <form id="form-pengalihan" method="POST" action="{{ route('admin.pengalihan.simpan') }}"
                class="card" style="margin-top:16px;background:#f6f8fb"
                data-konfirmasi="Simpan pengalihan sisa kuota ini?">
                @csrf
                <input type="hidden" name="id_realisasi" id="pengalihan-id-realisasi"
                    value="{{ $sumberAwal['realisasi']->id_realisasi }}">

                <b style="color:var(--navy);font-size:16px">
                    Alihkan <span id="pengalihan-jumlah-label">{{ $jumlahAwal }}</span> tabung dari
                    <span id="pengalihan-asal-label">{{ $sumberAwal['pangkalan']->kode_pangkalan }}</span>
                </b>

                <div class="row" style="margin-top:12px">
                    <label class="f">Pangkalan penerima (boleh lintas area)
                        <select name="id_pangkalan_tujuan" id="pengalihan-tujuan" required>
                            @foreach ($penerima as $pilihan)
                                <option value="{{ $pilihan->id_pangkalan }}"
                                    data-id="{{ $pilihan->id_pangkalan }}"
                                    @selected((int) $tujuanAwal->id_pangkalan === (int) $pilihan->id_pangkalan)>
                                    {{ $pilihan->kode_pangkalan }} &mdash; Area {{ $pilihan->area }}@if ($pilihan->pangkalan_besar) (pangkalan besar)@endif
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label class="f">Jumlah
                        <input type="number" name="jumlah" id="pengalihan-jumlah"
                            min="1" max="{{ $sumberAwal['sisa_tersedia'] }}"
                            value="{{ $jumlahAwal }}" style="width:96px" required>
                    </label>

                    <label class="f" style="flex:1;min-width:210px">Alasan (opsional)
                        <input type="text" name="keterangan" id="pengalihan-alasan"
                            placeholder="Isi alasan pengalihan" maxlength="255">
                    </label>
                </div>

                <div id="pengalihan-cek" class="box {{ $kelasCek }}" role="status">
                    @if (! $cekAwal['aman'] && ! $cekAwal['pangkalan_besar'] && ! in_array($cekAwal['label'], $cekAwal['teks'], true))
                        <div>{{ $cekAwal['label'] }}</div>
                    @endif
                    @foreach ($cekAwal['teks'] as $teks)
                        <div>{{ $teks }}</div>
                    @endforeach
                    @if ($cekAwal['pangkalan_besar'])
                        <div>{{ $cekAwal['label'] }}</div>
                    @endif
                    @if (! $cekAwal['aman'])
                        <small>Pengalihan tidak dapat disimpan. Pilih pangkalan penerima lain.</small>
                    @endif
                </div>

                <p class="note">
                    Bila batas terlampaui: peringatan merah tampil, pengalihan tidak disimpan,
                    admin memilih pangkalan lain. Pangkalan besar tidak dibatasi tetapi diberi label
                    &ldquo;melampaui batas standar&rdquo; bila melewati batas.
                </p>

                <div class="row" style="margin-bottom:0">
                    <button class="btn" id="pengalihan-simpan" type="submit" @disabled(! $cekAwal['aman'])>
                        Alihkan
                    </button>
                    <button class="btn sec" id="pengalihan-batal" type="button">Batal</button>
                    <span class="note" style="margin:0 0 0 6px">
                        Penerima dan notifikasi WhatsApp tercatat otomatis.
                    </span>
                </div>
            </form>
        @elseif ($sumberAwal !== null)
            <div class="card" style="margin-top:16px;background:#f6f8fb">
                <b style="color:var(--navy)">Tidak ada sisa untuk dialihkan</b>
                <p class="mute" style="margin-bottom:0">
                    Semua sisa kuota pada tanggal ini sudah dialihkan.
                </p>
            </div>
        @endif

        @if ($daftarPengalihan->isNotEmpty())
            <h3 style="color:var(--navy);margin:22px 0 8px">Riwayat pengalihan</h3>
            @php
                $petaWa = [
                    'menunggu' => $modeManual
                        ? ['pill warn', 'Belum dikirim']
                        : ['pill warn', 'Menunggu'],
                    'terkirim' => ['pill ok', 'Terkirim'],
                    'gagal' => ['pill bad', 'Gagal'],
                ];
            @endphp
            <div class="tw">
                <table>
                    <thead>
                    <tr>
                        <th>Dari</th>
                        <th>Ke</th>
                        <th class="c">Jumlah</th>
                        <th>Alasan</th>
                        <th>WhatsApp</th>
                        <th>Waktu</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($daftarPengalihan as $pengalihan)
                        @php
                            $dari = $pengalihan->realisasi?->jadwalRute?->kuotaHarian?->pangkalan;
                            $wa = $pengalihan->notifikasiWa->first();
                            $statusWa = $wa === null
                                ? ['mute', 'Belum dikirim']
                                : ($petaWa[$wa->status_kirim] ?? ['mute', $wa->status_kirim]);
                        @endphp
                        <tr>
                            <td>{{ $dari?->kode_pangkalan ?? '-' }}</td>
                            <td>{{ $pengalihan->pangkalanTujuan?->kode_pangkalan ?? '-' }}</td>
                            <td class="c">{{ number_format((int) $pengalihan->jumlah_dialihkan, 0, ',', '.') }}</td>
                            <td>{{ $pengalihan->keterangan ?? '-' }}</td>
                            <td>
                                <span class="{{ $statusWa[0] }}">{{ $statusWa[1] }}</span>
                                @if ($wa !== null)
                                    <div class="mute" style="font-size:12px">{{ $wa->nomor_tujuan }}</div>
                                    @if ($modeManual)
                                        @if ($wa->status_kirim !== 'terkirim')
                                            <a class="btn sec" style="margin-top:4px"
                                                href="{{ $wa->tautanWhatsApp() }}"
                                                target="_blank" rel="noopener noreferrer">
                                                Buka WhatsApp
                                            </a>
                                            <form method="POST" style="display:inline;margin-left:4px"
                                                action="{{ route('admin.pengalihan.notifikasi.terkirim', [
                                                    'pengalihan' => $pengalihan->id_pengalihan,
                                                    'notif' => $wa->id_notif,
                                                ]) }}"
                                                data-konfirmasi="Tandai notifikasi {{ $pengalihan->pangkalanTujuan?->kode_pangkalan }} sebagai terkirim?">
                                                @csrf
                                                <button type="submit" class="link">Tandai terkirim</button>
                                            </form>
                                        @else
                                            <div class="mute" style="font-size:12px">
                                                {{ $wa->waktu_kirim?->locale('id')->translatedFormat('d M H:i') ?? 'Terkirim' }}
                                            </div>
                                        @endif
                                    @elseif ($wa->bisaKirimUlang())
                                        <form method="POST" style="display:inline"
                                            action="{{ route('admin.pengalihan.notifikasi.ulang', [
                                                'pengalihan' => $pengalihan->id_pengalihan,
                                                'notif' => $wa->id_notif,
                                            ]) }}">
                                            @csrf
                                            <button type="submit" class="link">Kirim Ulang</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                            <td>{{ $pengalihan->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '-' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    <script type="application/json" id="data-pengalihan">@json($dataHalaman)</script>
@endsection

@section('skrip')
    <script src="{{ asset('js/pengalihan.js') }}"></script>
@endsection
