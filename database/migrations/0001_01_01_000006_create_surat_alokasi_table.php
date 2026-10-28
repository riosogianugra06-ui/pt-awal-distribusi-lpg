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
        Schema::create('surat_alokasi', function (Blueprint $table) {
            $table->id('id_sa');
            $table->string('nomor_sa', 50)->unique();
            $table->string('jenis_sa', 30);
            $table->date('periode_awal');
            $table->date('periode_akhir');
            $table->unsignedInteger('total_alokasi');
            $table->date('tanggal_terima');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->enum('status', ['aktif', 'arsip'])->default('aktif');
            $table->timestamps();
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('surat_alokasi');
    }
};
