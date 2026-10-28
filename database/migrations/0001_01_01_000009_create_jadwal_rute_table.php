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
        Schema::create('jadwal_rute', function (Blueprint $table) {
            $table->id('id_jadwal');
            $table->foreignId('id_armada')->constrained('armada', 'id_armada')->restrictOnDelete();
            $table->foreignId('id_kuota')->unique()->constrained('kuota_harian', 'id_kuota')->restrictOnDelete();
            $table->date('tanggal');
            $table->unsignedSmallInteger('urutan_kunjungan');
            $table->timestamps();

            $table->unique(['id_armada', 'tanggal', 'urutan_kunjungan']);
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('jadwal_rute');
    }
};
