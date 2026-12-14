<?php

namespace Tests\Feature;

use App\Models\Disposisi;
use App\Models\DisposisiTujuan;
use App\Models\Lampiran;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Models\UsulMusnah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Matriks izin seluruh rute GET.
 *
 * Ekspektasi ditulis tangan di RUTE, bukan dibaca dari middleware. Rute baru
 * yang lupa didaftarkan di sini akan menggagalkan uji, jadi rute tanpa
 * middleware role tidak bisa lolos diam-diam.
 */
class MatriksIzinRuteTest extends TestCase
{
    use BuatData, RefreshDatabase;

    /** [tamu, Super TU, Administrator] */
    private const TAMU = [200, 302, 302];

    private const MASUK = [302, 200, 200];

    private const ADMIN = [302, 403, 200];

    /** Rute bawaan kerangka yang memang tidak diberi nama. */
    private const TANPA_NAMA = ['/', 'up'];

    private const RUTE = [
        // Halaman masuk.
        'login' => self::TAMU,
        'password.request' => self::TAMU,
        'password.reset' => self::TAMU,

        // Halaman untuk semua akun yang sudah masuk.
        'dashboard' => self::MASUK,
        'password.confirm' => self::MASUK,
        'password.wajib.edit' => self::MASUK,
        'surat-masuk.index' => self::MASUK,
        'surat-masuk.show' => self::MASUK,
        'register.index' => self::MASUK,
        'register.ekspor' => self::MASUK,
        'register.kalibrasi' => self::MASUK,
        'register.cetak' => self::MASUK,
        'register.kartu' => self::MASUK,
        'register.pdf' => self::MASUK,
        'tujuan.bukti.unduh' => self::MASUK,
        'lampiran.unduh' => self::MASUK,
        'arsip.index' => self::MASUK,
        'arsip.ekspor' => self::MASUK,
        'arsip.pdf' => self::MASUK,
        'laporan.index' => self::MASUK,
        'laporan.tindak-lanjut' => self::MASUK,
        'laporan.ekspor' => self::MASUK,
        'laporan.pdf' => self::MASUK,
        'notifikasi.index' => self::MASUK,
        'profile.edit' => self::MASUK,
        'profile.foto' => self::MASUK,

        // Halaman register dan retensi: Administrator dan Super TU.
        'surat-masuk.create' => self::MASUK,
        'surat-masuk.sampah' => self::MASUK,
        'surat-masuk.edit' => self::MASUK,
        'surat-masuk.hapus-permanen.form' => self::MASUK,
        'register.form' => self::MASUK,
        'retensi.index' => self::MASUK,
        'retensi.show' => self::MASUK,
        'retensi.berita-acara' => self::MASUK,
        'retensi.berita-acara.pdf' => self::MASUK,
        'pengaturan.cetak.edit' => self::MASUK,

        // Data master dan log: hanya Administrator.
        'unit-kerja.index' => self::ADMIN,
        'unit-kerja.create' => self::ADMIN,
        'unit-kerja.edit' => self::ADMIN,
        'klasifikasi.index' => self::ADMIN,
        'klasifikasi.create' => self::ADMIN,
        'klasifikasi.edit' => self::ADMIN,
        'instansi.index' => self::ADMIN,
        'instansi.create' => self::ADMIN,
        'instansi.edit' => self::ADMIN,
        'pengguna.index' => self::ADMIN,
        'pengguna.create' => self::ADMIN,
        'pengguna.edit' => self::ADMIN,
        'log.index' => self::ADMIN,
        'pengaturan.edit' => self::ADMIN,

        // Status khusus: akun yang sudah masuk dialihkan, atau tanda tangan
        // tautan verifikasi tidak sah sehingga ditolak 403.
        'verification.notice' => [302, 302, 302],
        'verification.verify' => [302, 403, 403],
        'notifikasi.baca' => [302, 302, 302],
    ];

    private User $super;

    private User $admin;

    private SuratMasuk $surat;

    private Disposisi $disposisi;

    private DisposisiTujuan $tujuan;

    private UsulMusnah $usul;

    private Lampiran $lampiran;

    /** @var array<int, string> */
    private array $notifikasi = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->super = User::factory()->super()->create();
        $this->admin = User::factory()->admin()->create();

        $this->surat = $this->suratMasuk($this->super, ['status' => 'diterima']);

        $suratRegister = $this->suratMasuk($this->super);
        $this->disposisi = $this->disposisi($suratRegister, $this->super, [$this->unit('UMPEG')]);
        $this->tujuan = $this->disposisi->tujuan()->firstOrFail();
        Storage::disk('local')->put('bukti/uji.pdf', 'bukti');
        $this->tujuan->update(['bukti_path' => 'bukti/uji.pdf', 'bukti_nama' => 'bukti.pdf']);

        Storage::disk('local')->put('lampiran/uji.pdf', 'lampiran');
        $this->lampiran = Lampiran::create([
            'surat_type' => SuratMasuk::class,
            'surat_id' => $this->surat->id,
            'nama_file' => 'scan.pdf',
            'path' => 'lampiran/uji.pdf',
            'jenis' => 'scan',
            'diunggah_oleh' => $this->super->id,
        ]);

        foreach (['super' => $this->super, 'admin' => $this->admin] as $peran => $user) {
            Storage::disk('local')->put("foto/{$peran}.jpg", 'foto');
            $user->update(['foto_profil' => "foto/{$peran}.jpg"]);

            $id = (string) Str::uuid();
            DB::table('notifications')->insert([
                'id' => $id,
                'type' => 'App\\Notifications\\StatusTindakLanjut',
                'notifiable_type' => User::class,
                'notifiable_id' => $user->id,
                'data' => json_encode([
                    'jenis' => 'status_tindak_lanjut',
                    'judul' => 'Uji matriks izin',
                    'pesan' => 'Data contoh untuk matriks izin.',
                    'url' => route('notifikasi.index'),
                ]),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->notifikasi[$user->id] = $id;
        }

        $this->usul = UsulMusnah::create([
            'nomor' => 'USM/0001/XII/2026',
            'tanggal' => now()->toDateString(),
            'status' => 'ditetapkan',
            'berita_acara_nomor' => 'BA/0001/XII/2026',
            'dibuat_oleh' => $this->super->id,
            'ditetapkan_pada' => now(),
            'ditetapkan_oleh' => $this->admin->id,
        ]);
        $this->usul->item()->create([
            'surat_masuk_id' => null,
            'no_agenda' => 'AGD/9999/XI/2026',
            'no_surat' => '400.7/9999-TU',
            'perihal' => 'Arsip contoh berita acara',
            'retensi_kategori' => 'aktif',
            'retensi_tahun' => 2,
            'retensi_sampai' => now()->subYear()->toDateString(),
        ]);
    }

    public function test_setiap_rute_get_punya_ekspektasi_izin(): void
    {
        foreach (Route::getRoutes() as $rute) {
            if (! in_array('GET', $rute->methods(), true)) {
                continue;
            }

            $nama = $rute->getName();

            if ($nama === null) {
                $this->assertContains(
                    $rute->uri(),
                    self::TANPA_NAMA,
                    "Rute GET tanpa nama belum punya ekspektasi izin: {$rute->uri()}.",
                );

                continue;
            }

            $this->assertArrayHasKey(
                $nama,
                self::RUTE,
                "Rute {$nama} belum punya ekspektasi izin di MatriksIzinRuteTest. Tambahkan ke RUTE.",
            );
        }

        foreach (array_keys(self::RUTE) as $nama) {
            $this->assertNotNull(
                Route::getRoutes()->getByName($nama),
                "RUTE memuat {$nama}, tetapi rute itu tidak terdaftar lagi.",
            );
        }
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        foreach (self::RUTE as $nama => $harapan) {
            $respons = $this->get($this->alamat($nama, null));
            $kode = $this->kode($respons);

            $this->assertSame(
                $harapan[0],
                $kode,
                "Tamu membuka {$nama} mendapat status {$kode}, seharusnya {$harapan[0]}.",
            );
        }
    }

    public function test_super_tu_ditolak_di_halaman_administrator(): void
    {
        foreach (self::RUTE as $nama => $harapan) {
            $respons = $this->actingAs($this->super)->get($this->alamat($nama, $this->super));
            $kode = $this->kode($respons);

            $this->assertSame(
                $harapan[1],
                $kode,
                "Super TU membuka {$nama} mendapat status {$kode}, seharusnya {$harapan[1]}.",
            );
        }
    }

    public function test_administrator_membuka_semua_halaman_yang_diizinkan(): void
    {
        foreach (self::RUTE as $nama => $harapan) {
            $respons = $this->actingAs($this->admin)->get($this->alamat($nama, $this->admin));
            $kode = $this->kode($respons);

            $this->assertSame(
                $harapan[2],
                $kode,
                "Administrator membuka {$nama} mendapat status {$kode}, seharusnya {$harapan[2]}.",
            );
        }
    }

        /** Kode status untuk respons biasa maupun respons yang dialirkan (PDF). */
    private function kode(object $respons): int
    {
        if (method_exists($respons, 'status')) {
            return $respons->status();
        }

        return $respons->getStatusCode();
    }

    /** Susun alamat rute beserta contoh data untuk tiap parameter. */
    private function alamat(string $nama, ?User $pengguna): string
    {
        $rute = Route::getRoutes()->getByName($nama);
        $this->assertNotNull($rute, "Rute {$nama} tidak terdaftar.");

        $nilai = [];

        foreach ($rute->parameterNames() as $parameter) {
            $nilai[$parameter] = match ($parameter) {
                'suratMasuk' => $this->surat->id,
                'disposisi' => $this->disposisi->id,
                'tujuan' => $this->tujuan->id,
                'usulMusnah' => $this->usul->id,
                'lampiran' => $this->lampiran->id,
                'unit_kerja' => $this->unit('UMPEG')->id,
                'klasifikasi' => $this->klasifikasi()->id,
                'instansi' => $this->instansi()->id,
                'pengguna' => $this->admin->id,
                'user' => $pengguna?->id ?? $this->super->id,
                'id' => $this->notifikasi[$pengguna?->id ?? 0] ?? (string) Str::uuid(),
                'token' => 'token-uji',
                'hash' => 'hash-uji',
                default => $this->fail("Parameter {{$parameter}} pada rute {$nama} belum punya contoh data."),
            };
        }

        return route($nama, $nilai).$this->kueri($nama);
    }

    /** Parameter kueri yang wajib ada agar halaman mengembalikan isinya. */
    private function kueri(string $nama): string
    {
        $nilai = match ($nama) {
            'register.cetak' => ['cakupan' => 'halaman', 'ids' => [$this->disposisi->id]],
            default => [],
        };

        return $nilai === [] ? '' : '?'.http_build_query($nilai);
    }
}
