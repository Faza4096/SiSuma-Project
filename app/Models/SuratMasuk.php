<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class SuratMasuk extends Model
{
    use SoftDeletes;

    /**
     * Status alur: diterima → didisposisi → diproses → selesai → diarsipkan →
     * dimusnahkan (arsip fisik dimusnahkan lewat berita acara).
     */
    public const STATUS = [
        'diterima' => 'Diterima',
        'didisposisi' => 'Diregister',
        'diproses' => 'Diproses',
        'selesai' => 'Selesai',
        'diarsipkan' => 'Diarsipkan',
        'dimusnahkan' => 'Dimusnahkan',
    ];

    protected $table = 'surat_masuk';

    protected $fillable = [
        'no_agenda', 'no_surat', 'tgl_surat', 'tgl_diterima', 'instansi_id',
        'klasifikasi_id', 'perihal', 'sifat', 'status', 'dicatat_oleh',
        'lokasi_arsip', 'diarsipkan_pada', 'diarsipkan_oleh',
        'retensi_kategori', 'retensi_tahun', 'retensi_sampai',
    ];

    protected $casts = [
        'tgl_surat' => 'date',
        'tgl_diterima' => 'date',
        'diarsipkan_pada' => 'datetime',
        'retensi_tahun' => 'integer',
        'retensi_sampai' => 'date',
    ];

    public function instansi()
    {
        return $this->belongsTo(Instansi::class);
    }

    public function klasifikasi()
    {
        return $this->belongsTo(Klasifikasi::class);
    }

    public function pencatat()
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    public function pengarsip()
    {
        return $this->belongsTo(User::class, 'diarsipkan_oleh');
    }

    public function disposisi()
    {
        return $this->hasMany(Disposisi::class);
    }

    public function lampiran()
    {
        return $this->morphMany(Lampiran::class, 'surat');
    }

    /** Arsip ini sudah masuk usul musnah (tidak ditawarkan lagi). */
    public function usulMusnahItem()
    {
        return $this->hasOne(UsulMusnahItem::class);
    }

    public function isRahasia(): bool
    {
        return $this->sifat === 'rahasia';
    }

    /**
     * Administrator dan Super TU melihat semua surat. Pengguna unit lain hanya
     * surat yang register-nya diteruskan ke unitnya.
     */
    public function bolehDilihatOleh(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->bolehLihatSemuaSurat()) {
            return true;
        }

        if ($user->unit_id === null) {
            return false;
        }

        return $this->disposisi()
            ->whereHas('tujuan', fn ($q) => $q->where('unit_id', $user->unit_id))
            ->exists();
    }

    public function scopeTerlihatOleh(Builder $query, User $user): Builder
    {
        if ($user->bolehLihatSemuaSurat()) {
            return $query;
        }

        return $query->whereHas('disposisi.tujuan', fn ($q) => $q->where('unit_id', $user->unit_id));
    }

    public function sudahDidisposisi(): bool
    {
        return $this->disposisi()->withTrashed()->exists();
    }

    /** Surat yang sudah diregister, diarsipkan, atau dimusnahkan tidak boleh dihapus. */
    public function bisaDihapus(): bool
    {
        return ! $this->sudahDidisposisi()
            && ! in_array($this->status, ['diarsipkan', 'dimusnahkan'], true);
    }

    public function bisaDiarsipkan(): bool
    {
        return $this->status === 'selesai';
    }

    /** Arsip yang masa retensinya habis dan boleh diusulkan musnah. */
    public function siapMusnah(): bool
    {
        return $this->status === 'diarsipkan'
            && $this->retensi_sampai !== null
            && $this->retensi_sampai->lte(today());
    }

    /** Scope terpisah dari siapMusnah() agar tidak bentrok dengan metode instance. */
    public function scopeRetensiBerakhir(Builder $query): Builder
    {
        return $query->where('status', 'diarsipkan')
            ->whereNotNull('retensi_sampai')
            ->whereDate('retensi_sampai', '<=', today());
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
