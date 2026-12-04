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
