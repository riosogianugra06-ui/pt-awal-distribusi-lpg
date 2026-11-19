<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indeks tambahan untuk jalur query halaman daftar dan rekap:
 * filter tanggal pada jadwal/realisasi/pengalihan serta status realisasi.
 * Tidak mengubah struktur kolom atau aturan bisnis.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kuota_harian', function (Blueprint $table) {
            $table->index('tanggal', 'kuota_harian_tanggal_index');
        });

        Schema::table('jadwal_rute', function (Blueprint $table) {
            $table->index('tanggal', 'jadwal_rute_tanggal_index');
        });

        Schema::table('realisasi', function (Blueprint $table) {
            $table->index('status', 'realisasi_status_index');
        });

        Schema::table('pengalihan', function (Blueprint $table) {
            $table->index('tanggal', 'pengalihan_tanggal_index');
        });
    }

    public function down(): void
    {
        Schema::table('kuota_harian', function (Blueprint $table) {
            $table->dropIndex('kuota_harian_tanggal_index');
        });

        Schema::table('jadwal_rute', function (Blueprint $table) {
            $table->dropIndex('jadwal_rute_tanggal_index');
        });

        Schema::table('realisasi', function (Blueprint $table) {
            $table->dropIndex('realisasi_status_index');
        });

        Schema::table('pengalihan', function (Blueprint $table) {
            $table->dropIndex('pengalihan_tanggal_index');
        });
    }
};
