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
        Schema::create('pangkalan', function (Blueprint $table) {
            $table->id('id_pangkalan');
            $table->string('kode_pangkalan', 10)->unique();
            $table->string('nama_pangkalan', 150);
            $table->text('alamat')->nullable();
            $table->string('area', 50);
            $table->string('no_wa', 20);
            $table->unsignedInteger('kontrak_bulanan')->nullable();
            $table->decimal('indeks', 8, 6)->nullable();
            $table->unsignedTinyInteger('frekuensi_kirim');
            $table->boolean('pangkalan_besar')->default(false);
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();

            $table->index('area');
            $table->index('status');
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('pangkalan');
    }
};
