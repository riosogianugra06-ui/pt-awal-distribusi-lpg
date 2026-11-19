<?php

namespace App\Http\Controllers\Pemilik;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Audit\AuditChainVerifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Throwable;

/**
 * Audit Log dan Verifikasi Rantai (F-09, F-12, US-12).
 *
 * Halaman ini hanya untuk Pemilik. Audit log bersifat append-only: tidak ada
 * route ubah/hapus dan tidak ada tombol aksi per baris.
 */
class AuditLogController extends Controller
{
    private const PER_HALAMAN = 50;

    public function __construct(private AuditChainVerifier $verifier)
    {
    }

    public function index(Request $request): View
    {
        $data = $request->validate([
            'tanggal' => ['nullable', 'date_format:Y-m-d'],
            'dari' => ['nullable', 'date_format:Y-m-d'],
            'sampai' => ['nullable', 'date_format:Y-m-d'],
            'pengguna' => ['nullable', 'string', 'max:100'],
            'tabel' => ['nullable', 'string', 'max:50'],
            'aksi' => ['nullable', 'in:tambah,ubah,hapus'],
        ]);

        $filter = [
            'tanggal' => $this->nilaiFilter($data['tanggal'] ?? null),
            'dari' => $this->nilaiFilter($data['dari'] ?? null),
            'sampai' => $this->nilaiFilter($data['sampai'] ?? null),
            'pengguna' => $this->nilaiFilter($data['pengguna'] ?? null),
            'tabel' => $this->nilaiFilter($data['tabel'] ?? null),
            'aksi' => $this->nilaiFilter($data['aksi'] ?? null),
        ];

        $query = AuditLog::query()->with('user');

        if ($filter['tanggal'] !== null) {
            $query->whereDate('waktu', $filter['tanggal']);
        } else {
            if ($filter['dari'] !== null) {
                $query->whereDate('waktu', '>=', $filter['dari']);
            }
            if ($filter['sampai'] !== null) {
                $query->whereDate('waktu', '<=', $filter['sampai']);
            }
        }

        if ($filter['pengguna'] !== null) {
            if (ctype_digit($filter['pengguna'])) {
                $query->where('id_user', (int) $filter['pengguna']);
            } else {
                $query->whereHas('user', function ($q) use ($filter): void {
                    $q->where('username', $filter['pengguna'])
                        ->orWhere('nama', 'like', '%'.$filter['pengguna'].'%');
                });
            }
        }

        if ($filter['tabel'] !== null) {
            $query->where('tabel_terkait', $filter['tabel']);
        }

        if ($filter['aksi'] !== null) {
            $query->where('aksi', $filter['aksi']);
        }

        // Audit log terbaru (seq terbesar) tampil paling atas.
        $logs = $query->orderByDesc('seq')->paginate(self::PER_HALAMAN)->withQueryString();

        $logs->getCollection()->transform(function (AuditLog $log): AuditLog {
            $log->setAttribute('ringkasan', $this->ringkas($log));
            $log->setAttribute('tabel_label', $this->labelTabel((string) $log->tabel_terkait));
            $log->setAttribute('aksi_label', $this->labelAksi((string) $log->aksi));

            return $log;
        });

        $pengguna = User::query()
            ->orderBy('nama')
            ->get(['id_user', 'nama', 'username']);

        $tabel = AuditLog::query()
            ->select('tabel_terkait')
            ->distinct()
            ->orderBy('tabel_terkait')
            ->pluck('tabel_terkait')
            ->map(fn (string $kode): array => [
                'kode' => $kode,
                'label' => $this->labelTabel($kode),
            ])
            ->values();

        $daftarAksi = ['tambah' => 'Tambah', 'ubah' => 'Ubah', 'hapus' => 'Hapus'];

        $urlHalaman = function (int $halaman) use ($filter): string {
            $parameter = array_filter(
                $filter,
                static fn (?string $nilai): bool => $nilai !== null && $nilai !== ''
            );

            if ($halaman > 1) {
                $parameter['page'] = $halaman;
            }

            return route('pemilik.audit.index', $parameter);
        };

        return view('pemilik.audit.index', [
            'logs' => $logs,
            'filter' => $filter,
            'pengguna' => $pengguna,
            'tabel' => $tabel,
            'daftarAksi' => $daftarAksi,
            'urlHalaman' => $urlHalaman,
            'anchor' => $this->bacaAnchor(),
        ]);
    }

    public function verifikasi(Request $request): RedirectResponse
    {
        $hasil = $this->verifier->verifikasi();

        if ($hasil['valid']) {
            $parameter = array_filter([
                'tanggal' => $this->nilaiFilter($request->input('tanggal')),
                'dari' => $this->nilaiFilter($request->input('dari')),
                'sampai' => $this->nilaiFilter($request->input('sampai')),
                'pengguna' => $this->nilaiFilter($request->input('pengguna')),
                'tabel' => $this->nilaiFilter($request->input('tabel')),
                'aksi' => $this->nilaiFilter($request->input('aksi')),
            ], static fn (?string $nilai): bool => $nilai !== null && $nilai !== '');

            $halaman = max(1, (int) $request->input('halaman', 1));
            if ($halaman > 1) {
                $parameter['page'] = $halaman;
            }

            return redirect()
                ->route('pemilik.audit.index', $parameter)
                ->with('verifikasi', $hasil);
        }

        // Saat rantai terputus, tampilkan halaman tanpa filter agar baris yang
        // bermasalah benar-benar terlihat dan bisa disorot.
        $seq = (int) ($hasil['seq'] ?? 1);
        $halaman = $this->halamanUntukSeq($seq);
        $parameter = $halaman > 1 ? ['page' => $halaman] : [];

        return redirect()
            ->route('pemilik.audit.index', $parameter)
            ->with('verifikasi', $hasil);
    }

    /**
     * Membaca baris terakhir berkas anchor tanpa memuat seluruh berkas.
     */
    private function bacaAnchor(): ?string
    {
        $path = config('audit.anchor_path');

        if (! is_string($path) || trim($path) === '' || ! File::exists($path)) {
            return null;
        }

        try {
            $baris = File::lines($path)
                ->filter(static fn (string $line): bool => trim($line) !== '')
                ->last();

            return $baris === null ? null : trim((string) $baris);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Ringkasan nilai audit untuk tampilan (bukan untuk perhitungan hash).
     *
     * - ubah: hanya kolom yang berubah, format "Label: lama → baru"
     * - tambah: ringkas data_baru, maksimal 4 kolom
     * - hapus: ringkas data_lama, maksimal 4 kolom
     */
    private function ringkas(AuditLog $log): ?string
    {
        $lama = is_array($log->data_lama) ? $log->data_lama : [];
        $baru = is_array($log->data_baru) ? $log->data_baru : [];

        if ($log->aksi === 'ubah') {
            $bagian = [];
            $kunciSemua = array_unique(array_merge(array_keys($lama), array_keys($baru)));

            foreach ($kunciSemua as $kunci) {
                $nilaiLama = $lama[$kunci] ?? null;
                $nilaiBaru = $baru[$kunci] ?? null;

                if (! $this->berbeda($nilaiLama, $nilaiBaru)) {
                    continue;
                }

                $bagian[] = $this->labelKolom((string) $kunci)
                    .': '.$this->nilaiTeks($nilaiLama)
                    .' → '.$this->nilaiTeks($nilaiBaru);
            }

            return $bagian === [] ? null : implode('; ', $bagian);
        }

        $data = $log->aksi === 'tambah' ? $baru : $lama;
        $bagian = [];

        foreach (array_slice($data, 0, 4, true) as $kunci => $nilai) {
            $bagian[] = $this->labelKolom((string) $kunci).': '.$this->nilaiTeks($nilai);
        }

        return $bagian === [] ? null : implode('; ', $bagian);
    }

    private function berbeda(mixed $lama, mixed $baru): bool
    {
        if (is_array($lama) || is_array($baru)) {
            return $lama != $baru;
        }

        if ($lama === null || $baru === null) {
            return $lama !== $baru;
        }

        if (is_bool($lama) || is_bool($baru)) {
            return (bool) $lama !== (bool) $baru;
        }

        if (is_numeric($lama) && is_numeric($baru)) {
            return (float) $lama !== (float) $baru;
        }

        return (string) $lama !== (string) $baru;
    }

    private function nilaiTeks(mixed $nilai): string
    {
        if ($nilai === null) {
            return '—';
        }

        if (is_bool($nilai)) {
            return $nilai ? 'Ya' : 'Tidak';
        }

        if (is_array($nilai)) {
            $json = json_encode($nilai, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return $json === false ? '—' : $json;
        }

        $teks = (string) $nilai;

        // Nilai desimal audit ditampilkan dengan koma (mis. 0,004054).
        if (is_numeric($nilai) && str_contains($teks, '.')) {
            $teks = str_replace('.', ',', $teks);
        }

        return $teks;
    }

    private function labelTabel(string $tabel): string
    {
        return match ($tabel) {
            'users' => 'Pengguna',
            'pangkalan' => 'Pangkalan',
            'armada' => 'Armada',
            'surat_alokasi' => 'Surat alokasi',
            'sa_harian' => 'SA harian',
            'kuota_harian' => 'Kuota harian',
            'jadwal_rute' => 'Jadwal rute',
            'realisasi' => 'Realisasi',
            'pengalihan' => 'Pengalihan',
            'notifikasi_wa' => 'Notifikasi WhatsApp',
            'rekap_bulanan' => 'Rekap bulanan',
            'audit_logs' => 'Audit log',
            'audit_chain_head' => 'Kepala rantai audit',
            default => $this->labelFallback($tabel),
        };
    }

    private function labelAksi(string $aksi): string
    {
        return match ($aksi) {
            'tambah' => 'Tambah',
            'ubah' => 'Ubah',
            'hapus' => 'Hapus',
            default => $this->labelFallback($aksi),
        };
    }

    private function labelKolom(string $kolom): string
    {
        return match ($kolom) {
            'indeks' => 'Indeks',
            'frekuensi_kirim' => 'Frekuensi kirim',
            'jumlah_tabung' => 'Jumlah tabung',
            'kode_pangkalan' => 'Kode pangkalan',
            'nama_pangkalan' => 'Nama pangkalan',
            'nama_armada' => 'Nama armada',
            'nopol' => 'Nomor polisi',
            'area' => 'Area',
            'alamat' => 'Alamat',
            'no_wa' => 'Nomor WhatsApp',
            'no_telepon' => 'Nomor telepon',
            'kontrak_bulanan' => 'Kontrak bulanan',
            'pangkalan_besar' => 'Pangkalan besar',
            'status' => 'Status',
            'status_batas' => 'Status batas',
            'status_kirim' => 'Status kirim',
            'nama' => 'Nama',
            'username' => 'Username',
            'role' => 'Peran',
            'password' => 'Kata sandi',
            'last_login_at' => 'Login terakhir',
            'id_user' => 'Pengguna',
            'id_pangkalan' => 'Pangkalan',
            'id_pangkalan_tujuan' => 'Pangkalan tujuan',
            'id_sa' => 'Surat alokasi',
            'id_sa_harian' => 'SA harian',
            'id_armada' => 'Armada',
            'id_supir' => 'Supir',
            'id_kuota' => 'Kuota',
            'id_jadwal' => 'Jadwal',
            'id_realisasi' => 'Realisasi',
            'id_pengalihan' => 'Pengalihan',
            'tanggal' => 'Tanggal',
            'tanggal_terima' => 'Tanggal terima',
            'periode_awal' => 'Periode awal',
            'periode_akhir' => 'Periode akhir',
            'nomor_sa' => 'Nomor SA',
            'jenis_sa' => 'Jenis SA',
            'total_alokasi' => 'Total alokasi',
            'keterangan' => 'Keterangan',
            'jumlah' => 'Jumlah',
            'jumlah_dialihkan' => 'Jumlah dialihkan',
            'tabung_terkirim' => 'Tabung terkirim',
            'sisa_kuota' => 'Sisa kuota',
            'ttd_surat_jalan' => 'TTD surat jalan',
            'waktu_konfirmasi' => 'Waktu konfirmasi',
            'waktu_kirim' => 'Waktu kirim',
            'usulan_awal' => 'Usulan awal',
            'kuota_tabung' => 'Kuota tabung',
            'usulan_manual' => 'Usulan manual',
            'alasan_ubah' => 'Alasan ubah',
            'urutan_kunjungan' => 'Urutan kunjungan',
            'jenis_notif' => 'Jenis notifikasi',
            'pesan' => 'Pesan',
            'nomor_tujuan' => 'Nomor tujuan',
            'percobaan' => 'Percobaan',
            'id_pesan_gateway' => 'ID pesan gateway',
            'respons_gateway' => 'Respons gateway',
            default => $this->labelFallback($kolom),
        };
    }

    private function labelFallback(string $kode): string
    {
        $kode = trim(str_replace('_', ' ', $kode));

        return $kode === '' ? 'Kolom' : ucfirst($kode);
    }

    private function nilaiFilter(mixed $nilai): ?string
    {
        if (! is_scalar($nilai)) {
            return null;
        }

        $nilai = trim((string) $nilai);

        return $nilai === '' ? null : $nilai;
    }

    /**
     * Halaman paginasi yang memuat seq yang gagal diverifikasi.
     * Urutan tampilan adalah seq menurun, sehingga dihitung dari jumlah
     * baris yang lebih baru dari seq gagal.
     */
    private function halamanUntukSeq(int $seq): int
    {
        $lebihBaru = AuditLog::query()->where('seq', '>', $seq)->count();
        $total = AuditLog::query()->count();

        $halaman = max(1, intdiv($lebihBaru, self::PER_HALAMAN) + 1);
        $halamanTerakhir = max(1, (int) ceil($total / self::PER_HALAMAN));

        return min($halaman, $halamanTerakhir);
    }
}
