<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor berita acara adalah nomor dokumen resmi, jadi tidak boleh ganda.
 * Kolomnya nullable: MySQL dan SQLite tetap mengizinkan banyak NULL, sehingga
 * usul yang masih draf (belum bernomor) tidak terpengaruh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usul_musnah', function (Blueprint $t) {
            $t->unique('berita_acara_nomor');
        });
    }

    public function down(): void
    {
        Schema::table('usul_musnah', function (Blueprint $t) {
            $t->dropUnique(['berita_acara_nomor']);
        });
    }
};
