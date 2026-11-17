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
        Schema::table('armada', function (Blueprint $table) {
            $table->string('area', 50)->nullable()->after('nopol');
        });
    }

    /**
     * Membatalkan migrasi.
     */
    public function down(): void
    {
        Schema::table('armada', function (Blueprint $table) {
            $table->dropColumn('area');
        });
    }
};
