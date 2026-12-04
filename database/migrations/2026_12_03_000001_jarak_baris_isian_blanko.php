<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jarak antar baris isian (mm) untuk cetak mode blanko. Form instansi tiap
 * tempat belum tentu berjarak sama dengan kartu lengkap, jadi tinggi baris
 * dibuat bisa diatur dari Pengaturan. Default 7,00 mm = tinggi baris kartu
 * lengkap (line-height 6,4 mm + padding 0,3 mm atas dan bawah).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->decimal('blanko_jarak_baris', 4, 2)->default(7.00)->after('blanko_geser_y');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->dropColumn('blanko_jarak_baris');
        });
    }
};
