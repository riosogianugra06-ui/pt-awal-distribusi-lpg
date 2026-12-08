@extends('layouts.app')

@section('judul', 'Antrian Notifikasi WhatsApp')

@section('content')
    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    @error('jadwal')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror
    @error('notifikasi')
        <div class="err" role="alert">{{ $message }}</div>
    @enderror

    @php
        $petaStatus = [
            'terkirim' => ['pill ok', 'Terkirim'],
            'menunggu' => ['pill warn', 'Belum dikirim'],
            'gagal' => ['pill bad', 'Gagal'],
        ];
        $tanggalTeks = \Illuminate\Support\Carbon::parse($tanggal)->locale('id')->translatedFormat('l, d F Y');
        $belumTerkirim = $antrian['total'] - $antrian['terkirim'];
    @endphp

    <div class="cards">
        <div class="stat"><span>Tanggal</span><b>{{ $tanggalTeks }}</b></div>
        <div class="stat"><span>Total pesan</span><b>{{ $antrian['total'] }}</b></div>
        <div class="stat {{ $belumTerkirim > 0 ? 'warnc' : '' }}">
            <span>Terkirim</span>
            <b>{{ $antrian['terkirim'] }} / {{ $antrian['total'] }}</b>
        </div>
    </div>

    <p class="note" style="margin-top:0">
        Klik <b>Buka WhatsApp</b> pada baris pangkalan. WhatsApp akan terbuka dengan nomor dan isi pesan
        yang sudah terisi; tekan <b>Kirim</b> di aplikasi WhatsApp, lalu kembali ke halaman ini dan tekan
        <b>Tandai terkirim</b>. Kirim bergiliran, jangan menembak puluhan pesan dalam satu menit.
    </p>

    @if ($antrian['belumDisiapkan'] > 0)
        <x-box tipe="warn" judul="Sebagian jadwal belum punya pesan">
            {{ $antrian['belumDisiapkan'] }} jadwal pada tanggal ini belum dibuatkan pesan WhatsApp.
            Buka Jadwal Rute lalu tekan <b>Siapkan Notifikasi WhatsApp</b>.
        </x-box>
    @endif

    @if ($antrian['total'] > 0 && $belumTerkirim > 0)
        <form method="POST"
            action="{{ route('admin.jadwal.notifikasi.terkirim-semua', ['tanggal' => $tanggal]) }}"
            data-konfirmasi="Tandai SEMUA notifikasi tanggal ini sebagai terkirim? Pastikan Anda sudah mengirim pesannya lewat WhatsApp."
            style="margin-bottom:12px">
            @csrf
            <button type="submit" class="btn sec">Tandai Semua Terkirim</button>
        </form>
    @endif

    @forelse ($antrian['perArmada'] as $grup)
        <div class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0;color:var(--navy);font-size:16px">
                {{ $grup['nama_armada'] }}
                <small class="mute" style="font-weight:400">
                    &mdash; Supir: {{ $grup['supir'] ?? 'Belum ditugaskan' }}
                </small>
            </h2>

            <div class="tw">
                <table>
                    <thead>
                    <tr>
                        <th class="c">Urutan</th>
                        <th>Pangkalan</th>
                        <th class="c">Kuota</th>
                        <th>Nomor WhatsApp</th>
                        <th>Status</th>
                        <th class="c">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($grup['baris'] as $baris)
                        @include('admin.jadwal._antrian-baris', ['baris' => $baris])
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        @if ($antrian['tambahan'] === [])
            <div class="box warn">
                <b>Belum ada pesan pada antrian.</b>
                <div class="mute" style="margin-top:4px">
                    Buka halaman Jadwal Rute pada tanggal ini lalu tekan
                    <b>Siapkan Notifikasi WhatsApp</b>.
                </div>
            </div>
        @endif
    @endforelse

    @if ($antrian['tambahan'] !== [])
        <div class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0;color:var(--navy);font-size:16px">Tambahan kuota (pengalihan)</h2>

            <div class="tw">
                <table>
                    <thead>
                    <tr>
                        <th class="c">Urutan</th>
                        <th>Pangkalan</th>
                        <th class="c">Jumlah</th>
                        <th>Nomor WhatsApp</th>
                        <th>Status</th>
                        <th class="c">Aksi</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($antrian['tambahan'] as $baris)
                        @include('admin.jadwal._antrian-baris', ['baris' => $baris])
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <div class="row" style="margin-top:14px">
        <a class="btn sec" href="{{ route('admin.jadwal.index', ['tanggal' => $tanggal]) }}">
            Kembali ke Jadwal Rute
        </a>
    </div>
@endsection
