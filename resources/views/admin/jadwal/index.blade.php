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
                lalu tekan Simpan Urutan.
            </p>

            <div class="row" style="margin-top:14px">
                <button type="submit" class="btn">Simpan Urutan</button>
                @if (Route::has('admin.pembagian.index'))
                    <a class="btn sec" href="{{ route('admin.pembagian.index') }}">Kembali ke Pembagian Kuota</a>
                @endif
            </div>

            <p class="note">
                Rute dibentuk otomatis dari hasil pembagian kuota. Status WhatsApp ditampilkan dari
                notifikasi yang sudah ada. Jadwal yang sudah punya realisasi atau notifikasi terkirim
                tidak diubah saat pembagian berikutnya.
            </p>
        </form>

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
@endsection

@section('skrip')
    <script src="{{ asset('js/jadwal-rute.js') }}"></script>
@endsection
