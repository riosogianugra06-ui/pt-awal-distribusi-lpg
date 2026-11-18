@php
    $petaStatus = [
        'dikonfirmasi' => ['pill ok', 'Dikonfirmasi'],
        'dikoreksi' => ['pill warn', 'Dikoreksi'],
    ];
@endphp

<div class="tw">
    <table>
        <thead>
        <tr>
            <th>Pangkalan</th>
            <th>Armada / Supir</th>
            <th class="c">Kuota</th>
            <th class="c">Terkirim</th>
            <th class="c">Sisa</th>
            <th>Status</th>
            <th>Waktu</th>
            <th class="c">Aksi</th>
        </tr>
        </thead>
        <tbody>
        @forelse ($daftarRealisasi as $realisasi)
            @php
                $jadwal = $realisasi->jadwalRute;
                $kuota = $jadwal?->kuotaHarian;
                $pangkalan = $kuota?->pangkalan;
                $armada = $jadwal?->armada;
                $status = $petaStatus[$realisasi->status] ?? ['mute', $realisasi->status];
                $sudahDialihkan = (int) $realisasi->pengalihan->sum('jumlah_dialihkan');
            @endphp
            <tr>
                <td>
                    <b class="kode-pangkalan">{{ $pangkalan?->kode_pangkalan ?? '-' }}</b>
                    <div class="mute" style="font-size:12px">{{ $pangkalan?->nama_pangkalan ?? '' }}</div>
                </td>
                <td>
                    {{ $armada?->nopol ?? '-' }}
                    <div class="mute" style="font-size:12px">{{ $armada?->supir?->nama ?? 'Belum ditugaskan' }}</div>
                </td>
                <td class="c">{{ number_format((int) ($kuota?->kuota_tabung ?? 0), 0, ',', '.') }}</td>
                <td class="c">{{ number_format((int) $realisasi->tabung_terkirim, 0, ',', '.') }}</td>
                <td class="c">
                    <span class="{{ (int) $realisasi->sisa_kuota > 0 ? 'warn' : '' }}">
                        {{ number_format((int) $realisasi->sisa_kuota, 0, ',', '.') }}
                    </span>
                    @if ($sudahDialihkan > 0)
                        <div class="mute" style="font-size:12px">
                            Dialihkan: {{ number_format($sudahDialihkan, 0, ',', '.') }}
                        </div>
                    @endif
                </td>
                <td><span class="{{ $status[0] }}">{{ $status[1] }}</span></td>
                <td>{{ $realisasi->waktu_konfirmasi?->locale('id')->translatedFormat('d M Y H:i') ?? '-' }}</td>
                <td class="c">
                    <button type="button" class="link" data-buka="koreksi-{{ $realisasi->id_realisasi }}">
                        Koreksi
                    </button>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8" class="mute">Belum ada realisasi pada tanggal ini.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

<p class="note">
    Koreksi wajib disertai alasan. Sisa dihitung ulang dari kuota terjadwal dan tidak boleh
    lebih kecil dari jumlah yang sudah dialihkan.
</p>

@foreach ($daftarRealisasi as $realisasi)
    @php
        $jadwal = $realisasi->jadwalRute;
        $kuota = (int) ($jadwal?->kuotaHarian?->kuota_tabung ?? 0);
        $pangkalan = $jadwal?->kuotaHarian?->pangkalan;
        $sudahDialihkan = (int) $realisasi->pengalihan->sum('jumlah_dialihkan');
    @endphp
    <dialog id="koreksi-{{ $realisasi->id_realisasi }}">
        <form method="POST" action="{{ route('admin.realisasi.koreksi', $realisasi) }}"
            data-konfirmasi="Simpan koreksi realisasi {{ $pangkalan?->kode_pangkalan ?? '' }}?">
            @csrf
            @method('PUT')

            <p style="margin-top:0">
                <b>Koreksi realisasi {{ $pangkalan?->kode_pangkalan ?? '-' }}</b>
            </p>
            <p class="mute" style="margin-top:0">
                Kuota {{ number_format($kuota, 0, ',', '.') }} tabung.
                Sudah dialihkan {{ number_format($sudahDialihkan, 0, ',', '.') }} tabung.
            </p>

            <label class="f">Tabung terkirim
                <input type="number" name="terkirim" min="0" max="{{ $kuota }}"
                    value="{{ (int) $realisasi->tabung_terkirim }}" required>
            </label>

            <label class="f" style="margin-top:10px">Alasan (wajib)
                <textarea name="alasan" rows="2" required></textarea>
            </label>

            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:10px">
                <button class="btn sec" type="button" data-batal="koreksi-{{ $realisasi->id_realisasi }}">Batal</button>
                <button class="btn" type="submit">Simpan Koreksi</button>
            </div>
        </form>
    </dialog>
@endforeach
