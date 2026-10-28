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
        Schema::create('sa_harian', function (Blueprint $table) {
            $table->id('id_sa_harian');
            $table->foreignId('id_sa')->constrained('surat_alokasi', 'id_sa')->restrictOnDelete();
            $table->date('tanggal');
            $table->unsignedInteger('jumlah_tabung');
            $table->timestamps();

            $table->unique(['id_sa', 'tanggal']);
            $table->index('tanggal');
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('sa_harian');
    }
};
