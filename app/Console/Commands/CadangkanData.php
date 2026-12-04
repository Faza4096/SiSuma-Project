<?php

namespace App\Console\Commands;

use App\Services\CadanganService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Cadangan harian: satu berkas .tar.gz berisi database.sql dan storage/app.
 * Dijadwalkan bersama schedule:run; rotasi menjaga sejumlah cadangan terbaru.
 */
class CadangkanData extends Command
{
    protected $signature = 'sisuma:cadangkan
                            {--simpan= : Jumlah berkas cadangan terbaru yang disimpan}';

    protected $description = 'Mencadangkan basis data dan storage/app ke berkas .tar.gz';

    public function handle(): int
    {
        $simpan = (int) ($this->option('simpan') ?? config('sisuma.cadangan.simpan', 7));

        if ($simpan < 1) {
            $this->error('Jumlah cadangan yang disimpan minimal 1.');

            return self::FAILURE;
        }

        $this->info('Mencadangkan basis data dan berkas storage/app…');

        try {
            $hasil = CadanganService::dariKonfigurasi()->jalankan($simpan);
        } catch (Throwable $e) {
            $this->error('Cadangan gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Cadangan dibuat: %s (%s)',
            $hasil['nama'],
            $this->ukuran($hasil['ukuran']),
        ));
        $this->line(sprintf(
            '%d tabel basis data, %d berkas storage/app.',
            $hasil['tabel'],
            $hasil['berkas_lampiran'],
        ));

        if ($hasil['dihapus'] !== []) {
            $this->line(sprintf(
                'Rotasi: %d cadangan lama dihapus (%s).',
                count($hasil['dihapus']),
                implode(', ', $hasil['dihapus']),
            ));
        }

        $this->line('Berkas: '.$hasil['berkas']);

        return self::SUCCESS;
    }

    private function ukuran(int $bita): string
    {
        $satuan = ['B', 'KB', 'MB', 'GB'];
        $nilai = (float) $bita;
        $i = 0;

        while ($nilai >= 1024 && $i < count($satuan) - 1) {
            $nilai /= 1024;
            $i++;
        }

        return $i === 0
            ? $bita.' B'
            : number_format($nilai, 1, ',', '.').' '.$satuan[$i];
    }
}
