<?php

namespace Tests\Feature;

use App\Models\Penomoran;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Regresi temuan audit sebelum demonstrasi: status akhir yang bisa mundur dan
 * penghapusan data master yang menabrak foreign key (respons 500).
 */
class PerbaikanPraDemoTest extends TestCase
{
    use BuatData, RefreshDatabase;

    public function test_status_dimusnahkan_tidak_mundur_saat_tindak_lanjut_diubah(): void
    {
        $super = User::factory()->super()->create();
        $surat = $this->suratMasuk($super);
        $tujuan = $this->disposisi($surat, $super, [$this->unit('UMPEG')])->tujuan()->first();

        $surat->update(['status' => 'dimusnahkan']);

        $this->actingAs($super)
            ->patch(route('tujuan.status', $tujuan), ['status' => 'diproses'])
            ->assertSessionHasNoErrors();

        $this->assertSame('dimusnahkan', $surat->fresh()->status);
        $this->assertSame('diproses', $tujuan->fresh()->status_tindak_lanjut);
    }
}
