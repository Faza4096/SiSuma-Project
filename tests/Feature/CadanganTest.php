<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use PDO;
use PharData;
use Tests\TestCase;

class CadanganTest extends TestCase
{
    use RefreshDatabase;

    private string $folder;

    private string $sumber;

    protected function setUp(): void
    {
        parent::setUp();

        // Folder unik per tes: PharData menyimpan cache per jalur berkas.
        $this->folder = storage_path('framework/testing/cadangan-'.uniqid());
        $this->sumber = storage_path('framework/testing/berkas-app-'.uniqid());

        File::deleteDirectory($this->folder);
        File::deleteDirectory($this->sumber);
        File::ensureDirectoryExists($this->folder);
        File::ensureDirectoryExists($this->sumber);

        config([
            'sisuma.cadangan.folder' => $this->folder,
            'sisuma.cadangan.sumber' => $this->sumber,
            // Pakai dump PDO agar tes tidak bergantung pada biner mysqldump.
            'sisuma.cadangan.mysqldump' => null,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        File::deleteDirectory($this->sumber);

        parent::tearDown();
    }

    public function test_perintah_mencadangkan_basis_data_dan_berkas_storage(): void
    {
        $user = User::factory()->super()->create();
        File::ensureDirectoryExists($this->sumber.'/lampiran');
        File::put($this->sumber.'/lampiran/uji.txt', 'isi berkas uji');

        $this->cadangkan(['--simpan' => 3])->assertExitCode(0);

        $cadangan = $this->berkasCadangan();
        $this->assertCount(1, $cadangan);
        $this->assertMatchesRegularExpression('/^cadangan-\d{8}-\d{6}\.tar\.gz$/', $cadangan[0]);

        $tar = new PharData($this->folder.'/'.$cadangan[0]);

        $this->assertTrue(isset($tar['database.sql']));
        $sql = $tar['database.sql']->getContent();
        $this->assertStringContainsString('CREATE TABLE', $sql);
        $this->assertStringContainsString($user->email, $sql);

        $this->assertTrue(isset($tar['storage-app/lampiran/uji.txt']));
        $this->assertSame('isi berkas uji', $tar['storage-app/lampiran/uji.txt']->getContent());

        // Folder sementara tidak boleh tertinggal.
        $this->assertSame([], array_filter(scandir($this->folder), fn ($n) => str_starts_with((string) $n, 'tmp-')));
    }

    public function test_dump_cadangan_dapat_dipulihkan_ke_basis_data_baru(): void
    {
        $user = User::factory()->admin()->create(['name' => 'Pemulihan Uji']);

        $this->cadangkan(['--simpan' => 1])->assertExitCode(0);

        $cadangan = $this->berkasCadangan();
        $sql = (new PharData($this->folder.'/'.$cadangan[0]))['database.sql']->getContent();

        $baru = new PDO('sqlite::memory:');
        $baru->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $baru->exec($sql);

        $nama = $baru->query('select name from users where email = '.$baru->quote($user->email))->fetchColumn();

        $this->assertSame('Pemulihan Uji', $nama);
        $this->assertGreaterThan(0, (int) $baru->query('select count(*) from migrations')->fetchColumn());
    }

    public function test_rotasi_menyisakan_jumlah_cadangan_terbaru(): void
    {
        foreach (['20260101-010101', '20260102-010101', '20260103-010101'] as $waktu) {
            File::put($this->folder."/cadangan-{$waktu}.tar.gz", 'cadangan lama');
        }

        $this->cadangkan(['--simpan' => 2])
            ->expectsOutputToContain('Rotasi: 2 cadangan lama dihapus')
            ->assertExitCode(0);

        $cadangan = $this->berkasCadangan();

        $this->assertCount(2, $cadangan);
        $this->assertSame('cadangan-20260103-010101.tar.gz', $cadangan[0]);
        $this->assertStringStartsWith('cadangan-', $cadangan[1]);
        $this->assertNotSame('cadangan-20260103-010101.tar.gz', $cadangan[1]);
    }

    public function test_perintah_menolak_simpan_kurang_dari_satu(): void
    {
        $this->cadangkan(['--simpan' => 0])->assertExitCode(1);

        $this->assertSame([], $this->berkasCadangan());
    }

    public function test_cadangan_terjadwal_bersama_schedule_run(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('sisuma:cadangkan', Artisan::output());
    }

    /** @param array<string, mixed> $opsi */
    private function cadangkan(array $opsi): PendingCommand
    {
        return $this->artisan('sisuma:cadangkan', $opsi);
    }

    /** @return array<int, string> */
    private function berkasCadangan(): array
    {
        $daftar = array_values(array_filter(
            scandir($this->folder) ?: [],
            fn ($nama) => preg_match('/^cadangan-\d{8}-\d{6}(-\d+)?\.tar\.gz$/', (string) $nama) === 1,
        ));

        sort($daftar);

        return $daftar;
    }
}
