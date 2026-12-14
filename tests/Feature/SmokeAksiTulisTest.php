<?php

namespace Tests\Feature;

use App\Models\Instansi;
use App\Models\Klasifikasi;
use App\Models\Role;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Pemeriksaan menyeluruh aksi tulis: data master, pengguna, profil,
 * notifikasi, lampiran, arsip, dan tindak lanjut register.
 */
class SmokeAksiTulisTest extends TestCase
{
    use BuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_crud_data_master(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('unit-kerja.store'), ['kode' => 'UNEW', 'nama' => 'Unit Baru'])
            ->assertRedirect(route('unit-kerja.index'));
        $this->assertDatabaseHas('unit_kerja', ['kode' => 'UNEW', 'nama' => 'Unit Baru']);

        $unit = UnitKerja::where('kode', 'UNEW')->firstOrFail();
        $this->actingAs($admin)->put(route('unit-kerja.update', $unit), ['kode' => 'UNEW', 'nama' => 'Unit Diubah'])
            ->assertRedirect(route('unit-kerja.index'));
        $this->assertSame('Unit Diubah', $unit->fresh()->nama);

        $this->actingAs($admin)->delete(route('unit-kerja.destroy', $unit))
            ->assertRedirect(route('unit-kerja.index'));
        $this->assertDatabaseMissing('unit_kerja', ['kode' => 'UNEW']);

        // Klasifikasi dengan retensi.
        $this->actingAs($admin)->post(route('klasifikasi.store'), [
            'kode' => '005.1', 'uraian' => 'Hukum', 'retensi_kategori' => 'aktif', 'retensi_tahun' => 3,
        ])->assertRedirect(route('klasifikasi.index'));
        $this->assertDatabaseHas('klasifikasi', ['kode' => '005.1', 'retensi_kategori' => 'aktif', 'retensi_tahun' => 3]);

        $klas = Klasifikasi::where('kode', '005.1')->firstOrFail();
        $this->actingAs($admin)->put(route('klasifikasi.update', $klas), [
            'kode' => '005.1', 'uraian' => 'Hukum Diubah', 'retensi_kategori' => 'permanen',
        ])->assertRedirect(route('klasifikasi.index'));
        $this->assertNull($klas->fresh()->retensi_tahun);
        $this->assertSame('permanen', $klas->fresh()->retensi_kategori);

        $this->actingAs($admin)->delete(route('klasifikasi.destroy', $klas))
            ->assertRedirect(route('klasifikasi.index'));
        $this->assertDatabaseMissing('klasifikasi', ['kode' => '005.1']);

        // Instansi.
        $this->actingAs($admin)->post(route('instansi.store'), ['nama' => 'Instansi Baru', 'email' => 'baru@contoh.id'])
            ->assertRedirect(route('instansi.index'));
        $this->assertDatabaseHas('instansi', ['nama' => 'Instansi Baru']);

        $instansi = Instansi::where('nama', 'Instansi Baru')->firstOrFail();
        $this->actingAs($admin)->put(route('instansi.update', $instansi), ['nama' => 'Instansi Ubah'])
            ->assertRedirect(route('instansi.index'));
        $this->assertSame('Instansi Ubah', $instansi->fresh()->nama);

        $this->actingAs($admin)->delete(route('instansi.destroy', $instansi))
            ->assertRedirect(route('instansi.index'));
        $this->assertDatabaseMissing('instansi', ['nama' => 'Instansi Ubah']);
    }

    public function test_administrasi_pengguna_dan_pengaturan(): void
    {
        $admin = User::factory()->admin()->create();
        Role::firstOrCreate(['nama' => 'super']);
        $roleSuper = Role::where('nama', 'super')->firstOrFail();
        $unit = $this->unit('UMPEG');

        $this->actingAs($admin)->post(route('pengguna.store'), [
            'name' => 'Pengguna Baru',
            'email' => 'pengguna.baru@contoh.id',
            'role_id' => $roleSuper->id,
            'unit_id' => $unit->id,
            'password' => 'Rahasia12345',
        ])->assertRedirect(route('pengguna.index'));

        $user = User::where('email', 'pengguna.baru@contoh.id')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertTrue(Hash::check('Rahasia12345', $user->password));

        $this->actingAs($admin)->put(route('pengguna.update', $user), [
            'name' => 'Pengguna Diubah',
            'email' => 'pengguna.baru@contoh.id',
            'role_id' => $roleSuper->id,
            'unit_id' => $unit->id,
            'aktif' => '1',
        ])->assertRedirect(route('pengguna.index'));
        $this->assertSame('Pengguna Diubah', $user->fresh()->name);

        // Pencarian daftar pengguna.
        $this->actingAs($admin)->get(route('pengguna.index', ['cari' => 'Diubah', 'role' => 'super']))->assertOk();

        $this->actingAs($admin)->put(route('pengaturan.update'), [
            'nama' => 'Pemerintah Kabupaten Bogor',
            'unit' => 'Dinas Uji',
            'alamat' => 'Jalan Uji 1',
            'email' => 'dinas@contoh.id',
        ])->assertRedirect();

        $this->assertDatabaseHas('pengaturan_instansi', ['nama' => 'Pemerintah Kabupaten Bogor', 'unit' => 'Dinas Uji']);

        $this->actingAs($admin)->put(route('pengaturan.cetak.update'), [
            'blanko_jarak_baris' => 8, 'blanko_geser_x' => 1.5, 'blanko_geser_y' => -2,
        ])->assertRedirect();

        $this->assertDatabaseHas('pengaturan_instansi', ['blanko_jarak_baris' => 8]);
    }

    public function test_profil_notifikasi_dan_lampiran(): void
    {
        $super = User::factory()->super()->create();

        $this->actingAs($super)->patch(route('profile.update'), [
            'name' => 'Nama Baru',
            'email' => $super->email,
        ])->assertRedirect(route('profile.edit'));
        $this->assertSame('Nama Baru', $super->fresh()->name);

        $this->actingAs($super)->post(route('profile.foto.unggah'), [
            'foto' => UploadedFile::fake()->image('foto.jpg', 300, 300),
        ])->assertRedirect(route('profile.edit'));
        $this->assertNotNull($super->fresh()->foto_profil);

        $this->actingAs($super)->get(route('profile.foto', $super))->assertOk();

        $this->actingAs($super)->delete(route('profile.foto.hapus'))->assertRedirect(route('profile.edit'));
        $this->assertNull($super->fresh()->foto_profil);

        // Notifikasi: baca satu dan baca semua.
        $id = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id,
            'type' => 'App\\Notifications\\StatusTindakLanjut',
            'notifiable_type' => User::class,
            'notifiable_id' => $super->id,
            'data' => json_encode(['url' => route('notifikasi.index'), 'pesan' => 'Uji']),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($super)->get(route('notifikasi.baca', $id))->assertRedirect(route('notifikasi.index'));
        $this->assertNotNull(DB::table('notifications')->where('id', $id)->value('read_at'));

        $id2 = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $id2,
            'type' => 'App\\Notifications\\StatusTindakLanjut',
            'notifiable_type' => User::class,
            'notifiable_id' => $super->id,
            'data' => json_encode(['url' => route('notifikasi.index')]),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($super)->post(route('notifikasi.baca-semua'))->assertRedirect();
        $this->assertNotNull(DB::table('notifications')->where('id', $id2)->value('read_at'));

        // Lampiran: unggah, unduh, hapus.
        $surat = $this->suratMasuk($super);

        $this->actingAs($super)->post(route('surat-masuk.lampiran.store', $surat), [
            'berkas' => UploadedFile::fake()->create('scan.pdf', 100, 'application/pdf'),
            'jenis' => 'scan',
        ])->assertRedirect();

        $lampiran = $surat->lampiran()->firstOrFail();
        Storage::disk('local')->assertExists($lampiran->path);

        $this->actingAs($super)->get(route('lampiran.unduh', $lampiran))->assertOk();
        $this->actingAs($super)->delete(route('lampiran.hapus', $lampiran))->assertRedirect();
        $this->assertDatabaseMissing('lampiran', ['id' => $lampiran->id]);
    }

    public function test_arsip_dan_tindak_lanjut_register(): void
    {
        $super = User::factory()->super()->create();
        $unit = $this->unit('UMPEG');

        $selesai = $this->suratMasuk($super, ['status' => 'selesai']);

        $this->actingAs($super)->patch(route('surat-masuk.arsipkan', $selesai), [
            'lokasi_arsip' => 'Rak B-3',
        ])->assertRedirect();

        $this->assertSame('diarsipkan', $selesai->fresh()->status);
        $this->assertSame('Rak B-3', $selesai->fresh()->lokasi_arsip);

        // Tindak lanjut: status, unggah bukti, unduh, hapus bukti.
        $surat = $this->suratMasuk($super);
        $disposisi = $this->disposisi($surat, $super, [$unit]);
        $tujuan = $disposisi->tujuan()->firstOrFail();

        $this->actingAs($super)->patch(route('tujuan.status', $tujuan), [
            'status' => 'diproses', 'catatan' => 'Dikerjakan',
        ])->assertRedirect();
        $this->assertSame('diproses', $tujuan->fresh()->status_tindak_lanjut);

        $this->actingAs($super)->post(route('tujuan.bukti', $tujuan), [
            'bukti' => UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
            'catatan' => 'Bukti uji',
        ])->assertRedirect();
        $this->assertNotNull($tujuan->fresh()->bukti_path);

        $this->actingAs($super)->get(route('tujuan.bukti.unduh', $tujuan))->assertOk();
        $this->actingAs($super)->delete(route('tujuan.bukti.hapus', $tujuan))->assertRedirect();
        $this->assertNull($tujuan->fresh()->bukti_path);

        // Pulihkan dari arsip terhapus.
        $hapus = $this->suratMasuk($super);
        $hapus->delete();
        $this->actingAs($super)->patch(route('surat-masuk.pulihkan', $hapus))->assertRedirect();
        $this->assertNull($hapus->fresh()->deleted_at);
    }
}
