<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Phar;
use PharData;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Mencadangkan basis data dan berkas storage/app ke satu berkas .tar.gz,
 * lalu memangkas cadangan lama (rotasi). MySQL memakai mysqldump bila
 * tersedia; selain itu — termasuk SQLite — dump dibuat lewat PDO agar
 * perintah tetap berjalan tanpa biner eksternal.
 */
class CadanganService
{
    public function __construct(
        private readonly string $folder,
        private readonly string $sumber,
        private readonly ?string $mysqldump = 'mysqldump',
    ) {}

    public static function dariKonfigurasi(): self
    {
        return new self(
            (string) (config('sisuma.cadangan.folder') ?: storage_path('backups')),
            (string) (config('sisuma.cadangan.sumber') ?: storage_path('app')),
            config('sisuma.cadangan.mysqldump') ?: null,
        );
    }

    /**
     * @return array{berkas: string, nama: string, ukuran: int, tabel: int, berkas_lampiran: int, dihapus: array<int, string>}
     */
    public function jalankan(int $simpan): array
    {
        File::ensureDirectoryExists($this->folder);

        $sementara = $this->folder.'/tmp-'.uniqid('cadangan-', true);
        File::ensureDirectoryExists($sementara);

        try {
            $sql = $sementara.'/database.sql';
            $tabel = $this->cadangkanBasisData($sql);

            $tujuan = $this->namaBerkas();
            $lampiran = $this->kemas($sql, $sementara.'/arsip.tar', $tujuan);

            $dihapus = $this->pangkas($simpan);

            return [
                'berkas' => $tujuan,
                'nama' => basename($tujuan),
                'ukuran' => (int) filesize($tujuan),
                'tabel' => $tabel,
                'berkas_lampiran' => $lampiran,
                'dihapus' => $dihapus,
            ];
        } finally {
            File::deleteDirectory($sementara);
        }
    }

    /** @return array<int, string> nama berkas cadangan yang dihapus */
    public function pangkas(int $simpan): array
    {
        $simpan = max(1, $simpan);
        $daftar = $this->daftarCadangan();

        // Nama berkas memuat tanggal-waktu, jadi urutan nama = urutan waktu.
        sort($daftar);

        $lebih = array_slice($daftar, 0, max(0, count($daftar) - $simpan));

        foreach ($lebih as $nama) {
            File::delete($this->folder.'/'.$nama);
        }

        return $lebih;
    }

    /** @return array<int, string> */
    private function daftarCadangan(): array
    {
        $daftar = [];

        foreach (scandir($this->folder) ?: [] as $nama) {
            if (preg_match('/^cadangan-\d{8}-\d{6}(-\d+)?\.tar\.gz$/', $nama) === 1) {
                $daftar[] = $nama;
            }
        }

        return $daftar;
    }

    private function namaBerkas(): string
    {
        $dasar = 'cadangan-'.now()->format('Ymd-His');
        $tujuan = $this->folder.'/'.$dasar.'.tar.gz';
        $urut = 1;

        while (File::exists($tujuan)) {
            $tujuan = $this->folder.'/'.$dasar.'-'.(++$urut).'.tar.gz';
        }

        return $tujuan;
    }

    /** @return int jumlah berkas sumber yang ikut dicadangkan */
    private function kemas(string $sql, string $tarPath, string $tujuan): int
    {
        $tar = new PharData($tarPath);
        $tar->addFile($sql, 'database.sql');

        $jumlah = 0;

        if (is_dir($this->sumber)) {
            foreach (File::allFiles($this->sumber) as $berkas) {
                $jalur = str_replace('\\', '/', $berkas->getPathname());

                // Jangan mencadangkan folder cadangan bila diletakkan di dalam sumber.
                if (str_starts_with($jalur, rtrim(str_replace('\\', '/', $this->folder), '/').'/')) {
                    continue;
                }

                $tar->addFile($berkas->getPathname(), 'storage-app/'.str_replace('\\', '/', $berkas->getRelativePathname()));
                $jumlah++;
            }
        }

        $tar->compress(Phar::GZ);
        unset($tar);

        File::move($tarPath.'.gz', $tujuan);
        File::delete($tarPath);

        return $jumlah;
    }

    private function cadangkanBasisData(string $tujuan): int
    {
        if ($this->bisaMysqldump()) {
            return $this->dumpMysqldump($tujuan);
        }

        return $this->dumpPdo($tujuan);
    }

    private function bisaMysqldump(): bool
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true) || $this->mysqldump === null) {
            return false;
        }

        try {
            $proses = new Process([$this->mysqldump, '--version']);
            $proses->run();

            return $proses->isSuccessful();
        } catch (Throwable) {
            return false;
        }
    }

    private function dumpMysqldump(string $tujuan): int
    {
        $konfigurasi = (array) config('database.connections.'.DB::getDefaultConnection());

        $perintah = [
            (string) $this->mysqldump,
            '--host='.($konfigurasi['host'] ?? '127.0.0.1'),
            '--port='.($konfigurasi['port'] ?? '3306'),
            '--user='.($konfigurasi['username'] ?? 'root'),
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--default-character-set=utf8mb4',
            '--routines',
            '--triggers',
            (string) ($konfigurasi['database'] ?? ''),
        ];

        $proses = new Process($perintah, base_path(), [
            // Sandi lewat lingkungan, bukan argumen, agar tidak tampil di daftar proses.
            'MYSQL_PWD' => (string) ($konfigurasi['password'] ?? ''),
        ]);
        $proses->setTimeout(900);
        $proses->run();

        if (! $proses->isSuccessful()) {
            throw new RuntimeException('mysqldump gagal: '.trim($proses->getErrorOutput() ?: $proses->getOutput()));
        }

        File::put($tujuan, $proses->getOutput());

        return count($this->tabelDatabase());
    }

    /** Dump portabel lewat PDO: CREATE TABLE + INSERT per baris. */
    private function dumpPdo(string $tujuan): int
    {
        $koneksi = DB::connection();
        $pdo = $koneksi->getPdo();
        $sqlite = $koneksi->getDriverName() === 'sqlite';

        $keluar = fopen($tujuan, 'wb');

        if ($keluar === false) {
            throw new RuntimeException('Berkas dump basis data tidak dapat dibuat.');
        }

        fwrite($keluar, '-- Cadangan SiSuma '.now()->toDateTimeString().PHP_EOL);

        if ($sqlite) {
            fwrite($keluar, 'PRAGMA foreign_keys=OFF;'.PHP_EOL.'BEGIN TRANSACTION;'.PHP_EOL);
        } else {
            fwrite($keluar, 'SET FOREIGN_KEY_CHECKS=0;'.PHP_EOL);
        }

        $tabel = $this->tabelDatabase();

        foreach ($tabel as $nama) {
            $kutip = $this->kutip($nama, $sqlite);

            fwrite($keluar, PHP_EOL.$this->buatTabel($nama, $sqlite, $kutip).PHP_EOL);

            $kolom = null;

            foreach ($koneksi->table($nama)->cursor() as $baris) {
                $nilai = (array) $baris;

                if ($kolom === null) {
                    $kolom = array_keys($nilai);
                }

                $isi = array_map(
                    fn ($k) => $nilai[$k] === null ? 'NULL' : $pdo->quote((string) $nilai[$k]),
                    $kolom,
                );

                fwrite($keluar, 'INSERT INTO '.$kutip.' ('.implode(', ', array_map(
                    fn ($k) => $this->kutip($k, $sqlite),
                    $kolom,
                )).') VALUES ('.implode(', ', $isi).');'.PHP_EOL);
            }
        }

        fwrite($keluar, $sqlite ? 'COMMIT;'.PHP_EOL : 'SET FOREIGN_KEY_CHECKS=1;'.PHP_EOL);
        fclose($keluar);

        return count($tabel);
    }

    private function kutip(string $nama, bool $sqlite): string
    {
        return $sqlite
            ? '"'.str_replace('"', '""', $nama).'"'
            : '`'.str_replace('`', '``', $nama).'`';
    }

    private function buatTabel(string $nama, bool $sqlite, string $kutip): string
    {
        if ($sqlite) {
            $baris = DB::connection()->selectOne(
                "select sql from sqlite_master where type = 'table' and name = ?",
                [$nama],
            );

            return rtrim((string) ($baris->sql ?? ''), ';').';';
        }

        $baris = array_values((array) DB::connection()->selectOne('show create table '.$kutip));

        return rtrim((string) ($baris[1] ?? ''), ';').';';
    }

    /** @return array<int, string> */
    private function tabelDatabase(): array
    {
        $koneksi = DB::connection();
        $pdo = $koneksi->getPdo();

        if ($koneksi->getDriverName() === 'sqlite') {
            return $pdo->query("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name")
                ->fetchAll(PDO::FETCH_COLUMN);
        }

        return $pdo->query("show full tables where table_type = 'BASE TABLE'")
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
