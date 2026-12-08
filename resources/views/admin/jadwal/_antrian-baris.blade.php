@php
    $notif = $baris['notif'];
    $status = $petaStatus[$notif->status_kirim] ?? ['mute', $notif->status_kirim];
    $sudahTerkirim = $notif->status_kirim === 'terkirim';
    $aksi = $baris['jenis'] === 'jadwal'
        ? route('admin.jadwal.notifikasi.terkirim', [
            'tanggal' => $tanggal,
            'notif' => $notif->id_notif,
        ])
        : route('admin.pengalihan.notifikasi.terkirim', [
            'pengalihan' => $notif->id_pengalihan,
            'notif' => $notif->id_notif,
        ]);
@endphp
<tr id="notif-{{ $notif->id_notif }}">
    <td class="c">{{ $baris['urutan'] > 0 ? $baris['urutan'] : '—' }}</td>
    <td>
        <b>{{ $baris['kode_pangkalan'] }}</b>
        <div class="mute" style="font-size:12px">{{ $baris['nama_pangkalan'] }}</div>
        <details style="margin-top:4px">
            <summary class="mute" style="font-size:12px;cursor:pointer">Lihat pesan</summary>
            <div class="mute" style="font-size:12px;white-space:pre-wrap">{{ $notif->pesan }}</div>
        </details>
    </td>
    <td class="c">
        {{ number_format($baris['kuota'], 0, ',', '.') }}
        @if ($baris['jenis'] === 'tambahan_kuota')
            <div class="mute" style="font-size:11px">tambahan</div>
        @endif
    </td>
    <td>{{ $notif->nomor_tujuan }}</td>
    <td><span class="{{ $status[0] }}">{{ $status[1] }}</span></td>
    <td class="c">
        @if ($sudahTerkirim)
            <span class="mute" style="font-size:12px">
                {{ $notif->waktu_kirim?->locale('id')->translatedFormat('d M H:i') ?? 'Terkirim' }}
            </span>
        @else
            <a class="btn sec" href="{{ $baris['tautan'] }}" target="_blank" rel="noopener noreferrer">
                Buka WhatsApp
            </a>
            <form method="POST" action="{{ $aksi }}" style="display:inline;margin-left:6px"
                data-konfirmasi="Tandai pesan untuk {{ $baris['kode_pangkalan'] }} sebagai terkirim?">
                @csrf
                <button type="submit" class="link">Tandai terkirim</button>
            </form>
        @endif
    </td>
</tr>
