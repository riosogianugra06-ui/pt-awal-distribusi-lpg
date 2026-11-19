<?php

namespace Database\Seeders;

use App\Models\Pangkalan;
use App\Models\User;
use App\Services\Kuota\IndeksBulananService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Data uji STQA untuk dijalankan di lokal saja.
 *
 * Seeder ini membangun data Agustus–Oktober 2026 lewat DataDummyTigaBulanSeeder,
 * menjaga PKL-009 sebagai pangkalan baru tanpa data operasional, lalu menghitung
 * indeks November 2026 dengan IndeksBulananService. Audit log dikosongkan dan
 * anchor baru dibuat agar Verifikasi Rantai tetap hijau.
 */
class DataUjiSeeder extends Seeder
{
    private const BULAN_INDEKS = '2026-11';

    private const PANGKALAN_BARU = 'PKL-009';

    private const SANDI = 'password123';

    public function run(): void
    {
        if (App::environment('production')) {
            $this->command?->error('DataUjiSeeder dilarang dijalankan di lingkungan production.');

            return;
        }

        $this->siapkanAkun();

        $dummy = new DataDummyTigaBulanSeeder();
        $dummy->kodeTanpaOperasional = [self::PANGKALAN_BARU];
        $dummy->setContainer(app());
        if ($this->command !== null) {
            $dummy->setCommand($this->command);
        }
        $dummy->__invoke();

        $pemilik = User::query()
            ->where('username', 'pemilik')
            ->where('role', 'pemilik')
            ->firstOrFail();

        Pangkalan::query()
            ->where('kode_pangkalan', self::PANGKALAN_BARU)
            ->update(['created_at' => now(), 'updated_at' => now()]);

        $hasil = app(IndeksBulananService::class)->hitung(self::BULAN_INDEKS, $pemilik, true);

        // Data uji harus dimulai dari rantai audit yang bersih. Indeks di atas
        // sempat menulis audit; baris itu dibuang lalu anchor baru dibuat.
        DB::table('audit_logs')->delete();
        DB::table('audit_chain_head')->where('id', 1)->update([
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
        Artisan::call('audit:anchor');

        $this->tampilkanRingkasan($hasil);
    }

    /**
     * Akun lokal dengan sandi yang mudah diingat untuk pengujian manual.
     */
    private function siapkanAkun(): void
    {
        $akun = [
            ['username' => 'admin', 'nama' => 'Admin Agen', 'role' => 'admin', 'status' => 'aktif'],
            ['username' => 'pemilik', 'nama' => 'Pemilik Agen', 'role' => 'pemilik', 'status' => 'aktif'],
            ['username' => 'admin2', 'nama' => 'Admin Nonaktif', 'role' => 'admin', 'status' => 'nonaktif'],
            ['username' => 'supir1', 'nama' => 'Supir 1', 'role' => 'supir', 'status' => 'aktif'],
            ['username' => 'supir2', 'nama' => 'Supir 2', 'role' => 'supir', 'status' => 'aktif'],
            ['username' => 'supir3', 'nama' => 'Supir 3', 'role' => 'supir', 'status' => 'aktif'],
            ['username' => 'supir4', 'nama' => 'Supir 4', 'role' => 'supir', 'status' => 'aktif'],
        ];

        foreach ($akun as $baris) {
            $user = User::query()->firstOrNew(['username' => $baris['username']]);
            $user->nama = $baris['nama'];
            $user->password = self::SANDI;
            $user->role = $baris['role'];
            $user->status = $baris['status'];
            $user->no_telepon = $user->no_telepon ?: '6281200000000';
            $user->save();
        }
    }

    /**
     * @param  array<string, mixed>  $hasil
     */
    private function tampilkanRingkasan(array $hasil): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->info('Data uji STQA siap. Hanya untuk lingkungan lokal.');
        $this->command->info('Akun (sandi: '.self::SANDI.'):');

        $akun = User::query()
            ->whereIn('username', ['admin', 'admin2', 'pemilik', 'supir1', 'supir2', 'supir3', 'supir4'])
            ->orderBy('role')
            ->orderBy('username')
            ->get(['username', 'nama', 'role', 'status']);

        $this->command->table(
            ['Username', 'Nama', 'Peran', 'Status', 'Sandi'],
            $akun->map(static fn (User $user): array => [
                $user->username,
                $user->nama,
                $user->role,
                $user->status,
                self::SANDI,
            ])->all()
        );

        $perArea = Pangkalan::query()
            ->select('area', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('area')
            ->orderBy('area')
            ->get();

        $this->command->info('Jumlah pangkalan per area:');
        $this->command->table(
            ['Area', 'Jumlah'],
            $perArea->map(static fn ($baris): array => [(string) $baris->area, (int) $baris->jumlah])->all()
        );

        $armada = DB::table('armada')
            ->leftJoin('users', 'users.id_user', '=', 'armada.id_supir')
            ->orderBy('armada.nama_armada')
            ->get(['armada.nama_armada', 'armada.nopol', 'armada.area', 'users.username', 'users.nama']);

        $this->command->info('Pemetaan armada, area, dan supir:');
        $this->command->table(
            ['Armada', 'Nopol', 'Area', 'Username supir', 'Nama supir'],
            $armada->map(static fn ($baris): array => [
                (string) $baris->nama_armada,
                (string) $baris->nopol,
                (string) ($baris->area ?? '-'),
                (string) ($baris->username ?? '-'),
                (string) ($baris->nama ?? '-'),
            ])->all()
        );

        $contoh = Pangkalan::query()
            ->whereIn('kode_pangkalan', ['PKL-001', 'PKL-002', 'PKL-003', 'PKL-004', 'PKL-005'])
            ->orderBy('kode_pangkalan')
            ->get();

        $indeks = DB::table('indeks_bulanan')
            ->whereDate('bulan', self::BULAN_INDEKS.'-01')
            ->whereIn('id_pangkalan', $contoh->pluck('id_pangkalan'))
            ->pluck('indeks', 'id_pangkalan');

        $this->command->info('Contoh lima pangkalan (indeks November 2026):');
        $this->command->table(
            ['Kode', 'Nama', 'Area', 'Indeks', 'Frekuensi', 'Pangkalan besar'],
            $contoh->map(static fn (Pangkalan $p): array => [
                (string) $p->kode_pangkalan,
                (string) $p->nama_pangkalan,
                (string) $p->area,
                $indeks[(int) $p->id_pangkalan] !== null
                    ? number_format((float) $indeks[(int) $p->id_pangkalan], 6, ',', '.')
                    : '-',
                (int) $p->frekuensi_kirim,
                $p->pangkalan_besar ? 'ya' : 'tidak',
            ])->all()
        );

        $this->command->info(sprintf(
            'Indeks %s: %d pangkalan dihitung, %d berubah, total pengambilan %d.',
            self::BULAN_INDEKS,
            (int) ($hasil['jumlah_pangkalan'] ?? 0),
            (int) ($hasil['berubah'] ?? 0),
            (int) ($hasil['total_pengambilan'] ?? 0)
        ));
        $this->command->info('Audit log dikosongkan dan anchor baru dibuat. Jalankan: php artisan audit:verify');
    }
}
