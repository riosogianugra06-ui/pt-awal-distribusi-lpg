@extends('layouts.app')

@section('judul', 'Data Master')

@section('content')
    @php
        // Tab aktif: old('_form') dipakai agar form yang gagal validasi kembali
        // terbuka pada tab yang benar, meskipun halaman sebelumnya tanpa ?tab.
        $formDariOld = old('_form');
        $tabAktif = in_array($formDariOld, ['pangkalan', 'supir', 'armada', 'pengambilan'], true)
            ? $formDariOld
            : (in_array($tab, ['pangkalan', 'supir', 'armada', 'pengambilan'], true) ? $tab : 'pangkalan');

        $q = (string) request('q', '');
        $filterArea = (string) request('area', '');

        // Data yang sedang diubah. Sumbernya: ?ubah=<id> pada tab yang aktif,
        // atau _id dari old() setelah validasi gagal.
        $idUbah = $formDariOld !== null
            ? (filled(old('_id')) ? (int) old('_id') : null)
            : (request()->filled('ubah') ? (int) request('ubah') : null);

        $pangkalanForm = null;
        $supirForm = null;
        $armadaForm = null;

        if ($idUbah !== null && $tabAktif === 'pangkalan') {
            $pangkalanForm = \App\Models\Pangkalan::query()->find($idUbah);
        }
        if ($idUbah !== null && $tabAktif === 'supir') {
            $supirForm = \App\Models\User::query()->where('role', 'supir')->find($idUbah);
        }
        if ($idUbah !== null && $tabAktif === 'armada') {
            $armadaForm = \App\Models\Armada::query()->find($idUbah);
        }

        $tambah = request()->boolean('tambah');
        $formPangkalan = $tabAktif === 'pangkalan' && ($formDariOld === 'pangkalan' || $pangkalanForm !== null || $tambah);
        $formSupir = $tabAktif === 'supir' && ($formDariOld === 'supir' || $supirForm !== null || $tambah);
        $formArmada = $tabAktif === 'armada' && ($formDariOld === 'armada' || $armadaForm !== null || $tambah);

        // Area layanan armada hanya dari pangkalan aktif (sama dengan aturan
        // validasi ArmadaRequest).
        $areaArmada = \App\Models\Pangkalan::query()
            ->where('status', 'aktif')
            ->whereNotNull('area')
            ->where('area', '!=', '')
            ->distinct()
            ->orderBy('area')
            ->pluck('area');

        $areaArmadaTerpilih = old('area', $armadaForm?->area);
        if ($areaArmadaTerpilih && ! $areaArmada->contains($areaArmadaTerpilih)) {
            $areaArmada->push($areaArmadaTerpilih);
        }

        $idSupirTerpilih = old('id_supir', $armadaForm?->id_supir);
        $idSupirTerpakai = $armada
            ->filter(static function ($item) use ($armadaForm) {
                if ($item->id_supir === null) {
                    return false;
                }

                return $armadaForm === null || (int) $item->id_armada !== (int) $armadaForm->id_armada;
            })
            ->pluck('id_supir')
            ->map(static fn ($id) => (int) $id)
            ->all();

        $armadaPerSupir = $armada
            ->filter(static fn ($item) => $item->id_supir !== null)
            ->keyBy(static fn ($item) => (int) $item->id_supir);

        $urlHalaman = static function (int $halaman) use ($q, $filterArea) {
            $parameter = ['tab' => 'pangkalan', 'page' => $halaman];
            if ($q !== '') {
                $parameter['q'] = $q;
            }
            if ($filterArea !== '') {
                $parameter['area'] = $filterArea;
            }

            return route('admin.pangkalan.index', $parameter);
        };

        $urlUbah = static function ($item) use ($q, $filterArea) {
            $parameter = ['tab' => 'pangkalan', 'ubah' => $item->id_pangkalan];
            if ($q !== '') {
                $parameter['q'] = $q;
            }
            if ($filterArea !== '') {
                $parameter['area'] = $filterArea;
            }
            if (request()->filled('page')) {
                $parameter['page'] = request('page');
            }

            return route('admin.pangkalan.index', $parameter);
        };

        $dataHalaman = [
            'pangkalan' => $pangkalanForm === null ? null : [
                'frekuensi_kirim' => (int) $pangkalanForm->frekuensi_kirim,
                'pangkalan_besar' => (bool) $pangkalanForm->pangkalan_besar,
            ],
        ];
    @endphp

    @if (session('status'))
        <div class="ok" role="status" style="margin-bottom:10px">{{ session('status') }}</div>
    @endif

    <div class="tabs" role="tablist" aria-label="Jenis data master">
        <a class="{{ $tabAktif === 'pangkalan' ? 'on' : '' }}"
            href="{{ route('admin.pangkalan.index', ['tab' => 'pangkalan']) }}" role="tab"
            @if ($tabAktif === 'pangkalan') aria-selected="true" @endif>
            Pangkalan
        </a>
        <a class="{{ $tabAktif === 'supir' ? 'on' : '' }}"
            href="{{ route('admin.pangkalan.index', ['tab' => 'supir']) }}" role="tab"
            @if ($tabAktif === 'supir') aria-selected="true" @endif>
            Supir
        </a>
        <a class="{{ $tabAktif === 'armada' ? 'on' : '' }}"
            href="{{ route('admin.pangkalan.index', ['tab' => 'armada']) }}" role="tab"
            @if ($tabAktif === 'armada') aria-selected="true" @endif>
            Armada
        </a>
        <a class="{{ $tabAktif === 'pengambilan' ? 'on' : '' }}"
            href="{{ route('admin.pangkalan.index', ['tab' => 'pengambilan']) }}" role="tab"
            @if ($tabAktif === 'pengambilan') aria-selected="true" @endif>
            Pengambilan Awal
        </a>
    </div>

    @if ($tabAktif === 'pangkalan')
        <form method="GET" action="{{ route('admin.pangkalan.index') }}" class="row" role="search">
            <input type="hidden" name="tab" value="pangkalan">

            <label class="f">Cari kode/nama
                <input type="text" name="q" value="{{ $q }}" placeholder="Cari pangkalan"
                    autocomplete="off" style="min-width:210px">
            </label>

            <label class="f">Area
                <select name="area">
                    <option value="">Semua area</option>
                    @foreach ($areas as $area)
                        <option value="{{ $area }}" @selected($filterArea === $area)>{{ $area }}</option>
                    @endforeach
                </select>
            </label>

            <button type="submit" class="btn sec">Cari</button>

            <a class="btn"
                href="{{ route('admin.pangkalan.index', ['tab' => 'pangkalan', 'tambah' => 1, 'q' => $q ?: null, 'area' => $filterArea ?: null]) }}">
                + Tambah Pangkalan
            </a>
        </form>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Kode</th>
                    <th>Nama</th>
                    <th>Area</th>
                    <th>No. WhatsApp</th>
                    <th class="r">Indeks terbaru</th>
                    <th class="c">Frekuensi/minggu</th>
                    <th class="r">Kontrak bulanan</th>
                    <th>Besar</th>
                    <th>Status</th>
                    <th class="c">Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($pangkalan as $item)
                    @php $indeksItem = $indeksPangkalan->get($item->id_pangkalan); @endphp
                    <tr>
                        <td><b>{{ $item->kode_pangkalan }}</b></td>
                        <td>{{ $item->nama_pangkalan }}</td>
                        <td>{{ $item->area }}</td>
                        <td>{{ $item->no_wa }}</td>
                        <td class="r">
                            @if ($indeksItem === null || $indeksItem->indeks === null)
                                <span class="mute">Belum ada</span>
                            @else
                                {{ number_format((float) $indeksItem->indeks, 6, ',', '.') }}
                                <div><small class="mute">{{ $indeksItem->bulan->translatedFormat('M Y') }}</small></div>
                            @endif
                        </td>
                        <td class="c">{{ (int) $item->frekuensi_kirim }}</td>
                        <td class="r">
                            @if ($item->kontrak_bulanan === null)
                                <span class="mute">&mdash;</span>
                            @else
                                {{ number_format((int) $item->kontrak_bulanan, 0, ',', '.') }}
                            @endif
                        </td>
                        <td>
                            @if ($item->pangkalan_besar)
                                <span class="pill warn" title="Pangkalan besar: dikecualikan dari batas standar">Besar</span>
                            @else
                                <span class="mute">&mdash;</span>
                            @endif
                        </td>
                        <td>
                            <span class="pill {{ $item->status === 'aktif' ? 'ok' : 'warn' }}">
                                {{ $item->status === 'aktif' ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="c">
                            <a class="link" href="{{ $urlUbah($item) }}">Ubah</a>
                            <form method="POST" action="{{ route('admin.pangkalan.destroy', $item) }}"
                                style="display:inline"
                                data-konfirmasi="Hapus {{ $item->nama_pangkalan }}? Data yang punya riwayat akan dinonaktifkan.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link red">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="mute">Tidak ada data pangkalan.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($pangkalan->hasPages())
            <div class="row" style="margin-top:10px;align-items:center">
                @if ($pangkalan->onFirstPage())
                    <button type="button" class="btn sec sm" disabled>&lsaquo; Sebelumnya</button>
                @else
                    <a class="btn sec sm" href="{{ $urlHalaman($pangkalan->currentPage() - 1) }}">&lsaquo; Sebelumnya</a>
                @endif

                <span class="mute">
                    Halaman {{ $pangkalan->currentPage() }} dari {{ $pangkalan->lastPage() }}
                    &middot; {{ number_format($pangkalan->total(), 0, ',', '.') }} data
                </span>

                @if ($pangkalan->hasMorePages())
                    <a class="btn sec sm" href="{{ $urlHalaman($pangkalan->currentPage() + 1) }}">Berikutnya &rsaquo;</a>
                @else
                    <button type="button" class="btn sec sm" disabled>Berikutnya &rsaquo;</button>
                @endif
            </div>
        @endif

        @if ($formPangkalan)
            @php
                $judulForm = $pangkalanForm === null ? 'Tambah Pangkalan' : 'Ubah Pangkalan';
                $aksiForm = $pangkalanForm === null
                    ? route('admin.pangkalan.store')
                    : route('admin.pangkalan.update', $pangkalanForm);
                $indeksForm = $pangkalanForm === null
                    ? null
                    : $indeksPangkalan->get($pangkalanForm->id_pangkalan);
            @endphp

            <form id="form-pangkalan" method="POST" action="{{ $aksiForm }}" class="card"
                style="margin-top:16px;background:#f6f8fb">
                @csrf
                @if ($pangkalanForm !== null)
                    @method('PUT')
                @endif
                <input type="hidden" name="_form" value="pangkalan">
                <input type="hidden" name="_id"
                    value="{{ $pangkalanForm?->id_pangkalan }}">

                <b style="color:var(--navy);font-size:16px">{{ $judulForm }}</b>

                <div class="row" style="margin-top:12px">
                    <label class="f">Kode pangkalan
                        <input type="text" name="kode_pangkalan" value="{{ old('kode_pangkalan', $pangkalanForm?->kode_pangkalan) }}"
                            placeholder="PKL-001" maxlength="10" required>
                        @error('kode_pangkalan')<small class="bad">{{ $message }}</small>@enderror
                    </label>

                    <label class="f" style="flex:1;min-width:220px">Nama pangkalan
                        <input type="text" name="nama_pangkalan" value="{{ old('nama_pangkalan', $pangkalanForm?->nama_pangkalan) }}"
                            maxlength="150" required>
                        @error('nama_pangkalan')<small class="bad">{{ $message }}</small>@enderror
                    </label>

                    <label class="f">Area
                        <input type="text" name="area" value="{{ old('area', $pangkalanForm?->area) }}"
                            list="daftar-area" maxlength="50" required>
                        @error('area')<small class="bad">{{ $message }}</small>@enderror
                    </label>

                    <label class="f">No. WhatsApp
                        <input type="text" name="no_wa" value="{{ old('no_wa', $pangkalanForm?->no_wa) }}"
                            placeholder="08xx-xxxx-xxxx" maxlength="20" required>
                        @error('no_wa')<small class="bad">{{ $message }}</small>@enderror
                    </label>
                </div>

                <datalist id="daftar-area">
                    @foreach ($areas as $area)
                        <option value="{{ $area }}"></option>
                    @endforeach
                </datalist>

                <div class="row">
                    <label class="f" style="flex:1;min-width:260px">Alamat
                        <textarea name="alamat" rows="2">{{ old('alamat', $pangkalanForm?->alamat) }}</textarea>
                        @error('alamat')<small class="bad">{{ $message }}</small>@enderror
                    </label>
                </div>

                <div class="row">
                    <label class="f">Kontrak bulanan
                        <input type="number" name="kontrak_bulanan" min="0" step="1"
                            value="{{ old('kontrak_bulanan', $pangkalanForm?->kontrak_bulanan) }}">
                        @error('kontrak_bulanan')<small class="bad">{{ $message }}</small>@enderror
                    </label>

                    <div class="f" style="flex:1;min-width:260px">Indeks (otomatis)
                        <div class="note" style="margin:0;font-weight:400">
                            @if ($indeksForm !== null && $indeksForm->indeks !== null)
                                <b>Indeks {{ $indeksForm->bulan->translatedFormat('F Y') }}:</b>
                                {{ number_format((float) $indeksForm->indeks, 6, ',', '.') }}
                                <small class="mute">
                                    (otomatis dari {{ $indeksForm->periode_dari->translatedFormat('M') }}–{{ $indeksForm->periode_sampai->translatedFormat('M Y') }})
                                </small>
                            @else
                                Belum ada data pengambilan.
                            @endif
                        </div>
                        <small class="mute" style="font-weight:400">
                            Indeks dihitung otomatis setiap tanggal 1 dari pengambilan tiga bulan kalender sebelumnya.
                        </small>
                    </div>

                    <label class="f">Frekuensi kirim/minggu
                        <select name="frekuensi_kirim" id="p-frekuensi">
                            @for ($i = 1; $i <= 7; $i++)
                                <option value="{{ $i }}"
                                    @selected((int) old('frekuensi_kirim', $pangkalanForm?->frekuensi_kirim ?? 2) === $i)>
                                    {{ $i }}
                                </option>
                            @endfor
                        </select>
                        @error('frekuensi_kirim')<small class="bad">{{ $message }}</small>@enderror
                    </label>

                    <label class="f">Status
                        <select name="status">
                            @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $nilai => $label)
                                <option value="{{ $nilai }}"
                                    @selected(old('status', $pangkalanForm?->status ?? 'aktif') === $nilai)>
                                    {{ $label }}
                                </option>
                            @endforeach
                        </select>
                        @error('status')<small class="bad">{{ $message }}</small>@enderror
                    </label>
                </div>

                <label class="chk">
                    <input type="hidden" name="pangkalan_besar" value="0">
                    <input type="checkbox" name="pangkalan_besar" id="p-besar" value="1"
                        @checked((bool) old('pangkalan_besar', $pangkalanForm?->pangkalan_besar ?? false))>
                    <span>Pangkalan besar (kebijakan khusus perusahaan; dikecualikan dari batas 125/hari dan 2.900/bulan)</span>
                </label>

                @if ($pangkalanForm !== null)
                    <div data-alasan-wrap @if (! $errors->has('alasan') && ! old('alasan')) hidden @endif>
                        <label class="f" style="margin-top:8px">Alasan
                            <textarea name="alasan" id="p-alasan" rows="2"
                                @if ($errors->has('alasan') || old('alasan')) required @endif
                                placeholder="Wajib bila frekuensi kirim atau penanda pangkalan besar berubah">{{ old('alasan') }}</textarea>
                            @error('alasan')<small class="bad">{{ $message }}</small>@enderror
                            <small class="mute" style="font-weight:400">
                                Perubahan frekuensi kirim atau penanda besar wajib disertai alasan dan dicatat pada audit log.
                            </small>
                        </label>
                    </div>
                @endif

                <div class="row" style="margin-bottom:0;margin-top:12px">
                    <button type="submit" class="btn">Simpan</button>
                    <a class="btn sec"
                        href="{{ route('admin.pangkalan.index', ['tab' => 'pangkalan', 'q' => $q ?: null, 'area' => $filterArea ?: null]) }}">
                        Batal
                    </a>
                </div>
            </form>
        @endif
    @elseif ($tabAktif === 'supir')
        <div class="row">
            <a class="btn" href="{{ route('admin.pangkalan.index', ['tab' => 'supir', 'tambah' => 1]) }}">
                + Tambah Supir
            </a>
        </div>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>No. telepon</th>
                    <th>Armada dipegang</th>
                    <th>Status</th>
                    <th class="c">Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($supir as $item)
                    @php $armadaSupir = $armadaPerSupir->get((int) $item->id_user); @endphp
                    <tr>
                        <td>{{ $item->nama }}</td>
                        <td>{{ $item->username }}</td>
                        <td>{{ $item->no_telepon ?? '-' }}</td>
                        <td>{{ $armadaSupir?->nama_armada ?? 'Belum ditugaskan' }}</td>
                        <td>
                            <span class="pill {{ $item->status === 'aktif' ? 'ok' : 'warn' }}">
                                {{ $item->status === 'aktif' ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="c">
                            <a class="link"
                                href="{{ route('admin.pangkalan.index', ['tab' => 'supir', 'ubah' => $item->id_user]) }}">
                                Ubah
                            </a>
                            <form method="POST" action="{{ route('admin.supir.destroy', $item) }}"
                                style="display:inline"
                                data-konfirmasi="Hapus {{ $item->nama }}? Data yang punya riwayat akan dinonaktifkan.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link red">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="mute">Belum ada data supir.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($formSupir)
            @php
                $supirUbah = $supirForm;
                $judulForm = $supirUbah === null ? 'Tambah Supir' : 'Ubah Supir';
                $aksiForm = $supirUbah === null
                    ? route('admin.supir.store')
                    : route('admin.supir.update', $supirUbah);
            @endphp

            @if ($supirUbah !== null || $formSupir)
                <form id="form-supir" method="POST" action="{{ $aksiForm }}" class="card"
                    style="margin-top:16px;background:#f6f8fb">
                    @csrf
                    @if ($supirUbah !== null)
                        @method('PUT')
                    @endif
                    <input type="hidden" name="_form" value="supir">
                    <input type="hidden" name="_id" value="{{ $supirUbah?->id_user }}">

                    <b style="color:var(--navy);font-size:16px">{{ $judulForm }}</b>

                    <div class="row" style="margin-top:12px">
                        <label class="f">Nama
                            <input type="text" name="nama" value="{{ old('nama', $supirUbah?->nama) }}"
                                maxlength="100" required>
                            @error('nama')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">Username
                            <input type="text" name="username" value="{{ old('username', $supirUbah?->username) }}"
                                maxlength="50" autocomplete="off" required>
                            @error('username')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">No. telepon
                            <input type="text" name="no_telepon"
                                value="{{ old('no_telepon', $supirUbah?->no_telepon) }}"
                                placeholder="08xx-xxxx-xxxx" maxlength="20">
                            @error('no_telepon')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">Kata sandi
                            <input type="password" name="password" autocomplete="new-password"
                                @if ($supirUbah === null) required @endif
                                placeholder="{{ $supirUbah === null ? 'Minimal 8 karakter' : 'Kosongkan bila tidak diubah' }}">
                            @error('password')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">Status
                            <select name="status">
                                @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $nilai => $label)
                                    <option value="{{ $nilai }}"
                                        @selected(old('status', $supirUbah?->status ?? 'aktif') === $nilai)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            @error('status')<small class="bad">{{ $message }}</small>@enderror
                        </label>
                    </div>

                    <p class="note">
                        Armada yang dipegang diatur pada tab Armada. Kata sandi hanya wajib saat menambah supir baru.
                    </p>

                    <div class="row" style="margin-bottom:0">
                        <button type="submit" class="btn">Simpan</button>
                        <a class="btn sec" href="{{ route('admin.pangkalan.index', ['tab' => 'supir']) }}">Batal</a>
                    </div>
                </form>
            @endif
        @endif
    @elseif ($tabAktif === 'armada')
        <div class="row">
            <a class="btn" href="{{ route('admin.pangkalan.index', ['tab' => 'armada', 'tambah' => 1]) }}">
                + Tambah Armada
            </a>
        </div>

        <div class="tw">
            <table>
                <thead>
                <tr>
                    <th>Nama armada</th>
                    <th>Nopol</th>
                    <th class="r">Kapasitas</th>
                    <th>Area layanan</th>
                    <th>Supir</th>
                    <th>Status</th>
                    <th class="c">Aksi</th>
                </tr>
                </thead>
                <tbody>
                @forelse ($armada as $item)
                    <tr>
                        <td>{{ $item->nama_armada }}</td>
                        <td>{{ $item->nopol }}</td>
                        <td class="r">{{ number_format((int) $item->kapasitas, 0, ',', '.') }}</td>
                        <td>{{ $item->area ?? 'Semua area' }}</td>
                        <td>{{ $item->supir?->nama ?? 'Belum ditugaskan' }}</td>
                        <td>
                            <span class="pill {{ $item->status === 'aktif' ? 'ok' : 'warn' }}">
                                {{ $item->status === 'aktif' ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </td>
                        <td class="c">
                            <a class="link"
                                href="{{ route('admin.pangkalan.index', ['tab' => 'armada', 'ubah' => $item->id_armada]) }}">
                                Ubah
                            </a>
                            <form method="POST" action="{{ route('admin.armada.destroy', $item) }}"
                                style="display:inline"
                                data-konfirmasi="Hapus {{ $item->nama_armada }}? Data yang punya riwayat akan dinonaktifkan.">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="link red">Hapus</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="mute">Belum ada data armada.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        @if ($formArmada)
            @php
                $armadaUbah = $armadaForm;
                $judulForm = $armadaUbah === null ? 'Tambah Armada' : 'Ubah Armada';
                $aksiForm = $armadaUbah === null
                    ? route('admin.armada.store')
                    : route('admin.armada.update', $armadaUbah);
            @endphp

            @if ($armadaUbah !== null || $formArmada)
                <form id="form-armada" method="POST" action="{{ $aksiForm }}" class="card"
                    style="margin-top:16px;background:#f6f8fb">
                    @csrf
                    @if ($armadaUbah !== null)
                        @method('PUT')
                    @endif
                    <input type="hidden" name="_form" value="armada">
                    <input type="hidden" name="_id" value="{{ $armadaUbah?->id_armada }}">

                    <b style="color:var(--navy);font-size:16px">{{ $judulForm }}</b>

                    <div class="row" style="margin-top:12px">
                        <label class="f">Nama armada
                            <input type="text" name="nama_armada"
                                value="{{ old('nama_armada', $armadaUbah?->nama_armada) }}" maxlength="50" required>
                            @error('nama_armada')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">Nopol
                            <input type="text" name="nopol" value="{{ old('nopol', $armadaUbah?->nopol) }}"
                                maxlength="15" required>
                            @error('nopol')<small class="bad">{{ $message }}</small>@enderror
                        </label>

                        <label class="f">Kapasitas (tabung)
                            <input type="number" name="kapasitas" min="0" step="1"
                                value="{{ old('kapasitas', $armadaUbah?->kapasitas) }}" required>
                            @error('kapasitas')<small class="bad">{{ $message }}</small>@enderror
                        </label>
                    </div>

                    <div class="row">
                        <label class="f">Area layanan
                            <select name="area">
                                <option value="">Semua area</option>
                                @foreach ($areaArmada as $area)
                                    <option value="{{ $area }}" @selected((string) $areaArmadaTerpilih === (string) $area)>
                                        {{ $area }}
                                    </option>
                                @endforeach
                            </select>
                            @error('area')<small class="bad">{{ $message }}</small>@enderror
                            <small class="mute" style="font-weight:400">Pilihan berasal dari area pangkalan aktif.</small>
                        </label>

                        <label class="f" style="min-width:240px">Supir
                            <select name="id_supir">
                                <option value="">Tanpa supir</option>
                                @foreach ($supir as $calon)
                                    @php
                                        $dipakaiLain = in_array((int) $calon->id_user, $idSupirTerpakai, true);
                                        $tetapTampil = (int) $idSupirTerpilih === (int) $calon->id_user;
                                    @endphp
                                    @if (! $dipakaiLain || $tetapTampil)
                                        <option value="{{ $calon->id_user }}"
                                            @selected((int) $idSupirTerpilih === (int) $calon->id_user)>
                                            {{ $calon->nama }} ({{ $calon->username }})@if ($calon->status !== 'aktif') &mdash; nonaktif @endif
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                            @error('id_supir')<small class="bad">{{ $message }}</small>@enderror
                            <small class="mute" style="font-weight:400">
                                Hanya supir yang belum memegang armada; supir armada ini tetap tampil saat mengubah.
                            </small>
                        </label>

                        <label class="f">Status
                            <select name="status">
                                @foreach (['aktif' => 'Aktif', 'nonaktif' => 'Nonaktif'] as $nilai => $label)
                                    <option value="{{ $nilai }}"
                                        @selected(old('status', $armadaUbah?->status ?? 'aktif') === $nilai)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            @error('status')<small class="bad">{{ $message }}</small>@enderror
                        </label>
                    </div>

                    <div class="row" style="margin-bottom:0">
                        <button type="submit" class="btn">Simpan</button>
                        <a class="btn sec" href="{{ route('admin.pangkalan.index', ['tab' => 'armada']) }}">Batal</a>
                    </div>
                </form>
            @endif
        @endif
    @elseif ($tabAktif === 'pengambilan')
        <p class="mute" style="margin-top:0">
            Masukkan pengambilan tabung per pangkalan untuk bulan sebelum sistem dipakai.
            Data ini menjadi dasar indeks otomatis bila bulan tersebut belum memiliki realisasi sistem.
        </p>

        @if (session('csv_errors'))
            <div class="box bad" role="alert">
                <div>CSV belum disimpan. Baris berikut perlu diperbaiki:</div>
                <ul style="margin:6px 0 0 18px">
                    @foreach (session('csv_errors') as $pesanCsv)
                        <li><small>{{ $pesanCsv }}</small></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @error('pengambilan')<div class="box bad" role="alert">{{ $message }}</div>@enderror
        @error('indeks')<div class="box bad" role="alert">{{ $message }}</div>@enderror
        @error('csv')<div class="box bad" role="alert">{{ $message }}</div>@enderror

        <form method="GET" action="{{ route('admin.pangkalan.index') }}" class="row" style="margin-bottom:12px">
            <input type="hidden" name="tab" value="pengambilan">
            <label class="f">Bulan pengambilan
                <input type="month" name="bulan" value="{{ $bulanPengambilan }}"
                    max="{{ now()->subMonthNoOverflow()->format('Y-m') }}">
            </label>
            <button type="submit" class="btn sec">Tampilkan</button>
            <a class="btn sec"
                href="{{ route('admin.pengambilan.template', ['bulan' => $bulanPengambilan]) }}">
                Unduh templat CSV
            </a>
        </form>

        <form method="POST" action="{{ route('admin.pengambilan.csv') }}" enctype="multipart/form-data"
            class="card" style="margin-bottom:12px;background:#f6f8fb">
            @csrf
            <input type="hidden" name="_form" value="pengambilan">
            <input type="hidden" name="bulan" value="{{ $bulanPengambilan }}">
            <div class="row" style="margin-bottom:0">
                <label class="f" style="flex:1;min-width:260px">Unggah CSV
                    <input type="file" name="csv" accept=".csv,text/csv" required>
                    <small class="mute" style="font-weight:400">Format: kode_pangkalan;bulan(YYYY-MM);jumlah_tabung. Maksimal 1 MB.</small>
                </label>
                <button type="submit" class="btn sec">Unggah CSV</button>
            </div>
        </form>

        <form id="form-pengambilan" method="POST" action="{{ route('admin.pengambilan.simpan') }}">
            @csrf
            <input type="hidden" name="_form" value="pengambilan">
            <input type="hidden" name="bulan" value="{{ $bulanPengambilan }}">

            <div class="tw">
                <table>
                    <thead>
                    <tr>
                        <th>Kode</th>
                        <th>Nama</th>
                        <th>Area</th>
                        <th class="r">Jumlah tabung</th>
                    </tr>
                    </thead>
                    <tbody>
                    @forelse ($pangkalanAktif as $item)
                        <tr>
                            <td><b>{{ $item->kode_pangkalan }}</b></td>
                            <td>{{ $item->nama_pangkalan }}</td>
                            <td>{{ $item->area }}</td>
                            <td class="r">
                                <input type="number" name="jumlah[{{ $item->id_pangkalan }}]"
                                    min="0" step="1" style="max-width:140px;text-align:right"
                                    value="{{ old('jumlah.'.$item->id_pangkalan, $pengambilanHistoris->get($item->id_pangkalan, 0)) }}">
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="mute">Belum ada pangkalan aktif.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="row" style="margin-top:10px;margin-bottom:0">
                <button type="submit" class="btn">Simpan Pengambilan</button>
                <span class="mute">Bulan {{ $bulanPengambilan }} · nilai kosong dianggap 0.</span>
            </div>
        </form>

        @if (session('pengambilan_tersimpan') || $pengambilanHistoris->isNotEmpty())
            <form method="POST" action="{{ route('admin.pengambilan.hitung') }}" style="margin-top:12px">
                @csrf
                <input type="hidden" name="_form" value="pengambilan">
                <button type="submit" class="btn">Hitung indeks bulan ini</button>
                <span class="mute">Menghitung ulang indeks bulan berjalan setelah pengambilan historis disimpan.</span>
            </form>
        @endif
    @endif

    <script type="application/json" id="data-halaman">@json($dataHalaman)</script>
@endsection

@section('skrip')
    <script src="{{ asset('js/data-master.js') }}"></script>
@endsection
