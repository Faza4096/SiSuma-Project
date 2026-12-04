<?php

use Carbon\Carbon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retensi arsip: kebijakan per klasifikasi (aktif/inaktif/permanen + jumlah
 * tahun), salinan kebijakan pada surat saat diarsipkan, serta usul musnah dan
 * berita acaranya.
 *
 * Salinan pada surat_masuk sengaja dibuat agar perubahan klasifikasi di
 * kemudian hari tidak mengubah status retensi arsip yang sudah tersimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('penomoran', function (Blueprint $t) {
            // Jenis nomor bertambah (usul_musnah, berita_acara); enum lama dibatasi.
            $t->string('jenis', 30)->change();
        });

        Schema::table('klasifikasi', function (Blueprint $t) {
            $t->string('retensi_kategori', 20)->nullable()->after('uraian');
            $t->unsignedSmallInteger('retensi_tahun')->nullable()->after('retensi_kategori');
        });

        Schema::table('surat_masuk', function (Blueprint $t) {
            $t->string('retensi_kategori', 20)->nullable()->after('diarsipkan_oleh');
            $t->unsignedSmallInteger('retensi_tahun')->nullable()->after('retensi_kategori');
            $t->date('retensi_sampai')->nullable()->after('retensi_tahun');
            $t->index('retensi_sampai');
        });

        Schema::create('usul_musnah', function (Blueprint $t) {
            $t->id();
            $t->string('nomor', 60)->unique();
            $t->date('tanggal');
            $t->text('keterangan')->nullable();
            $t->string('status', 20)->default('draf');
            $t->string('berita_acara_nomor', 60)->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('ditetapkan_pada')->nullable();
            $t->foreignId('ditetapkan_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('usul_musnah_item', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usul_musnah_id')->constrained('usul_musnah')->cascadeOnDelete();
            // Satu arsip hanya boleh masuk satu usul/berita acara.
            $t->foreignId('surat_masuk_id')->unique()->constrained('surat_masuk')->cascadeOnDelete();
            $t->string('no_agenda', 60);
            $t->string('no_surat', 100);
            $t->string('perihal', 255);
            $t->string('retensi_kategori', 20)->nullable();
            $t->unsignedSmallInteger('retensi_tahun')->nullable();
            $t->date('retensi_sampai')->nullable();
            $t->timestamps();
        });

        $this->isiUlangRetensi();
    }

    public function down(): void
    {
        Schema::dropIfExists('usul_musnah_item');
        Schema::dropIfExists('usul_musnah');

        Schema::table('surat_masuk', function (Blueprint $t) {
            $t->dropIndex(['retensi_sampai']);
            $t->dropColumn(['retensi_kategori', 'retensi_tahun', 'retensi_sampai']);
        });

        Schema::table('klasifikasi', function (Blueprint $t) {
            $t->dropColumn(['retensi_kategori', 'retensi_tahun']);
        });
    }

    /** Arsip yang sudah ada memakai kebijakan klasifikasinya saat dimigrasikan. */
    private function isiUlangRetensi(): void
    {
        $baris = DB::table('surat_masuk')
            ->join('klasifikasi', 'klasifikasi.id', '=', 'surat_masuk.klasifikasi_id')
            ->where('surat_masuk.status', 'diarsipkan')
            ->whereNotNull('surat_masuk.diarsipkan_pada')
            ->select([
                'surat_masuk.id',
                'surat_masuk.diarsipkan_pada',
                'klasifikasi.retensi_kategori',
                'klasifikasi.retensi_tahun',
            ])
            ->get();

        foreach ($baris as $s) {
            $kategori = $s->retensi_kategori;
            $tahun = (int) ($s->retensi_tahun ?? 0);
            $sampai = null;

            if (in_array($kategori, ['aktif', 'inaktif'], true) && $tahun > 0) {
                $sampai = Carbon::parse($s->diarsipkan_pada)->addYears($tahun)->toDateString();
            }

            DB::table('surat_masuk')->where('id', $s->id)->update([
                'retensi_kategori' => $kategori,
                'retensi_tahun' => in_array($kategori, ['aktif', 'inaktif'], true) ? ($tahun ?: null) : null,
                'retensi_sampai' => $sampai,
            ]);
        }
    }
};
