<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsulMusnah extends Model
{
    /**
     * Alur: draf (masih dapat diubah) → ditetapkan (berita acara terbit) →
     * dimusnahkan (arsip benar-benar dimusnahkan dan statusnya tercatat).
     */
    public const STATUS = [
        'draf' => 'Draf',
        'ditetapkan' => 'Ditetapkan',
        'dimusnahkan' => 'Dimusnahkan',
    ];

    protected $table = 'usul_musnah';

    protected $fillable = [
        'nomor', 'tanggal', 'keterangan', 'status', 'berita_acara_nomor',
        'dibuat_oleh', 'ditetapkan_pada', 'ditetapkan_oleh',
        'dimusnahkan_pada', 'dimusnahkan_oleh',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'ditetapkan_pada' => 'datetime',
        'dimusnahkan_pada' => 'date',
    ];

    public function item()
    {
        return $this->hasMany(UsulMusnahItem::class, 'usul_musnah_id');
    }

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    public function penetap()
    {
        return $this->belongsTo(User::class, 'ditetapkan_oleh');
    }

    /** Petugas yang menandai arsip benar-benar dimusnahkan. */
    public function pemusnah()
    {
        return $this->belongsTo(User::class, 'dimusnahkan_oleh');
    }

    /** Berita acara sudah terbit, termasuk saat arsip sudah dimusnahkan. */
    public function sudahDitetapkan(): bool
    {
        return in_array($this->status, ['ditetapkan', 'dimusnahkan'], true);
    }

    public function sudahDimusnahkan(): bool
    {
        return $this->status === 'dimusnahkan';
    }

    public function labelStatus(): string
    {
        return self::STATUS[$this->status] ?? ucfirst((string) $this->status);
    }
}
