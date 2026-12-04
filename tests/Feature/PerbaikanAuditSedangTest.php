<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/** Regresi temuan prioritas sedang hasil audit fitur. */
class PerbaikanAuditSedangTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_daftar_dan_form_pengguna_menampilkan_status_akun(): void
    {
        $admin = User::factory()->admin()->create();
        $nonaktif = User::factory()->super()->create(['aktif' => false]);

        $this->actingAs($admin)
            ->get(route('pengguna.index'))
            ->assertOk()
            ->assertSee('Status')
            ->assertSee('Nonaktif');

        $this->actingAs($admin)
            ->get(route('pengguna.edit', $nonaktif))
            ->assertOk()
            ->assertSee('Akun aktif');
    }

    public function test_admin_dapat_menonaktifkan_dan_mengaktifkan_akun(): void
    {
        $admin = User::factory()->admin()->create();
        $super = User::factory()->super()->create();

        $isian = [
            'name' => $super->name,
            'email' => $super->email,
            'role_id' => $super->role_id,
            'unit_id' => $super->unit_id,
        ];

        $this->actingAs($admin)
            ->put(route('pengguna.update', $super), $isian + ['aktif' => '0'])
            ->assertRedirect(route('pengguna.index'));

        $this->assertFalse($super->fresh()->aktif);

        $this->actingAs($admin)
            ->put(route('pengguna.update', $super), $isian + ['aktif' => '1'])
            ->assertRedirect(route('pengguna.index'));

        $this->assertTrue($super->fresh()->aktif);
    }

    public function test_admin_tidak_dapat_menonaktifkan_akun_sendiri(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->put(route('pengguna.update', $admin), [
                'name' => $admin->name,
                'email' => $admin->email,
                'role_id' => $admin->role_id,
                'unit_id' => $admin->unit_id,
                'aktif' => '0',
            ])
            ->assertSessionHas('err');

        $this->assertTrue($admin->fresh()->aktif);
    }

    public function test_laporan_dipaginasi_dengan_ringkasan_seluruh_hasil(): void
    {
        $super = User::factory()->super()->create();

        for ($i = 0; $i < 23; $i++) {
            $this->suratMasuk($super);
        }

        $respon = $this->actingAs($super)->get(route('laporan.index'))->assertOk();

        $data = $respon->viewData('data');
        $this->assertSame(23, $data->total());
        $this->assertSame(20, $data->perPage());
        $this->assertCount(20, $data->items());
        $this->assertSame(23, (int) $respon->viewData('ringkasan')['diterima']);
        $respon->assertSee('Total 23 surat');
    }
}
