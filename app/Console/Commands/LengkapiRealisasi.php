<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Menutup jadwal pada satu tanggal historis yang belum dikonfirmasi supir.
 *
 * Form supir menolak konfirmasi selain hari berjalan, sehingga penutupan
 * tanggal yang sudah lewat dilakukan sebagai perbaikan data:
 * - tabung terkirim dianggap sama dengan kuota (sisa 0),
 * - notifikasi WA jadwal yang masih menunggu ditandai terkirim,
 * - tidak menulis audit log (sama seperti seeder operasional).
 *
 * Aman dijalankan ulang: jadwal yang sudah punya realisasi dilewati.
 */
class LengkapiRealisasi extends Command
{
    protected $signature = 'app:lengkapi-realisasi
        {tanggal : Tanggal jadwal (YYYY-MM-DD)}
        {--dry-run : Tampilkan rencana tanpa menyimpan}
        {--force : Wajib dijalankan dengan ini saat APP_ENV=production}';

    protected $description = 'Lengkapi realisasi dan notifikasi WA jadwal yang belum dikonfirmasi pada satu tanggal historis';

    public function handle(): int
    {
        $tanggal = (string) $this->argument('tanggal');

        if (! Carbon::hasFormat($tanggal, 'Y-m-d')) {
            $this->error('Format tanggal harus YYYY-MM-DD.');

            return self::FAILURE;
        }

        $tgl = Carbon::createFromFormat('Y-m-d', $tanggal)->startOfDay();
        $tanggal = $tgl->toDateString();

        if (app()->environment('production') && ! $this->option('force') && ! $this->option('dry-run')) {
            $this->error('Di produksi tambahkan --force untuk menjalankan perintah ini.');

            return self::FAILURE;
        }

        $daftar = DB::table('jadwal_rute as j')
            ->join('kuota_harian as k', 'k.id_kuota', '=', 'j.id_kuota')
            ->join('armada as a', 'a.id_armada', '=', 'j.id_armada')
            ->leftJoin('realisasi as r', 'r.id_jadwal', '=', 'j.id_jadwal')
            ->whereDate('j.tanggal', $tanggal)
            ->whereNull('r.id_realisasi')
            ->orderBy('j.id_jadwal')
            ->get(['j.id_jadwal', 'k.kuota_tabung', 'a.id_supir']);

        $idJadwal = DB::table('jadwal_rute')
            ->whereDate('tanggal', $tanggal)
            ->pluck('id_jadwal')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        $notifikasi = $idJadwal === [] ? 0 : DB::table('notifikasi_wa')
            ->where('jenis_notif', 'jadwal')
            ->where('status_kirim', 'menunggu')
            ->whereIn('id_jadwal', $idJadwal)
            ->count();

        $tanpaSupir = $daftar->filter(static fn ($r): bool => $r->id_supir === null)->count();
        $siap = $daftar->filter(static fn ($r): bool => $r->id_supir !== null)->values();

        $this->info(sprintf(
            'Tanggal %s: %d jadwal belum dikonfirmasi, %d notifikasi WA jadwal menunggu.',
            $tanggal,
            $daftar->count(),
            $notifikasi
        ));

        if ($daftar->isEmpty()) {
            $this->info('Tidak ada yang perlu diubah.');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            foreach ($siap->take(5) as $r) {
                $this->line(sprintf(
                    '  jadwal #%d: terkirim %d, sisa 0',
                    (int) $r->id_jadwal,
                    (int) $r->kuota_tabung
                ));
            }

            $this->info('Dry run: tidak ada data yang disimpan.');

            return self::SUCCESS;
        }

        $dibuat = 0;

        DB::transaction(function () use ($siap, $tgl, $tanggal, $idJadwal, &$dibuat): void {
            $waktuDasar = $tgl->copy()->setTime(15, 0);

            foreach ($siap as $i => $r) {
                $waktu = $waktuDasar->copy()->addMinutes($i % 120);

                DB::table('realisasi')->insert([
                    'id_jadwal' => (int) $r->id_jadwal,
                    'tabung_terkirim' => (int) $r->kuota_tabung,
                    'sisa_kuota' => 0,
                    'ttd_surat_jalan' => true,
                    'waktu_konfirmasi' => $waktu->toDateTimeString(),
                    'id_user' => (int) $r->id_supir,
                    'status' => 'dikonfirmasi',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $dibuat++;
            }

            if ($idJadwal !== []) {
                DB::table('notifikasi_wa')
                    ->where('jenis_notif', 'jadwal')
                    ->where('status_kirim', 'menunggu')
                    ->whereIn('id_jadwal', $idJadwal)
                    ->update([
                        'status_kirim' => 'terkirim',
                        'waktu_kirim' => $tgl->copy()->setTime(8, 0)->toDateTimeString(),
                        'updated_at' => now(),
                    ]);
            }
        });

        $this->info(sprintf(
            'Selesai %s: %d realisasi dibuat, %d notifikasi WA ditandai terkirim.',
            $tanggal,
            $dibuat,
            $notifikasi
        ));

        if ($tanpaSupir > 0) {
            $this->warn($tanpaSupir.' jadwal dilewati karena armadanya belum punya supir.');
        }

        $this->line('Audit log tidak diubah.');

        return self::SUCCESS;
    }
}
