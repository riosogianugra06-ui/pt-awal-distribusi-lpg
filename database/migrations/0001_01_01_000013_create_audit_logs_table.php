<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Menjalankan migrasi.
     *
     * Tabel `audit_logs`: tanpa updated_at (lihat docs/04-database.md), berantai HMAC-SHA256
     * (lihat docs/06-keamanan.md bagian 3). Tabel `audit_chain_head` mengunci rantai saat menambah
     * log secara bersamaan; baris id=1 disisipkan di migrasi ini.
     */
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('id_log');
            $table->unsignedBigInteger('seq')->unique();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->string('tabel_terkait', 50);
            $table->unsignedBigInteger('id_record')->nullable();
            $table->enum('aksi', ['tambah', 'ubah', 'hapus']);
            $table->json('data_lama')->nullable();
            $table->json('data_baru')->nullable();
            $table->text('alasan')->nullable();
            $table->dateTime('waktu');
            $table->string('ip_address', 45)->nullable();
            $table->char('hash_sebelumnya', 64);
            $table->char('hash_sha256', 64);
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('audit_chain_head', function (Blueprint $table) {
            $table->tinyInteger('id')->primary();
            $table->unsignedBigInteger('last_seq')->default(0);
            $table->char('last_hash', 64)->default(str_repeat('0', 64));
            $table->dateTime('updated_at');
        });

        // Satu baris pengunci rantai audit log (id = 1), lihat docs/04-database.md.
        DB::table('audit_chain_head')->insert([
            'id' => 1,
            'last_seq' => 0,
            'last_hash' => str_repeat('0', 64),
            'updated_at' => now(),
        ]);
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_chain_head');
        Schema::dropIfExists('audit_logs');
    }
};
