<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Identitas instansi (satu baris). Seluruh halaman membaca nama dan unit dari
 * sini agar tidak ada teks instansi yang ditulis ulang di view.
 */
class PengaturanInstansi extends Model
{
    protected $table = 'pengaturan_instansi';

    /** Kunci isian yang boleh punya geseran sendiri (sama dengan data-isian di view). */
    public const KUNCI_ISIAN = [
        'index', 'tanggal', 'dari', 'perihal', 'tgl_surat', 'no_surat', 'instruksi', 'diteruskan',
    ];

    protected $fillable = [
        'nama', 'unit', 'alamat', 'telepon', 'email', 'website', 'logo_path',
        'pejabat_nama', 'pejabat_jabatan', 'blanko_geser_x', 'blanko_geser_y',
        'blanko_jarak_baris', 'blanko_ukuran_teks', 'blanko_posisi_isian',
    ];

    protected $casts = [
        'blanko_geser_x' => 'float',
        'blanko_geser_y' => 'float',
        'blanko_jarak_baris' => 'float',
        'blanko_ukuran_teks' => 'float',
        'blanko_posisi_isian' => 'array',
    ];

    /** Selalu ada satu baris pengaturan. */
    public static function current(): self
    {
        return static::query()->first() ?? static::create([
            'nama' => config('sisurat.instansi.nama'),
            'unit' => config('sisurat.instansi.unit'),
            'logo_path' => 'img/lambang-kabupaten-bogor.png',
        ]);
    }

    /** Unit kerja yang ditampilkan di bawah nama instansi; config hanya cadangan. */
    public function namaUnit(): string
    {
        return $this->unit ?: config('sisurat.instansi.unit');
    }

    /**
     * Geseran cetak mode blanko (mm) dibatasi ±10 mm supaya kartu tetap satu
     * halaman setengah folio.
     */
    public function blankoGeserX(): float
    {
        return round(min(10.0, max(-10.0, (float) $this->blanko_geser_x)), 2);
    }

    public function blankoGeserY(): float
    {
        return round(min(10.0, max(-10.0, (float) $this->blanko_geser_y)), 2);
    }

    /**
     * Jarak antar baris isian mode blanko (mm), dibatasi 4–20 mm. Default 7 mm
     * sama dengan tinggi baris kartu lengkap (line-height 6,4 mm + padding 0,3).
     */
    public function blankoJarakBaris(): float
    {
        $jarak = (float) $this->blanko_jarak_baris;

        if ($jarak <= 0) {
            $jarak = 7.0;
        }

        return round(min(20.0, max(4.0, $jarak)), 2);
    }

    /**
     * Tinggi teks (line-height) untuk jarak baris terpilih: tinggi baris minus
     * padding 0,3 mm atas-bawah yang sudah dipakai tabel isian.
     */
    public function blankoLineHeight(): float
    {
        return round($this->blankoJarakBaris() - 0.6, 2);
    }

    /**
     * Ukuran teks isian mode blanko (pt), dibatasi 7–16 pt. Default 10 pt sama
     * dengan kartu lengkap.
     */
    public function blankoUkuranTeks(): float
    {
        $ukuran = (float) $this->blanko_ukuran_teks;

        if ($ukuran <= 0) {
            $ukuran = 10.0;
        }

        return round(min(16.0, max(7.0, $ukuran)), 2);
    }

    /**
     * Rapikan peta geseran per isian: hanya kunci yang dikenal, nilai
     * dibulatkan dan dibatasi ±40 mm, nilai nol dibuang.
     *
     * @param  array<mixed>  $data
     * @return array<string, array{x: float, y: float}>
     */
    public static function rapikanPosisiIsian(array $data): array
    {
        $hasil = [];

        foreach ($data as $kunci => $posisi) {
            if (! is_string($kunci) || ! is_array($posisi) || ! in_array($kunci, self::KUNCI_ISIAN, true)) {
                continue;
            }

            $x = round(min(40.0, max(-40.0, (float) ($posisi['x'] ?? 0))), 2);
            $y = round(min(40.0, max(-40.0, (float) ($posisi['y'] ?? 0))), 2);

            if ($x == 0.0 && $y == 0.0) {
                continue;
            }

            $hasil[$kunci] = ['x' => $x, 'y' => $y];
        }

        return $hasil;
    }

    /** Geseran bebas per isian mode blanko (mm): [kunci => ['x' => float, 'y' => float]]. */
    public function blankoPosisiIsian(): array
    {
        $data = $this->blanko_posisi_isian;

        return is_array($data) ? self::rapikanPosisiIsian($data) : [];
    }

    /**
     * Ukuran kertas kartu register (mm). Kartu lengkap memakai setengah folio
     * 165 × 215 mm; mode blanko mengikuti lembar form instansi 163 × 215 mm.
     */
    public function ukuranKertas(bool $blanko = false): array
    {
        return [
            'lebar' => $blanko ? 163.0 : 165.0,
            'tinggi' => 215.0,
        ];
    }

    /**
     * Margin halaman kartu register (mm): atas, kanan, bawah, kiri.
     *
     * Area cetak selalu 145 × 195 mm: kartu lengkap 165 × 215 mm bermargin
     * 10 mm di semua sisi; mode blanko 163 × 215 mm bermargin kiri 10 mm dan
     * kanan 8 mm. Dengan begitu pojok kiri-atas area isian tetap 10 mm dari tepi
     * kiri-atas kertas, jadi posisi isian sama dengan kartu lengkap; yang
     * berkurang hanya 2 mm di tepi kanan. Mode blanko menggeser margin kiri/atas
     * dan mengimbanginya di kanan/bawah, jadi area cetak tidak berubah.
     */
    public function marginKartu(bool $blanko = false): array
    {
        $x = $blanko ? $this->blankoGeserX() : 0.0;
        $y = $blanko ? $this->blankoGeserY() : 0.0;
        $kanan = $blanko ? 8.0 : 10.0;

        return [
            'atas' => round(10 + $y, 2),
            'kanan' => round($kanan - $x, 2),
            'bawah' => round(10 - $y, 2),
            'kiri' => round(10 + $x, 2),
        ];
    }

    public function namaKop(): string
    {
        return mb_strtoupper($this->nama ?: config('sisurat.instansi.nama'));
    }

    public function alamatLengkap(): string
    {
        return collect([$this->alamat, $this->telepon ? 'Telp. ' . $this->telepon : null, $this->website])
            ->filter()
            ->implode(' · ');
    }

    /** Logo dikirim sebagai data URI agar tidak bergantung pada path file saat render PDF. */
    public function logoDataUri(): ?string
    {
        $path = $this->logo_path;

        if (! $path) {
            return null;
        }

        $absolut = null;

        if (file_exists(public_path($path))) {
            $absolut = public_path($path);
        } elseif (Storage::exists($path)) {
            $absolut = Storage::path($path);
        }

        if (! $absolut) {
            return null;
        }

        $mime = match (strtolower(pathinfo($absolut, PATHINFO_EXTENSION))) {
            'svg' => 'image/svg+xml',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($absolut));
    }
}
