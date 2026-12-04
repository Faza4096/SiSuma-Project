<?php

namespace App\Services;

use App\Models\Penomoran;
use App\Models\SuratMasuk;
use App\Models\UsulMusnah;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class NomorService
{
    private const ROMAWI = ['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];

    /** Ambil nomor urut berikutnya secara atomik (aman dari nomor ganda). */
    public static function urutBerikutnya(int $unitId, string $jenis, ?int $tahun = null): int
    {
        $tahun ??= (int) now()->year;

        return DB::transaction(function () use ($unitId, $jenis, $tahun) {
            $baris = Penomoran::where(['unit_id' => $unitId, 'jenis' => $jenis, 'tahun' => $tahun])
                ->lockForUpdate()->first()
                ?? Penomoran::create(['unit_id' => $unitId, 'jenis' => $jenis, 'tahun' => $tahun, 'terakhir' => 0]);
            $baris->increment('terakhir');

            return (int) $baris->fresh()->terakhir;
        });
    }

    /** Contoh: AGD/0001/XI/2026 */
    public static function agenda(int $unitId): string
    {
        return self::berkodeUnik($unitId, 'agenda', 'AGD',
            fn (string $nomor) => SuratMasuk::withTrashed()->where('no_agenda', $nomor)->exists());
    }

    /** Nomor usul musnah, contoh USM/0001/XI/2026. */
    public static function usulMusnah(int $unitId): string
    {
        return self::berkodeUnik($unitId, 'usul_musnah', 'USM',
            fn (string $nomor) => UsulMusnah::where('nomor', $nomor)->exists());
    }

    /** Nomor berita acara pemusnahan, contoh BA/0001/XI/2026. */
    public static function beritaAcara(int $unitId): string
    {
        return self::berkodeUnik($unitId, 'berita_acara', 'BA',
            fn (string $nomor) => UsulMusnah::where('berita_acara_nomor', $nomor)->exists());
    }

    /**
     * Jalankan penyimpanan bernomor. Bila unique index menolak nomor yang keburu
     * dipakai unit lain, operasi diulang dan nomor berikutnya dihitung ulang.
     */
    public static function denganNomorUnik(callable $operasi, int $batas = 3): mixed
    {
        for ($percobaan = 1; ; $percobaan++) {
            try {
                return $operasi();
            } catch (UniqueConstraintViolationException $e) {
                if ($percobaan >= $batas) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Penghitung urut disimpan per unit, tetapi kolom nomornya unik lintas unit.
     * Lewati nomor yang sudah dipakai unit lain agar tidak melanggar unique index.
     */
    private static function berkodeUnik(int $unitId, string $jenis, string $kode, callable $terpakai): string
    {
        do {
            $n = self::urutBerikutnya($unitId, $jenis);
            $nomor = sprintf('%s/%04d/%s/%d', $kode, $n, self::ROMAWI[now()->month], now()->year);
        } while ($terpakai($nomor));

        return $nomor;
    }
}
