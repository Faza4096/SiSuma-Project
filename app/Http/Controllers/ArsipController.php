<?php

namespace App\Http\Controllers;

use App\Models\Instansi;
use App\Models\Klasifikasi;
use App\Models\SuratMasuk;
use App\Services\ExcelService;
use App\Services\PdfService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ArsipController extends Controller
{
    /** Daftar surat masuk yang sudah diarsipkan. */
    public function index(Request $request)
    {
        return view('arsip.index', [
            'surat' => $this->susun($request)->paginate(15)->withQueryString(),
            'instansi' => Instansi::orderBy('nama')->get(),
            'klasifikasi' => Klasifikasi::orderBy('kode')->get(),
        ]);
    }

    /** Ekspor Excel (.xlsx) dengan tabel bergaya sesuai filter aktif. */
    public function ekspor(Request $request)
    {
        $data = $this->susun($request)->get();

        $meta = ['Jumlah data: '.$data->count().' arsip'];

        if ($cari = trim((string) $request->query('cari'))) {
            $meta[] = 'Kata kunci: '.$cari;
        }

        if ($id = $request->query('instansi_id')) {
            if ($nama = Instansi::whereKey($id)->value('nama')) {
                $meta[] = 'Pengirim: '.$nama;
            }
        }

        if ($id = $request->query('klasifikasi_id')) {
            if ($kode = Klasifikasi::whereKey($id)->value('kode')) {
                $meta[] = 'Klasifikasi: '.$kode;
            }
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
            ['label' => 'Lokasi Arsip', 'lebar' => 24],
            ['label' => 'Diarsipkan Pada', 'lebar' => 18, 'rata' => 'tengah'],
            ['label' => 'Petugas Arsip', 'lebar' => 24],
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
            $s->lokasi_arsip ?: '-',
            $s->diarsipkan_pada?->format('d/m/Y H:i') ?? '-',
            $s->pengarsip?->name ?? '-',
        ])->all();

        return ExcelService::unduh(
            'arsip-surat-masuk-'.now()->format('Ymd-His').'.xlsx',
            'LAPORAN ARSIP SURAT MASUK',
            $meta,
            $kolom,
            $baris,
            'Arsip Surat Masuk',
        );
    }

    /** Ekspor PDF (dompdf bila tersedia, selain itu halaman siap cetak). */
    public function pdf(Request $request)
    {
        $data = $this->susun($request)->get();

        $html = view('arsip.pdf', [
            'data' => $data,
            'filter' => [
                'cari' => $request->query('cari'),
                'instansi' => Instansi::find($request->query('instansi_id'))?->nama,
                'klasifikasi' => Klasifikasi::find($request->query('klasifikasi_id'))?->kode,
            ],
            'pdf' => PdfService::tersedia(),
        ])->render();

        if (PdfService::tersedia()) {
            return PdfService::unduh($html, 'arsip-surat-masuk-'.now()->format('Ymd-His').'.pdf');
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function susun(Request $request): Builder
    {
        $cari = trim((string) $request->query('cari'));

        $query = SuratMasuk::with('instansi', 'klasifikasi', 'pengarsip')
            ->terlihatOleh($request->user())
            ->where('status', 'diarsipkan')
            ->latest('diarsipkan_pada');

        if ($cari !== '') {
            $query->where(fn ($w) => $w->where('perihal', 'like', "%{$cari}%")
                ->orWhere('no_surat', 'like', "%{$cari}%")
                ->orWhere('no_agenda', 'like', "%{$cari}%")
                ->orWhere('lokasi_arsip', 'like', "%{$cari}%"));
        }

        $query->when($request->query('instansi_id'), fn ($q, $v) => $q->where('instansi_id', $v))
            ->when($request->query('klasifikasi_id'), fn ($q, $v) => $q->where('klasifikasi_id', $v));

        return $query;
    }
}
