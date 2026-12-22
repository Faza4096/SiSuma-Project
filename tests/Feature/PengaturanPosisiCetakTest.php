<?php

namespace Tests\Feature;

use App\Models\Disposisi;
use App\Models\PengaturanInstansi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Posisi cetak isian blanko: jarak baris dan geseran bisa disetel sendiri oleh
 * Administrator maupun staf (Super TU) tanpa mengubah kode, dan halaman uji
 * mencetak penanda koordinat tiap isian.
 */
class PengaturanPosisiCetakTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_jarak_baris_default_sama_dengan_kartu_lengkap(): void
    {
        $p = PengaturanInstansi::current();

        $this->assertEquals(7.0, $p->blankoJarakBaris());
        $this->assertEquals(6.4, $p->blankoLineHeight());
    }

    public function test_jarak_baris_dan_geseran_disimpan_serta_dipakai_mode_blanko(): void
    {
        $staf = User::factory()->super()->create();

        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_geser_x' => 1.5,
            'blanko_geser_y' => -2,
            'blanko_jarak_baris' => 9.4,
        ])->assertRedirect();

        $p = PengaturanInstansi::current()->fresh();

        $this->assertEquals(1.5, $p->blankoGeserX());
        $this->assertEquals(-2.0, $p->blankoGeserY());
        $this->assertEquals(9.4, $p->blankoJarakBaris());
        $this->assertEquals(8.8, $p->blankoLineHeight());

        $disposisi = $this->siapkanDisposisi($staf);

        $this->actingAs($staf)
            ->get(route('register.kartu', ['disposisi' => $disposisi, 'blanko' => 1]))
            ->assertOk()
            ->assertSee('line-height: 8.80mm', false);

        // Kartu lengkap tidak ikut berubah.
        $this->actingAs($staf)
            ->get(route('register.kartu', $disposisi))
            ->assertOk()
            ->assertDontSee('line-height: 8.80mm', false);
    }

    public function test_nilai_di_luar_batas_ditolak(): void
    {
        $staf = User::factory()->super()->create();

        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_jarak_baris' => 30,
        ])->assertSessionHasErrors('blanko_jarak_baris');

        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_jarak_baris' => 2,
        ])->assertSessionHasErrors('blanko_jarak_baris');

        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_jarak_baris' => 7,
            'blanko_geser_x' => 25,
            'blanko_geser_y' => 0,
        ])->assertSessionHasErrors('blanko_geser_x');
    }

    public function test_staf_bisa_menyetel_posisi_cetak_tanpa_membuka_pengaturan_instansi(): void
    {
        $staf = User::factory()->super()->create();

        $this->actingAs($staf)->get(route('pengaturan.cetak.edit'))
            ->assertOk()
            ->assertSee('blanko_jarak_baris')
            ->assertSee('blanko_geser_x')
            ->assertSee('blanko_geser_y');

        $this->actingAs($staf)->get(route('pengaturan.edit'))->assertForbidden();

        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('pengaturan.cetak.edit'))->assertOk();
    }

    public function test_halaman_uji_mencetak_penanda_posisi_isian(): void
    {
        $staf = User::factory()->super()->create();
        $this->siapkanDisposisi($staf);

        PengaturanInstansi::current()->update([
            'blanko_geser_x' => 1,
            'blanko_geser_y' => 2,
            'blanko_jarak_baris' => 8.5,
        ]);

        $this->actingAs($staf)->get(route('register.kalibrasi'))
            ->assertOk()
            ->assertSee('data-kalibrasi-area', false)
            ->assertSee('data-kalibrasi-penanda', false)
            ->assertSee('data-ukur="Dari"', false)
            ->assertSee('data-ukur="No. Surat"', false)
            ->assertSee('Jarak baris 8.5 mm')
            ->assertSee(asset('js/kalibrasi.js'), false)
            ->assertSee(route('pengaturan.cetak.edit'), false);

        $this->assertFileExists(public_path('js/kalibrasi.js'));
    }

    public function test_halaman_uji_punya_pembanding_dan_kontrol_pratinjau(): void
    {
        $staf = User::factory()->super()->create();
        $this->siapkanDisposisi($staf);

        $this->actingAs($staf)->get(route('register.kalibrasi'))
            ->assertOk()
            ->assertSee('data-kalibrasi-pembanding', false)
            ->assertSee('data-kalibrasi-berkas', false)
            ->assertSee('data-kalibrasi-opasitas', false)
            ->assertSee('data-kalibrasi-putar', false)
            ->assertSee('data-kalibrasi-foto-x', false)
            ->assertSee('data-kalibrasi-foto-y', false)
            ->assertSee('data-kalibrasi-skala', false)
            ->assertSee('data-kalibrasi-reset-foto', false)
            ->assertSee('data-kalibrasi-pembanding-gambar', false)
            ->assertSee('data-kalibrasi-x', false)
            ->assertSee('data-kalibrasi-y', false)
            ->assertSee('data-kalibrasi-baris', false)
            ->assertSee('data-kalibrasi-ukuran', false)
            ->assertSee('data-kalibrasi-posisi', false)
            ->assertSee('data-kalibrasi-reset', false)
            ->assertSee('data-kalibrasi-tanda', false)
            ->assertSee('name="blanko_geser_x"', false)
            ->assertSee('name="blanko_jarak_baris"', false)
            ->assertSee('name="blanko_ukuran_teks"', false)
            ->assertSee('name="blanko_posisi_isian"', false)
            ->assertSee(route('pengaturan.cetak.update'), false);
    }

    public function test_ukuran_teks_dan_geseran_bebas_per_isian_disimpan_dan_dipakai_mode_blanko(): void
    {
        $staf = User::factory()->super()->create();

        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_geser_x' => 0,
            'blanko_geser_y' => 0,
            'blanko_jarak_baris' => 7,
            'blanko_ukuran_teks' => 12.5,
            'blanko_posisi_isian' => json_encode([
                'dari' => ['x' => 2.5, 'y' => -1.5],
                'no_surat' => ['x' => 0, 'y' => 3],
                'tidak_dikenal' => ['x' => 9, 'y' => 9],
            ]),
        ])->assertRedirect();

        $p = PengaturanInstansi::current()->fresh();

        $this->assertEquals(12.5, $p->blankoUkuranTeks());
        $this->assertSame([
            'dari' => ['x' => 2.5, 'y' => -1.5],
            'no_surat' => ['x' => 0.0, 'y' => 3.0],
        ], $p->blankoPosisiIsian());

        $disposisi = $this->siapkanDisposisi($staf);

        $this->actingAs($staf)
            ->get(route('register.kartu', ['disposisi' => $disposisi, 'blanko' => 1]))
            ->assertOk()
            ->assertSee('font-size: 12.50pt', false)
            ->assertSee('position:relative;left:2.50mm;top:-1.50mm;', false);

        // Kartu lengkap tidak ikut berubah.
        $this->actingAs($staf)
            ->get(route('register.kartu', $disposisi))
            ->assertOk()
            ->assertDontSee('font-size: 12.50pt', false)
            ->assertDontSee('position:relative;left:2.50mm', false);

        // Nilai ukuran teks di luar batas ditolak.
        $this->actingAs($staf)->put(route('pengaturan.cetak.update'), [
            'blanko_jarak_baris' => 7,
            'blanko_geser_x' => 0,
            'blanko_geser_y' => 0,
            'blanko_ukuran_teks' => 30,
        ])->assertSessionHasErrors('blanko_ukuran_teks');
    }

    public function test_halaman_uji_tetap_terbuka_tanpa_kartu_register(): void
    {
        $this->assertSame(0, Disposisi::query()->count());

        $this->actingAs(User::factory()->super()->create())
            ->get(route('register.kalibrasi'))
            ->assertOk()
            ->assertSee('penggaris tetap bisa dicetak');
    }

    private function siapkanDisposisi(User $user): Disposisi
    {
        return $this->disposisi($this->suratMasuk($user), $user, [$this->unit('TU')]);
    }
}
