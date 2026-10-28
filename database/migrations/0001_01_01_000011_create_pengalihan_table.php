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
        Schema::create('pengalihan', function (Blueprint $table) {
            $table->id('id_pengalihan');
            $table->foreignId('id_realisasi')->constrained('realisasi', 'id_realisasi')->restrictOnDelete();
            $table->foreignId('id_pangkalan_tujuan')->constrained('pangkalan', 'id_pangkalan')->restrictOnDelete();
            $table->unsignedInteger('jumlah_dialihkan');
            $table->date('tanggal');
            $table->text('keterangan')->nullable();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->timestamps();

            $table->index(['id_pangkalan_tujuan', 'tanggal']);
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('pengalihan');
    }
};
