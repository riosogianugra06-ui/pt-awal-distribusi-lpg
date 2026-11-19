<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Data pengambilan historis per pangkalan untuk bulan sebelum sistem dipakai.
     * Satu pangkalan hanya boleh punya satu nilai per bulan.
     */
    public function up(): void
    {
        Schema::create('pengambilan_historis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_pangkalan')->constrained('pangkalan', 'id_pangkalan')->restrictOnDelete();
            $table->date('bulan');
            $table->unsignedInteger('jumlah_tabung');
            $table->foreignId('id_user')->constrained('users', 'id_user')->restrictOnDelete();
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
        Schema::dropIfExists('pengambilan_historis');
    }
};
