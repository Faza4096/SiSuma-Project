<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ukuran teks isian (pt) dan geseran bebas per isian (mm) untuk cetak mode
 * blanko. Posisi per isian disimpan sebagai JSON {kunci: {x, y}} supaya tiap
 * isian bisa dicocokkan sendiri dengan garis form instansi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->decimal('blanko_ukuran_teks', 4, 2)->default(10.00)->after('blanko_jarak_baris');
            $table->json('blanko_posisi_isian')->nullable()->after('blanko_ukuran_teks');
        });
    }

    public function down(): void
    {
        Schema::table('pengaturan_instansi', function (Blueprint $table) {
            $table->dropColumn(['blanko_ukuran_teks', 'blanko_posisi_isian']);
        });
    }
};
