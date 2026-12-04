<?php

namespace App\Http\Controllers;

use App\Models\DisposisiTujuan;
use App\Models\Instansi;
use App\Models\Klasifikasi;
use App\Models\SuratMasuk;
use App\Models\UnitKerja;
use App\Services\ExcelService;
use App\Services\PdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class LaporanController extends Controller
{
    /** Laporan arsip surat masuk + filter tanggal/instansi/klasifikasi. */
    public function index(Request $request)
    {
        $q = $this->susun($request);

        // Ringkasan dihitung dari seluruh hasil filter, bukan hanya halaman ini.
        $ringkasan = (clone $q)->reorder()
            ->selectRaw('status, count(*) as jumlah')
            ->groupBy('status')->pluck('jumlah', 'status');

        return view('laporan.index', [
            'data' => $q->latest('tgl_diterima')->paginate(20)->withQueryString(),
            'ringkasan' => $ringkasan,
            'instansi' => Instansi::orderBy('nama')->get(),
            'klasifikasi' => Klasifikasi::orderBy('kode')->get(),
        ]);
    }

    /** Laporan tindak lanjut register (termasuk bukti). */
    public function tindakLanjut(Request $request)
    {
        $q = DisposisiTujuan::with([
            'unit', 'penyelesai', 'disposisi.suratMasuk.instansi', 'disposisi.pembuat',
        ])
            // Abaikan baris milik register yang sudah dibatalkan (soft delete).
            ->whereHas('disposisi')
            ->terlihatOleh($request->user())
            ->when($request->query('unit'), fn ($x, $unit) => $x->where('unit_id', $unit))
            ->when($request->query('status'), fn ($x, $status) => $x->where('status_tindak_lanjut', $status))
            ->when($request->query('dari'), fn ($x, $dari) => $x->whereHas('disposisi', fn ($d) => $d->whereDate('tgl_disposisi', '>=', $dari)))
            ->when($request->query('sampai'), fn ($x, $sampai) => $x->whereHas('disposisi', fn ($d) => $d->whereDate('tgl_disposisi', '<=', $sampai)))
            ->latest();

        $ringkasan = (clone $q)->reorder()
            ->selectRaw('status_tindak_lanjut, count(*) as jumlah')
            ->groupBy('status_tindak_lanjut')->pluck('jumlah', 'status_tindak_lanjut');

        $operator = $request->user()->bolehLihatSemuaSurat();

        return view('laporan.tindak-lanjut', [
            'data' => $q->paginate(20)->withQueryString(),
            'units' => $operator
                ? UnitKerja::orderBy('nama')->get()
                : UnitKerja::whereKey($request->user()->unit_id)->get(),
            'ringkasan' => $ringkasan,
        ]);
    }

    /** Ekspor Excel (.xlsx) dengan tabel bergaya sesuai filter aktif. */
    public function ekspor(Request $request)
    {
        $data = $this->susun($request)->latest('tgl_diterima')->get();

        $meta = ['Jumlah data: '.$data->count().' surat'];

        if ($request->query('dari') || $request->query('sampai')) {
            $meta[] = 'Periode: '.($request->query('dari') ?: '…').' s.d. '.($request->query('sampai') ?: '…');
        }

        $ringkasan = $data->groupBy('status')->map->count()
            ->map(fn (int $jumlah, string $status) => (SuratMasuk::STATUS[$status] ?? Str::headline($status)).': '.$jumlah);

        if ($ringkasan->isNotEmpty()) {
            $meta[] = $ringkasan->implode(' · ');
        }

        $kolom = [
            ['label' => 'No', 'lebar' => 6, 'rata' => 'tengah'],
            ['label' => 'No. Agenda', 'lebar' => 20],
            ['label' => 'No. Surat', 'lebar' => 20],
            ['label' => 'Tanggal Surat', 'lebar' => 14, 'rata' => 'tengah'],
            ['label' => 'Tanggal Diterima', 'lebar' => 15, 'rata' => 'tengah'],
            ['label' => 'Pengirim', 'lebar' => 32],
            ['label' => 'Klasifikasi', 'lebar' => 12, 'rata' => 'tengah'],
            ['label' => 'Perihal', 'lebar' => 55],
            ['label' => 'Sifat', 'lebar' => 12, 'rata' => 'tengah'],
            ['label' => 'Status', 'lebar' => 16, 'rata' => 'tengah'],
        ];

        $baris = $data->values()->map(fn (SuratMasuk $s, int $i) => [
            $i + 1,
            $s->no_agenda,
            $s->no_surat,
            $s->tgl_surat?->format('d/m/Y') ?? '-',
            $s->tgl_diterima?->format('d/m/Y') ?? '-',
            $s->instansi?->nama ?? '-',
            $s->klasifikasi?->kode ?? '-',
            $s->perihal,
            Str::headline((string) $s->sifat),
            SuratMasuk::STATUS[$s->status] ?? Str::headline((string) $s->status),
        ])->all();

        return ExcelService::unduh(
            'laporan-surat-masuk-'.now()->format('Ymd-His').'.xlsx',
            'LAPORAN SURAT MASUK',
            $meta,
            $kolom,
            $baris,
            'Laporan Surat Masuk',
        );
    }

    /** Ekspor PDF (dompdf bila tersedia, selain itu halaman siap cetak). */
    public function pdf(Request $request)
    {
        $data = $this->susun($request)->latest('tgl_diterima')->get();
        $html = view('laporan.pdf', [
            'data' => $data,
            'ringkasan' => $data->groupBy('status')->map->count(),
            'filter' => $request->only(['dari', 'sampai', 'instansi_id', 'klasifikasi_id', 'status']),
            'pdf' => PdfService::tersedia(),
        ])->render();

        if (PdfService::tersedia()) {
            return PdfService::unduh($html, 'laporan-surat-masuk-'.now()->format('Ymd-His').'.pdf');
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** Query laporan sesuai filter; pemanggil yang menentukan paginasi atau get(). */
    private function susun(Request $request): Builder
    {
        return SuratMasuk::with('instansi', 'klasifikasi')->terlihatOleh($request->user())
            ->when($request->query('dari'), fn ($x, $v) => $x->whereDate('tgl_diterima', '>=', $v))
            ->when($request->query('sampai'), fn ($x, $v) => $x->whereDate('tgl_diterima', '<=', $v))
            ->when($request->query('instansi_id'), fn ($x, $v) => $x->where('instansi_id', $v))
            ->when($request->query('klasifikasi_id'), fn ($x, $v) => $x->where('klasifikasi_id', $v))
            ->when($request->query('status'), fn ($x, $v) => $x->where('status', $v));
    }
}
