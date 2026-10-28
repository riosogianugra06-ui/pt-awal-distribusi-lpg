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
        Schema::create('armada', function (Blueprint $table) {
            $table->id('id_armada');
            $table->string('nama_armada', 50);
            $table->string('nopol', 15)->unique();
            $table->unsignedInteger('kapasitas');
            $table->foreignId('id_supir')->nullable()->unique()
                ->constrained('users', 'id_user')->restrictOnDelete();
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::dropIfExists('armada');
    }
};
