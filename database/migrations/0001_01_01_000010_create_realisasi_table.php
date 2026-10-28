<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menjalankan migrasi.
     */
    public function up(): void
    {
        Schema::create('realisasi', function (Blueprint $table) {
            $table->id('id_realisasi');
            $table->foreignId('id_jadwal')->unique()->constrained('jadwal_rute', 'id_jadwal')->restrictOnDelete();
            $table->unsignedInteger('tabung_terkirim');
            $table->unsignedInteger('sisa_kuota');
            $table->boolean('ttd_surat_jalan');
            $table->dateTime('waktu_konfirmasi');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->enum('status', ['dikonfirmasi', 'dikoreksi']);
            $table->timestamps();
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('realisasi');
    }
};
