<?php

namespace Tests\Feature;

use App\Models\Penomoran;
use App\Models\SuratMasuk;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PDOException;
use Tests\Concerns\BuatData;
use Tests\TestCase;

class PenomoranAgendaTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    /**
     * Penghitung nomor disimpan per unit, sedangkan no_agenda unik lintas unit
     * (termasuk baris yang sudah dihapus). Nomor yang terpakai harus dilewati,
     * bukan memicu error 500.
     */
    public function test_nomor_agenda_melewati_nomor_terpakai_lintas_unit_termasuk_arsip_terhapus(): void
    {
        $unitA = $this->unit('TU');
        $unitB = $this->unit('UMPEG');
        $admin = User::factory()->admin()->unit($unitA)->create();
        $super = User::factory()->super()->unit($unitB)->create();
        $bulan = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][now()->month];
        $tahun = now()->year;

        $this->suratMasuk($super, ['no_agenda' => "AGD/0002/{$bulan}/{$tahun}"]);
        $this->suratMasuk($super, ['no_agenda' => "AGD/0003/{$bulan}/{$tahun}"])->delete();
        Penomoran::create([
            'unit_id' => $unitA->id,
            'jenis' => 'agenda',
            'tahun' => $tahun,
            'terakhir' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('surat-masuk.store'), $this->dataSurat('000.1.5/701-BAPPENDA'))
            ->assertSessionHasNoErrors();

        $masuk = SuratMasuk::where('no_surat', '000.1.5/701-BAPPENDA')->firstOrFail();

        $this->assertSame("AGD/0004/{$bulan}/{$tahun}", $masuk->no_agenda);
    }

    /**
     * Celah sempit antara memilih nomor dan menyimpan: bila unique index
     * menolak nomor yang keburu dipakai unit lain, penyimpanan diulang dan
     * surat tetap tersimpan satu kali tanpa error 500.
     */
    public function test_penyimpanan_diulang_saat_nomor_agenda_ditolak_unique_index(): void
    {
        $admin = User::factory()->admin()->unit($this->unit('TU'))->create();
        $percobaan = 0;

        SuratMasuk::creating(function () use (&$percobaan) {
            if (++$percobaan === 1) {
                throw $this->tolakanNomorAgenda();
            }
        });

        $this->actingAs($admin)
            ->post(route('surat-masuk.store'), $this->dataSurat('000.1.5/702-BAPPENDA'))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, $percobaan);
        $this->assertSame(1, SuratMasuk::count());
        $this->assertStringStartsWith('AGD/0001/', SuratMasuk::firstOrFail()->no_agenda);
    }

    /** Pengulangan berhenti pada batas, jadi bentrok terus-menerus tidak menggantung. */
    public function test_pengulangan_berhenti_setelah_batas_percobaan(): void
    {
        $admin = User::factory()->admin()->unit($this->unit('TU'))->create();
        $percobaan = 0;

        SuratMasuk::creating(function () use (&$percobaan) {
            $percobaan++;

            throw $this->tolakanNomorAgenda();
        });

        try {
            $this->withoutExceptionHandling()
                ->actingAs($admin)
                ->post(route('surat-masuk.store'), $this->dataSurat());
            $this->fail('Penyimpanan seharusnya berhenti dengan exception.');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertSame(3, $percobaan);
        }

        $this->assertSame(0, SuratMasuk::count());
        $this->assertSame(0, Penomoran::count());
    }

    private function dataSurat(string $noSurat = '000.1.5/701-BAPPENDA'): array
    {
        return [
            'instansi_id' => $this->instansi()->id,
            'no_surat' => $noSurat,
            'tgl_surat' => now()->subDay()->toDateString(),
            'tgl_diterima' => now()->toDateString(),
            'klasifikasi_id' => $this->klasifikasi()->id,
            'perihal' => 'Undangan Rapat Koordinasi',
            'sifat' => 'biasa',
        ];
    }

    private function tolakanNomorAgenda(): UniqueConstraintViolationException
    {
        return new UniqueConstraintViolationException(
            'sqlite',
            'insert into "surat_masuk" ("no_agenda") values (?)',
            ['AGD/0001/XI/2026'],
            new PDOException('UNIQUE constraint failed: surat_masuk.no_agenda'),
        );
    }
}
