<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Geseran cetak mode blanko (mm) agar isian pas di atas lembar form yang sudah
 * tercetak di instansi. Default 0 = margin kartu 10 mm seperti biasa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->decimal('blanko_geser_x', 4, 2)->default(0)->after('pejabat_jabatan');
            $table->decimal('blanko_geser_y', 4, 2)->default(0)->after('blanko_geser_x');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->dropColumn(['blanko_geser_x', 'blanko_geser_y']);
        });
    }
};
