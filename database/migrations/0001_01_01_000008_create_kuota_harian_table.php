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
        Schema::create('kuota_harian', function (Blueprint $table) {
            $table->id('id_kuota');
            $table->foreignId('id_sa_harian')->constrained('sa_harian', 'id_sa_harian')->restrictOnDelete();
            $table->foreignId('id_pangkalan')->constrained('pangkalan', 'id_pangkalan')->restrictOnDelete();
            $table->date('tanggal');
            $table->unsignedInteger('usulan_awal')->nullable();
            $table->unsignedInteger('kuota_tabung');
            $table->enum('status_batas', ['aman', 'dipotong_harian', 'dipotong_bulanan', 'melampaui_standar']);
            $table->boolean('usulan_manual')->default(false);
            $table->string('alasan_ubah', 255)->nullable();
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['id_sa_harian', 'id_pangkalan']);
            $table->index(['id_pangkalan', 'tanggal']);
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('kuota_harian');
    }
};
