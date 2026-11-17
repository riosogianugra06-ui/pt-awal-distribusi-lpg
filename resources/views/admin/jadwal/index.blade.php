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
                            $notif = $jadwal->notifikasiWa->first();
                            $waTerkirim = $jadwal->notifikasiWa->contains(
                                static fn ($barisNotif) => $barisNotif->status_kirim === 'terkirim'
                            );
                            $bolehHapus = $jadwal->realisasi === null && ! $waTerkirim;
                            $alasanTidakHapus = $jadwal->realisasi !== null
                                ? 'Jadwal sudah punya realisasi.'
                                : ($waTerkirim ? 'Notifikasi WhatsApp sudah terkirim.' : null);
                        @endphp
                        <tr data-baris-jadwal>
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
                                @if ($notif !== null)
                                    <x-status tipe="kirim" :nilai="$notif->status_kirim" bentuk="pill" />
                                @else
                                    <span class="mute">Belum dikirim</span>
                                @endif
                            </td>
                            <td class="c">
                                <button type="button" class="link" data-naik
                                    aria-label="Naikkan {{ $kuota->pangkalan->kode_pangkalan }}">&uarr;</button>
                                <button type="button" class="link" data-turun
                                    aria-label="Turunkan {{ $kuota->pangkalan->kode_pangkalan }}">&darr;</button>
                                @if ($bolehHapus)
                                    <button type="submit" class="link red"
                                        form="hapus-jadwal-{{ $jadwal->id_jadwal }}"
                                        data-konfirmasi="Hapus {{ $kuota->pangkalan->kode_pangkalan }} dari rute? Kuota akan kembali tersedia."
                                        aria-label="Hapus {{ $kuota->pangkalan->kode_pangkalan }} dari rute">
                                        Hapus dari rute
                                    </button>
                                @else
                                    <button type="button" class="link" disabled
                                        title="{{ $alasanTidakHapus }}"
                                        aria-label="Hapus {{ $kuota->pangkalan->kode_pangkalan }} dari rute">
                                        Hapus dari rute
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

            <p class="note">
                Urutan 1 adalah kunjungan pertama. Gunakan panah naik/turun untuk mengatur urutan,
                lalu tekan Simpan Jadwal.
            </p>

            <div class="row">
                <b>Kuota tersedia{{ $pilihanArmada->area ? ' — '.$pilihanArmada->area : '' }}</b>
                <span class="mute">Hanya kuota &gt; 0 yang belum masuk rute mana pun.</span>
            </div>

            @if (! $pilihanArmada->area)
                <p class="note">
                    Armada ini belum memiliki area layanan; semua area ditampilkan. Atur area di Data Master.
                </p>
            @endif

            @if ($tersedia->isEmpty())
                <p class="mute">Tidak ada kuota yang bisa ditambahkan pada tanggal ini.</p>
            @else
                <div class="tw batasi-tinggi">
                    <table>
                        <thead>
                        <tr>
                            <th class="c">Pilih</th>
                            <th>Pangkalan</th>
                            <th class="c">Area</th>
                            <th class="c">Kuota</th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($tersedia as $kuota)
                            <tr>
                                <td class="c">
                                    <input type="checkbox" name="tambah[]" value="{{ $kuota->id_kuota }}"
                                        aria-label="Tambahkan {{ $kuota->pangkalan->kode_pangkalan }}">
                                </td>
                                <td>
                                    <b class="kode-pangkalan">{{ $kuota->pangkalan->kode_pangkalan }}</b>
                                    <div class="mute" style="font-size:12px">{{ $kuota->pangkalan->nama_pangkalan }}</div>
                                </td>
                                <td class="c">{{ $kuota->pangkalan->area }}</td>
                                <td class="c">{{ number_format($kuota->kuota_tabung, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="row" style="margin-top:14px">
                <button type="submit" class="btn">Simpan Jadwal</button>
                @if (Route::has('admin.pembagian.index'))
                    <a class="btn sec" href="{{ route('admin.pembagian.index') }}">Kembali ke Pembagian Kuota</a>
                @endif
            </div>

            <p class="note">
                Status WhatsApp ditampilkan dari notifikasi yang sudah ada. Tombol kirim notifikasi
                dibuat pada langkah 3.1. Jadwal yang sudah punya realisasi atau notifikasi terkirim
                tidak bisa dihapus dari rute.
            </p>
        </form>

        {{-- Form hapus terpisah agar tidak bersarang di form jadwal utama. --}}
        @foreach ($rute as $jadwal)
            <form id="hapus-jadwal-{{ $jadwal->id_jadwal }}" method="POST"
                action="{{ route('admin.jadwal.hapus', ['tanggal' => $tanggal, 'jadwal' => $jadwal->id_jadwal]) }}"
                hidden>
                @csrf
            </form>
        @endforeach
    @endif
@endsection

@section('skrip')
    <script src="{{ asset('js/jadwal-rute.js') }}"></script>
@endsection
