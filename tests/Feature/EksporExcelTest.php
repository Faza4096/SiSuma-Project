<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\Support\XlsxBerkas;
use Tests\TestCase;

class EksporExcelTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_ekspor_excel_arsip_memuat_hanya_arsip_yang_terfilter(): void
    {
        $super = User::factory()->super()->create();

        $arsip = $this->suratMasuk($super, [
            'perihal' => 'Arsip untuk ekspor',
            'status' => 'diarsipkan',
            'lokasi_arsip' => 'Lemari A-1',
            'diarsipkan_pada' => now(),
            'diarsipkan_oleh' => $super->id,
        ]);
        $bukanArsip = $this->suratMasuk($super, ['perihal' => 'Belum diarsipkan']);

        $response = $this->actingAs($super)->get(route('arsip.ekspor'));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type'),
        );
        $this->assertStringContainsString('.xlsx', $response->headers->get('content-disposition'));

        $sheet = XlsxBerkas::dari($response->getContent())->sheet();

        $this->assertStringContainsString('LAPORAN ARSIP SURAT MASUK', $sheet);
        $this->assertStringContainsString('Lokasi Arsip', $sheet);
        $this->assertStringContainsString($arsip->perihal, $sheet);
        $this->assertStringContainsString('Lemari A-1', $sheet);
        $this->assertStringNotContainsString($bukanArsip->perihal, $sheet);
    }

    public function test_ekspor_excel_register_memuat_data_dan_tujuan(): void
    {
        $super = User::factory()->super()->create();
        $unit = $this->unit('UMPEG');
        $surat = $this->suratMasuk($super, ['perihal' => 'Register untuk ekspor']);
        $this->disposisi($surat, $super, [$unit]);

        $response = $this->actingAs($super)->get(route('register.ekspor'));

        $response->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('content-type'),
        );

        $sheet = XlsxBerkas::dari($response->getContent())->sheet();

        $this->assertStringContainsString('BUKU REGISTER SURAT MASUK', $sheet);
        $this->assertStringContainsString('Instruksi / Informasi', $sheet);
        $this->assertStringContainsString($surat->no_agenda, $sheet);
        $this->assertStringContainsString('Register untuk ekspor', $sheet);
        $this->assertStringContainsString($unit->nama, $sheet);
        $this->assertStringContainsString('Tindak lanjuti dan laporkan hasilnya.', $sheet);
    }

    public function test_ekspor_excel_register_mengikuti_filter_unit(): void
    {
        $super = User::factory()->super()->create();
        $unitA = $this->unit('UA');
        $unitB = $this->unit('UB');

        $milikA = $this->suratMasuk($super, ['perihal' => 'Perihal unit A']);
        $milikB = $this->suratMasuk($super, ['perihal' => 'Perihal unit B']);
        $this->disposisi($milikA, $super, [$unitA]);
        $this->disposisi($milikB, $super, [$unitB]);

        $response = $this->actingAs($super)->get(route('register.ekspor', ['unit' => $unitA->id]));

        $response->assertOk();

        $sheet = XlsxBerkas::dari($response->getContent())->sheet();

        $this->assertStringContainsString('Perihal unit A', $sheet);
        $this->assertStringNotContainsString('Perihal unit B', $sheet);
    }

    public function test_semua_ekspor_lolos_pemeriksaan_ooxml_ketat(): void
    {
        $super = User::factory()->super()->create();
        $unit = $this->unit('UMPEG');

        $this->suratMasuk($super, [
            'perihal' => 'Surat untuk pemeriksaan ketat',
            'status' => 'diarsipkan',
            'lokasi_arsip' => 'Lemari B-2',
            'diarsipkan_pada' => now(),
            'diarsipkan_oleh' => $super->id,
        ]);
        $surat = $this->suratMasuk($super, ['perihal' => 'Surat register ketat']);
        $this->disposisi($surat, $super, [$unit]);

        $ekspor = [
            'laporan' => route('laporan.ekspor'),
            'laporan tanpa hasil' => route('laporan.ekspor', ['status' => 'tidak-ada']),
            'arsip' => route('arsip.ekspor'),
            'register' => route('register.ekspor'),
        ];

        foreach ($ekspor as $nama => $url) {
            $response = $this->actingAs($super)->get($url);
            $response->assertOk();

            $berkas = XlsxBerkas::dari($response->getContent());
            $galat = $berkas->pelanggaran();

            $this->assertSame([], $galat, "Ekspor {$nama} melanggar aturan OOXML:\n- ".implode("\n- ", $galat));
            $this->assertStringContainsString('<worksheet', $berkas->sheet(), "Sheet ekspor {$nama} tidak terbaca.");
        }
    }

    public function test_pemeriksa_menolak_urutan_elemen_yang_melanggar_skema(): void
    {
        $sheet = $this->sheetLaporan();

        $this->assertSame([], XlsxBerkas::pelanggaranSheet($sheet), 'Berkas ekspor seharusnya lolos.');

        // Excel menolak sheet bila autoFilter ditulis setelah mergeCells.
        $rusak = preg_replace('/(<autoFilter [^>]*\/>)(<mergeCells.*<\/mergeCells>)/', '$2$1', $sheet, 1);

        $this->assertNotSame($sheet, $rusak, 'Mutasi urutan elemen gagal disiapkan.');

        $galat = XlsxBerkas::pelanggaranSheet($rusak);

        $this->assertNotEmpty($galat);
        $this->assertStringContainsString('urutan elemen', implode(' ', $galat));
    }

    public function test_pemeriksa_menolak_referensi_sel_yang_tidak_sah(): void
    {
        $sheet = $this->sheetLaporan();

        $rusak = preg_replace('/<c r="A1"/', '<c r="A1!"', $sheet, 1);

        $this->assertNotSame($sheet, $rusak, 'Mutasi referensi sel gagal disiapkan.');

        $galat = XlsxBerkas::pelanggaranSheet($rusak);

        $this->assertNotEmpty($galat);
        $this->assertStringContainsString('referensi sel', implode(' ', $galat));
    }

    private function sheetLaporan(): string
    {
        $super = User::factory()->super()->create();
        $this->suratMasuk($super, ['perihal' => 'Urutan elemen']);

        return XlsxBerkas::dari($this->actingAs($super)->get(route('laporan.ekspor'))->getContent())
            ->sheet();
    }
}
