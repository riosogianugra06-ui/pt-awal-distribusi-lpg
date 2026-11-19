@extends('layouts.app')

@section('judul', 'Audit Log Perubahan Data')

@section('content')
    @php
        $hasilVerifikasi = session('verifikasi');
        $sorotSeq = is_array($hasilVerifikasi) && ! ($hasilVerifikasi['valid'] ?? false)
            ? (int) ($hasilVerifikasi['seq'] ?? 0)
            : null;
        $halamanSekarang = $logs->currentPage();
        $halamanTerakhir = max(1, $logs->lastPage());
    @endphp

    <div class="card">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap;margin-bottom:12px">
            <p class="mute" style="margin:0">Catatan perubahan data penting, terbaru di atas.</p>

            <form method="POST" action="{{ route('pemilik.audit.verifikasi') }}" style="display:inline">
                @csrf
                @foreach (['tanggal', 'dari', 'sampai', 'pengguna', 'tabel', 'aksi'] as $kunciFilter)
                    @if (($filter[$kunciFilter] ?? null) !== null)
                        <input type="hidden" name="{{ $kunciFilter }}" value="{{ $filter[$kunciFilter] }}">
                    @endif
                @endforeach
                @if ($halamanSekarang > 1)
                    <input type="hidden" name="halaman" value="{{ $halamanSekarang }}">
                @endif
                <button class="btn" type="submit">Verifikasi Rantai</button>
            </form>
        </div>

        @if (is_array($hasilVerifikasi))
            @if ($hasilVerifikasi['valid'] ?? false)
                <div class="box ok" role="status">
                    <div>Rantai valid: seluruh {{ (int) ($hasilVerifikasi['count'] ?? 0) }} catatan cocok.</div>
                    <small>Hash tiap baris dihitung dari isi baris dan hash baris sebelumnya.</small>
                </div>
            @else
                <div class="box bad" role="alert">
                    <div>Rantai terputus pada baris #{{ (int) ($hasilVerifikasi['seq'] ?? 0) }}: {{ $hasilVerifikasi['alasan'] ?? 'tidak diketahui' }}</div>
                    <small>Catatan sebelum baris ini masih utuh. Baris yang bermasalah disorot pada tabel di bawah.</small>
                </div>
            @endif
        @endif

        @if ($anchor !== null)
            <div class="box" role="status" style="background:var(--soft);border-color:var(--line);color:var(--navy)">
                <div>Anchor terakhir</div>
                <small class="hash">{{ $anchor }}</small>
            </div>
        @else
            <p class="note">Anchor harian belum dibuat (dijalankan otomatis pukul 23.55).</p>
        @endif

        <form method="GET" action="{{ route('pemilik.audit.index') }}" class="row" style="margin-bottom:14px">
            <label class="f">Tanggal
                <input type="date" name="tanggal" value="{{ $filter['tanggal'] ?? '' }}">
            </label>

            <label class="f">Pengguna
                <select name="pengguna">
                    <option value="">Semua pengguna</option>
                    @foreach ($pengguna as $orang)
                        <option value="{{ $orang->id_user }}" @selected((string) ($filter['pengguna'] ?? '') === (string) $orang->id_user)>
                            {{ $orang->nama }} ({{ $orang->username }})
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="f">Tabel
                <select name="tabel">
                    <option value="">Semua tabel</option>
                    @foreach ($tabel as $opsiTabel)
                        <option value="{{ $opsiTabel['kode'] }}" @selected(($filter['tabel'] ?? '') === $opsiTabel['kode'])>
                            {{ $opsiTabel['label'] }}
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="f">Aksi
                <select name="aksi">
                    <option value="">Semua aksi</option>
                    @foreach ($daftarAksi as $kodeAksi => $labelAksi)
                        <option value="{{ $kodeAksi }}" @selected(($filter['aksi'] ?? '') === $kodeAksi)>
                            {{ $labelAksi }}
                        </option>
                    @endforeach
                </select>
            </label>

            <button class="btn" type="submit">Terapkan</button>
            <a class="btn sec" href="{{ route('pemilik.audit.index') }}">Reset</a>
        </form>

        <div class="tw">
            <table class="tbl">
                <thead>
                <tr>
                    <th>No</th>
                    <th>Waktu</th>
                    <th>Pengguna</th>
                    <th>Tabel</th>
                    <th>Aksi</th>
                    <th>Nilai Lama &rarr; Baru</th>
                    <th>Alasan</th>
                    <th>Hash</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($logs as $log)
                    <tr id="audit-{{ $log->seq }}" class="{{ $sorotSeq !== null && (int) $log->seq === $sorotSeq ? 'sel' : '' }}">
                        <td class="c">{{ $log->seq }}</td>
                        <td>{{ optional($log->waktu)->translatedFormat('d M Y H:i') ?? '—' }}</td>
                        <td>
                            <span @if ($log->user?->username) title="{{ $log->user->username }}" @endif>
                                {{ $log->user?->nama ?? '—' }}
                            </span>
                        </td>
                        <td>{{ $log->tabel_label }}</td>
                        <td>{{ $log->aksi_label }}</td>
                        <td style="white-space:normal;min-width:170px">
                            @if ($log->ringkasan === null)
                                <span class="mute">—</span>
                            @else
                                {{ $log->ringkasan }}
                            @endif
                        </td>
                        <td style="white-space:pre-wrap;min-width:140px">{{ $log->alasan ?? '—' }}</td>
                        <td>
                            <span class="hash" title="{{ $log->hash_sha256 }}">{{ substr($log->hash_sha256, 0, 4) }}&hellip;{{ substr($log->hash_sha256, -2) }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" class="mute">Belum ada catatan audit yang cocok dengan filter.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="row" style="margin-top:10px;align-items:center">
            @if ($halamanSekarang > 1)
                <a class="btn sec sm" href="{{ $urlHalaman($halamanSekarang - 1) }}">&lt; Sebelumnya</a>
            @else
                <button class="btn sec sm" type="button" disabled>&lt; Sebelumnya</button>
            @endif

            <span class="mute">Halaman {{ $halamanSekarang }} dari {{ $halamanTerakhir }} — {{ $logs->total() }} catatan</span>

            @if ($halamanSekarang < $halamanTerakhir)
                <a class="btn sec sm" href="{{ $urlHalaman($halamanSekarang + 1) }}">Berikutnya &gt;</a>
            @else
                <button class="btn sec sm" type="button" disabled>Berikutnya &gt;</button>
            @endif
        </div>

        <p class="note">
            Hash tiap baris = HMAC-SHA256(kunci rahasia, isi baris + hash baris sebelumnya). Perubahan,
            penghapusan, atau penyisipan baris memutus rantai dan terdeteksi pada baris pertama yang tidak
            cocok. Audit log hanya mendeteksi perubahan, tidak mencegahnya. Halaman ini hanya untuk Pemilik.
        </p>
    </div>
@endsection
