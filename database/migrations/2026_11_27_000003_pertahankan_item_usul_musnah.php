<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Berita acara yang sudah terbit harus tetap memuat daftar arsipnya walau surat
 * dihapus permanen. Karena itu relasi item ke surat dibuat nullable dengan
 * ON DELETE SET NULL; data arsip pada item sudah berupa salinan (snapshot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->dropForeign(['surat_masuk_id']);
        });

        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->unsignedBigInteger('surat_masuk_id')->nullable()->change();
        });

        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->foreign('surat_masuk_id')->references('id')->on('surat_masuk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        // Item tanpa surat tidak dapat memenuhi relasi wajib; dibuang lebih dahulu.
        DB::table('usul_musnah_item')->whereNull('surat_masuk_id')->delete();

        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->dropForeign(['surat_masuk_id']);
        });

        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->unsignedBigInteger('surat_masuk_id')->nullable(false)->change();
        });

        Schema::table('usul_musnah_item', function (Blueprint $t) {
            $t->foreign('surat_masuk_id')->references('id')->on('surat_masuk')->cascadeOnDelete();
        });
    }
};
