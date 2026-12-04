<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Modul surat keluar sudah tidak ada di aplikasi (hanya surat masuk yang
 * dikelola). Tabel, kolom relasi, dan nomor urut yang tersisa dibuang agar
 * skema tidak menyimpan data yang tidak dapat diakses lagi dari antarmuka.
 *
 * Data surat_keluar lama tidak dapat dipulihkan oleh down(); ekspor lebih
 * dahulu bila masih dibutuhkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disposisi', function (Blueprint $t) {
            $t->dropConstrainedForeignId('surat_keluar_id');
        });

        DB::table('penomoran')->where('jenis', 'keluar')->delete();

        Schema::dropIfExists('surat_keluar');
    }

    public function down(): void
    {
        // Skema dikembalikan tanpa isi; baris lama tidak disimpan di mana pun.
        Schema::create('surat_keluar', function (Blueprint $t) {
            $t->id();
            $t->string('no_surat')->unique();
            $t->date('tgl_surat');
            $t->foreignId('instansi_id')->constrained('instansi');
            $t->foreignId('klasifikasi_id')->nullable()->constrained('klasifikasi')->nullOnDelete();
            $t->foreignId('unit_id')->constrained('unit_kerja');
            $t->string('hal');
            $t->string('sifat', 20)->default('biasa');
            $t->string('lampiran_ket')->default('-');
            $t->text('isi_ringkas')->nullable();
            $t->string('status', 20)->default('draf');
            $t->foreignId('penandatangan_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('dibuat_oleh')->constrained('users');
            $t->foreignId('surat_masuk_id')->nullable()->constrained('surat_masuk')->nullOnDelete();
            $t->string('file_final_path')->nullable();
            $t->string('file_final_nama')->nullable();
            $t->date('tgl_kirim')->nullable();
            $t->string('penerima')->nullable();
            $t->string('metode_kirim', 50)->nullable();
            $t->string('no_bukti_kirim')->nullable();
            $t->text('catatan_revisi')->nullable();
            $t->timestamp('diajukan_pada')->nullable();
            $t->timestamp('disetujui_pada')->nullable();
            $t->timestamp('diarsipkan_pada')->nullable();
            $t->foreignId('diarsipkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::table('disposisi', function (Blueprint $t) {
            $t->foreignId('surat_keluar_id')->nullable()->after('surat_masuk_id')
                ->constrained('surat_keluar')->nullOnDelete();
        });
    }
};
