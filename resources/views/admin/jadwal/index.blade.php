@extends('layouts.app')

@section('judul', 'Penjadwalan Rute Harian')

@section('content')
    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    @error('jadwal')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror

    @if ($daftarArmada->isEmpty())
        <x-box tipe="warn" judul="Belum ada armada aktif">
            Tambahkan armada dan supir pada Data Master terlebih dahulu, lalu kembali ke halaman ini.
        </x-box>

        <a class="btn" href="{{ route('admin.pangkalan.index') }}">Buka Data Master</a>
    @else
        <form method="GET" action="{{ route('admin.jadwal.index') }}" class="row" data-filter-jadwal>
            <label class="f">Tanggal
                <select name="tanggal" data-filter-tanggal>
                    @foreach ($opsiTanggal as $opsi)
                        <option value="{{ $opsi }}" @selected($opsi === $tanggal)>
                            {{ \Illuminate\Support\Carbon::parse($opsi)->locale('id')->translatedFormat('d M Y') }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="f">Armada
                <select name="armada" data-filter-armada>
                    @foreach ($daftarArmada as $armada)
                        <option value="{{ $armada->id_armada }}"
                            @selected((int) $armada->id_armada === (int) $pilihanArmada->id_armada)>
                            {{ $armada->nama_armada }}
                        </option>
                    @endforeach
                </select>
            </label>

            <div class="f">
                Supir
                <p style="margin:4px 0 12px">
                    {{ $pilihanArmada->supir->nama ?? 'Belum ditugaskan' }}
                    @if ($pilihanArmada->area)
                        <span class="mute">&mdash; Area layanan: {{ $pilihanArmada->area }}</span>
                    @else
                        <span class="mute">&mdash; Area layanan: semua area</span>
                    @endif
                </p>
            </div>

            <noscript>
                <button type="submit" class="btn sec">Tampilkan</button>
            </noscript>
        </form>

        <div class="row" style="margin-bottom:10px">
            <form method="POST" action="{{ route('admin.jadwal.notifikasi', ['tanggal' => $tanggal]) }}">
                @csrf
                <input type="hidden" name="id_armada" value="{{ $pilihanArmada->id_armada }}">
                <button type="submit" class="btn"
                    data-konfirmasi="{{ $modeManual
                        ? 'Siapkan pesan WhatsApp untuk armada ini? Pesan tidak dikirim otomatis; Anda membukanya lewat tautan wa.me.'
                        : 'Kirim notifikasi WhatsApp untuk armada ini?' }}">
                    {{ $modeManual ? 'Siapkan Notifikasi WhatsApp' : 'Kirim Notifikasi' }}
                </button>
            </form>

            <form method="POST" action="{{ route('admin.jadwal.notifikasi.semua', ['tanggal' => $tanggal]) }}">
                @csrf
                <button type="submit" class="btn sec"
                    data-konfirmasi="{{ $modeManual
                        ? 'Siapkan pesan WhatsApp untuk semua armada pada tanggal ini?'
                        : 'Kirim notifikasi WhatsApp ke semua armada pada tanggal ini?' }}">
                    {{ $modeManual ? 'Siapkan Semua Armada' : 'Kirim Notifikasi Semua Armada' }}
                </button>
            </form>

            @if ($modeManual)
                <a class="btn sec" href="{{ route('admin.jadwal.antrian', ['tanggal' => $tanggal]) }}">
                    Antrian WhatsApp
                </a>
            @endif
        </div>

        @if ($modeManual)
            <p class="note" style="margin:0 0 10px">
                Mode manual: setelah pesan disiapkan, buka <b>Antrian WhatsApp</b>, klik
                <b>Buka WhatsApp</b>, kirim dari aplikasi WhatsApp Anda, lalu tekan
                <b>Tandai terkirim</b>.
            </p>
        @endif

        <form id="form-jadwal" method="POST" action="{{ route('admin.jadwal.simpan', ['tanggal' => $tanggal]) }}">
            @csrf
            <input type="hidden" name="id_armada" value="{{ $pilihanArmada->id_armada }}">

            <div class="tw">
                <table id="tabel-jadwal">
                    <thead>
                    <tr>
                        <th class="c">Urutan</th>
                        <th>Pangkalan</th>
                        <th class="c">Area</th>
                        <th class="c">Kuota</th>
                        <th>Status WhatsApp</th>
                        <th class="c">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($rute as $indeks => $jadwal)
                        @php
                            $kuota = $jadwal->kuotaHarian;
                            $info = $infoNotifikasi[$jadwal->id_jadwal] ?? null;
                            $notif = $info['notif'] ?? null;
                            $kuotaBerubah = (bool) ($info['kuota_berubah'] ?? false);
                            $bisaKirimUlang = (bool) ($info['bisa_kirim_ulang'] ?? false);
                            $petaStatus = [
                                'terkirim' => ['pill ok', 'Terkirim'],
                                'menunggu' => $modeManual
                                    ? ['pill warn', 'Belum dikirim']
                                    : ['pill warn', 'Menunggu'],
                                'gagal' => ['pill bad', 'Gagal'],
                            ];
                            $status = $notif === null
                                ? ['mute', 'Belum dikirim']
                                : ($petaStatus[$notif->status_kirim] ?? ['mute', $notif->status_kirim]);
                        @endphp
                        <tr data-baris-jadwal
                            data-id-jadwal="{{ $jadwal->id_jadwal }}"
                            data-status-kirim="{{ $notif?->status_kirim ?? '' }}">
                            <td class="c">
                                <span data-urutan>{{ $indeks + 1 }}</span>
                                <input type="hidden" name="kuota[]" value="{{ $jadwal->id_kuota }}">
                            </td>
                            <td>
                                <b class="kode-pangkalan">{{ $kuota->pangkalan->kode_pangkalan }}</b>
                                <div class="mute" style="font-size:12px">{{ $kuota->pangkalan->nama_pangkalan }}</div>
                            </td>
                            <td class="c">{{ $kuota->pangkalan->area }}</td>
                            <td class="c">{{ number_format($kuota->kuota_tabung, 0, ',', '.') }}</td>
                            <td>
                                <span class="{{ $status[0] }}" data-status-pill>{{ $status[1] }}</span>
                                <small class="warn" data-kuota-berubah @if (! $kuotaBerubah) hidden @endif>
                                    Kuota berubah setelah notifikasi
                                </small>
                            </td>
                            <td class="c">
                                <button type="button" class="link" data-naik
                                    aria-label="Naikkan {{ $kuota->pangkalan->kode_pangkalan }}">&uarr;</button>
                                <button type="button" class="link" data-turun
                                    aria-label="Turunkan {{ $kuota->pangkalan->kode_pangkalan }}">&darr;</button>
                                @if ($notif !== null && ! $modeManual)
                                    <button type="submit" class="link" data-kirim-ulang
                                        form="form-ulang-{{ $notif->id_notif }}"
                                        @if (! $bisaKirimUlang) hidden @endif>
                                        Kirim Ulang
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="mute">Belum ada kuota pada rute ini.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>


            <div class="row" style="margin-top:14px">
                <button type="submit" class="btn">Simpan Urutan</button>
                @if (Route::has('admin.pembagian.index'))
                    <a class="btn sec" href="{{ route('admin.pembagian.index') }}">Kembali ke Pembagian Kuota</a>
                @endif
            </div>

        </form>

        @foreach ($rute as $jadwal)
            @php $notifUlang = $infoNotifikasi[$jadwal->id_jadwal]['notif'] ?? null; @endphp
            @if ($notifUlang !== null)
                <form id="form-ulang-{{ $notifUlang->id_notif }}" method="POST"
                    action="{{ route('admin.jadwal.notifikasi.ulang', [
                        'tanggal' => $tanggal,
                        'notif' => $notifUlang->id_notif,
                    ]) }}" hidden>
                    @csrf
                </form>
            @endif
        @endforeach

        @foreach ($belumTerjadwal as $area => $daftarKuota)
            <div class="box warn">
                <div>{{ $area !== '' ? $area : 'Tanpa area' }} belum punya armada</div>
                <small>
                    Pangkalan berikut belum masuk rute mana pun. Pilih armada aktif untuk menugaskannya
                    secara manual; server hanya menerima kuota yang belum terjadwal.
                </small>

                <div class="tw" style="margin-top:8px">
                    <table>
                        <thead>
                        <tr>
                            <th>Pangkalan</th>
                            <th class="c">Kuota</th>
                            <th>Armada</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($daftarKuota as $kuota)
                            <tr>
                                <td>
                                    <b class="kode-pangkalan">{{ $kuota->pangkalan->kode_pangkalan }}</b>
                                    <div class="mute" style="font-size:12px">{{ $kuota->pangkalan->nama_pangkalan }}</div>
                                </td>
                                <td class="c">{{ number_format($kuota->kuota_tabung, 0, ',', '.') }}</td>
                                <td>
                                    <form method="POST"
                                        action="{{ route('admin.jadwal.manual', ['tanggal' => $tanggal]) }}"
                                        class="row">
                                        @csrf
                                        <input type="hidden" name="id_kuota" value="{{ $kuota->id_kuota }}">
                                        <select name="id_armada"
                                            aria-label="Armada untuk {{ $kuota->pangkalan->kode_pangkalan }}">
                                            @foreach ($daftarArmada as $armada)
                                                <option value="{{ $armada->id_armada }}">
                                                    {{ $armada->nama_armada }}@if ($armada->area) &mdash; {{ $armada->area }}@endif
                                                </option>
                                            @endforeach
                                        </select>
                                        <button type="submit" class="btn sec">Tugaskan</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @endif

    <script type="application/json" id="data-jadwal">@json($dataHalaman)</script>
@endsection

@section('skrip')
    <script src="{{ asset('js/jadwal-rute.js') }}"></script>
@endsection
