<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambah kolom keterangan (catatan) pada baris SA harian.
 * Dipakai untuk mencatat hari libur/keterangan lain seperti pada prototipe layar 04.
 * Dibuat sebagai migrasi baru agar migrasi lama tidak diubah (docs/04-database.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sa_harian', function (Blueprint $table) {
            $table->string('keterangan', 100)->nullable()->after('jumlah_tabung');
        });
    }

    public function down(): void
    {
        Schema::table('sa_harian', function (Blueprint $table) {
            $table->dropColumn('keterangan');
        });
    }
};
