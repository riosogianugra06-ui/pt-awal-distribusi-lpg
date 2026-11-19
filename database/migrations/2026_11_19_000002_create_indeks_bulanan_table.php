<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil perhitungan indeks otomatis per pangkalan per bulan.
     *
     * `pengambilan` adalah pengambilan pangkalan pada periode 3 bulan kalender
     * sebelum `bulan`, sedangkan `total_pengambilan` adalah total semua
     * pangkalan aktif pada periode yang sama.
     */
    public function up(): void
    {
        Schema::create('indeks_bulanan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pangkalan')->constrained('pangkalan', 'id_pangkalan')->restrictOnDelete();
            $table->date('bulan');
            $table->decimal('indeks', 8, 6)->nullable();
            $table->unsignedInteger('pengambilan');
            $table->unsignedInteger('total_pengambilan');
            $table->date('periode_dari');
            $table->date('periode_sampai');
            $table->enum('sumber_data', ['sistem', 'historis', 'campuran']);
            $table->timestamps();

            $table->unique(['id_pangkalan', 'bulan']);
            $table->index('bulan');
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('indeks_bulanan');
    }
};
