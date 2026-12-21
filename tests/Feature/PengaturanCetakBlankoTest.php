<?php

namespace Tests\Feature;

use App\Models\PengaturanInstansi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Geseran cetak mode blanko dipakai sebagai margin halaman dan tidak boleh
 * mengubah area cetak kartu (145 × 195 mm) maupun kartu lengkap.
 */
class PengaturanCetakBlankoTest extends TestCase
{
    use RefreshDatabase;

    public function test_geseran_blanko_menggeser_margin_dan_area_cetak_tetap_setengah_folio(): void
    {
        $p = PengaturanInstansi::current();
        $p->update(['blanko_geser_x' => 2.5, 'blanko_geser_y' => -1.5]);

        $this->assertEquals(2.5, $p->blankoGeserX());
        $this->assertEquals(-1.5, $p->blankoGeserY());

        $m = $p->marginKartu(true);

        $this->assertEquals(12.5, $m['kiri'], 'Geseran positif harus menggeser isian ke kanan.');
        $this->assertEquals(5.5, $m['kanan']);
        $this->assertEquals(8.5, $m['atas'], 'Geseran negatif harus menggeser isian ke atas.');
        $this->assertEquals(11.5, $m['bawah']);

        // Kertas form instansi 163 × 215 mm; area cetak tetap 145 × 195 mm.
        $this->assertSame(['lebar' => 163.0, 'tinggi' => 215.0], $p->ukuranKertas(true));
        $this->assertEqualsWithDelta(145, 163 - $m['kiri'] - $m['kanan'], 0.01);
        $this->assertEqualsWithDelta(195, 215 - $m['atas'] - $m['bawah'], 0.01);

        // Kartu lengkap tetap 165 × 215 mm dan tidak terpengaruh geseran blanko.
        $this->assertSame(['lebar' => 165.0, 'tinggi' => 215.0], $p->ukuranKertas(false));
        $this->assertEquals(
            ['atas' => 10.0, 'kanan' => 10.0, 'bawah' => 10.0, 'kiri' => 10.0],
            $p->marginKartu(false)
        );
    }

    public function test_menyimpan_identitas_instansi_tidak_mereset_posisi_cetak(): void
    {
        PengaturanInstansi::current()->update([
            'blanko_geser_x' => 2,
            'blanko_geser_y' => -1,
            'blanko_jarak_baris' => 8.5,
        ]);

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('pengaturan.update'), [
                'nama' => 'PEMERINTAH KABUPATEN BOGOR',
                'unit' => 'Kecamatan Ciomas',
            ])->assertRedirect();

        $p = PengaturanInstansi::current()->fresh();

        $this->assertEquals(2.0, $p->blankoGeserX());
        $this->assertEquals(-1.0, $p->blankoGeserY());
        $this->assertEquals(8.5, $p->blankoJarakBaris());
    }
}
