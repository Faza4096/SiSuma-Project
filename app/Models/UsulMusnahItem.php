<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsulMusnahItem extends Model
{
    protected $table = 'usul_musnah_item';

    protected $fillable = [
        'usul_musnah_id', 'surat_masuk_id', 'no_agenda', 'no_surat', 'perihal',
        'retensi_kategori', 'retensi_tahun', 'retensi_sampai',
    ];

    protected $casts = ['retensi_sampai' => 'date'];

    public function usulMusnah()
    {
        return $this->belongsTo(UsulMusnah::class, 'usul_musnah_id');
    }

    public function suratMasuk()
    {
        return $this->belongsTo(SuratMasuk::class);
    }

    public function retensiLabel(): string
    {
        if (! $this->retensi_kategori) {
            return 'Belum ditetapkan';
        }

        $label = Klasifikasi::RETENSI[$this->retensi_kategori] ?? ucfirst($this->retensi_kategori);

        return in_array($this->retensi_kategori, ['aktif', 'inaktif'], true)
            ? $label.' · '.(int) $this->retensi_tahun.' tahun'
            : $label;
    }
}
