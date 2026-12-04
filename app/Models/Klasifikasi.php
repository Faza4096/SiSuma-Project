<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Klasifikasi extends Model
{
    /** Kategori retensi arsip. */
    public const RETENSI = [
        'aktif' => 'Aktif',
        'inaktif' => 'Inaktif',
        'permanen' => 'Permanen',
    ];

    protected $table = 'klasifikasi';

    protected $fillable = ['kode', 'uraian', 'retensi_kategori', 'retensi_tahun'];

    protected $casts = ['retensi_tahun' => 'integer'];

    public function suratMasuk()
    {
        return $this->hasMany(SuratMasuk::class);
    }

    /** Kategori yang punya batas waktu dan dapat dimusnahkan. */
    public function punyaRetensi(): bool
    {
        return in_array($this->retensi_kategori, ['aktif', 'inaktif'], true)
            && (int) $this->retensi_tahun > 0;
    }

    public function retensiPermanen(): bool
    {
        return $this->retensi_kategori === 'permanen';
    }

    /** Akhir masa retensi bila arsip mulai disimpan pada tanggal tertentu. */
    public function retensiSampai(CarbonInterface $mulai): ?Carbon
    {
        return $this->punyaRetensi()
            ? Carbon::parse($mulai)->addYears((int) $this->retensi_tahun)
            : null;
    }

    public function retensiLabel(): string
    {
        if (! $this->retensi_kategori) {
            return 'Belum ditetapkan';
        }

        $label = self::RETENSI[$this->retensi_kategori] ?? ucfirst($this->retensi_kategori);

        return $this->punyaRetensi() ? $label.' · '.(int) $this->retensi_tahun.' tahun' : $label;
    }
}
