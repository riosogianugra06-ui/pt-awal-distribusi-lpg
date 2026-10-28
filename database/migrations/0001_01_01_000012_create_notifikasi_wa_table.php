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
        Schema::create('notifikasi_wa', function (Blueprint $table) {
            $table->id('id_notif');
            $table->foreignId('id_pangkalan')->constrained('pangkalan', 'id_pangkalan')->restrictOnDelete();
            $table->enum('jenis_notif', ['jadwal', 'tambahan_kuota']);
            $table->text('pesan');
            $table->enum('status_kirim', ['menunggu', 'terkirim', 'gagal']);
            $table->dateTime('waktu_kirim')->nullable();
            $table->string('nomor_tujuan', 20);
            $table->foreignId('id_jadwal')->nullable()->constrained('jadwal_rute', 'id_jadwal')->restrictOnDelete();
            $table->foreignId('id_pengalihan')->nullable()->constrained('pengalihan', 'id_pengalihan')->restrictOnDelete();
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->string('id_pesan_gateway', 50)->nullable();
            $table->text('respons_gateway')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('notifikasi_wa');
    }
};
