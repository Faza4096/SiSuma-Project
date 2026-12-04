<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tindak lanjut berita acara: kapan dan oleh siapa arsip benar-benar
 * dimusnahkan. Surat terkait lalu berstatus "dimusnahkan" sehingga keluar dari
 * daftar Diarsipkan, sementara catatannya tetap ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usul_musnah', function (Blueprint $t) {
            $t->date('dimusnahkan_pada')->nullable()->after('ditetapkan_oleh');
            $t->foreignId('dimusnahkan_oleh')->nullable()->after('dimusnahkan_pada')
                ->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('usul_musnah', function (Blueprint $t) {
            $t->dropConstrainedForeignId('dimusnahkan_oleh');
            $t->dropColumn('dimusnahkan_pada');
        });
    }
};
