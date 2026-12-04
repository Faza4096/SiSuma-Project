<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\PengaturanInstansi;
use App\Models\SuratMasuk;
use App\Models\UnitKerja;
use App\Models\User;
use App\Models\UsulMusnah;
use App\Models\UsulMusnahItem;
use App\Services\NomorService;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Retensi arsip: arsip yang masa retensinya habis diusulkan musnah, lalu
 * ditetapkan dengan berita acara yang dapat dicetak.
 */
class RetensiController extends Controller
{
    public function index(Request $request)
    {
        $cari = trim((string) $request->query('cari'));

        // Arsip yang sudah masuk usul/berita acara tidak ditawarkan lagi.
        $siap = SuratMasuk::retensiBerakhir()
            ->whereDoesntHave('usulMusnahItem')
            ->with('instansi', 'klasifikasi')
            ->when($cari !== '', fn ($q) => $q->where(fn ($w) => $w->where('perihal', 'like', "%{$cari}%")
                ->orWhere('no_surat', 'like', "%{$cari}%")
                ->orWhere('no_agenda', 'like', "%{$cari}%")))
            ->orderBy('retensi_sampai')
            ->paginate(15, ['*'], 'siap')
            ->withQueryString();

        $usul = UsulMusnah::withCount('item')
            ->with('pembuat')
            ->latest('tanggal')
            ->latest('id')
            ->paginate(10, ['*'], 'usul')
            ->withQueryString();

        return view('retensi.index', [
            'siap' => $siap,
            'usul' => $usul,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:surat_masuk,id'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:2000'],
        ], [
            'ids.required' => 'Pilih minimal satu arsip yang siap dimusnahkan.',
            'ids.min' => 'Pilih minimal satu arsip yang siap dimusnahkan.',
        ]);

        $surat = SuratMasuk::with('klasifikasi')
            ->whereIn('id', $data['ids'])
            ->get()
            ->filter(fn (SuratMasuk $s) => $s->siapMusnah())
            ->values();

        if ($surat->isEmpty()) {
            return back()->withInput()
                ->with('err', 'Tidak ada arsip siap musnah pada pilihan itu. Periksa kategori retensi dan tanggal arsip.');
        }

        $sudah = UsulMusnahItem::whereIn('surat_masuk_id', $surat->pluck('id'))->pluck('no_agenda');

        if ($sudah->isNotEmpty()) {
            return back()->withInput()
                ->with('err', 'Arsip berikut sudah tercatat pada usul musnah lain: '.$sudah->implode(', ').'.');
        }

        $usul = NomorService::denganNomorUnik(fn () => DB::transaction(function () use ($data, $surat, $request) {
            $usul = UsulMusnah::create([
                'nomor' => NomorService::usulMusnah($this->unitId($request)),
                'tanggal' => $data['tanggal'],
                'keterangan' => $data['keterangan'] ?? null,
                'status' => 'draf',
                'dibuat_oleh' => $request->user()->id,
            ]);

            foreach ($surat as $s) {
                $usul->item()->create([
                    'surat_masuk_id' => $s->id,
                    'no_agenda' => $s->no_agenda,
                    'no_surat' => $s->no_surat,
                    'perihal' => $s->perihal,
                    'retensi_kategori' => $s->retensi_kategori,
                    'retensi_tahun' => $s->retensi_tahun,
                    'retensi_sampai' => $s->retensi_sampai?->toDateString(),
                ]);
            }

            LogAktivitas::catat('retensi.usul', "{$usul->nomor} · {$surat->count()} arsip");

            return $usul;
        }));

        return redirect()->route('retensi.show', $usul)
            ->with('ok', 'Usul musnah dibuat. Periksa daftar arsip, lalu tetapkan untuk menerbitkan berita acara.');
    }

    public function show(UsulMusnah $usulMusnah)
    {
        $usulMusnah->load([
            'item' => fn ($q) => $q->orderBy('no_agenda'), 'pembuat', 'penetap', 'pemusnah',
        ]);

        return view('retensi.show', [
            'usul' => $usulMusnah,
            // Hanya akun aktif yang dapat ditunjuk sebagai petugas.
            'petugas' => User::where('aktif', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** Tetapkan usul: status final dan nomor berita acara diterbitkan. */
    public function tetapkan(Request $request, UsulMusnah $usulMusnah)
    {
        if ($usulMusnah->sudahDitetapkan()) {
            return back()->with('err', 'Usul musnah ini sudah ditetapkan.');
        }

        $usulMusnah->loadCount('item');

        if ($usulMusnah->item_count === 0) {
            return back()->with('err', 'Usul musnah tanpa arsip tidak dapat ditetapkan.');
        }

        NomorService::denganNomorUnik(fn () => DB::transaction(function () use ($usulMusnah, $request) {
            // Muat ulang: percobaan yang di-rollback menyisakan atribut baru di model.
            $usulMusnah->refresh();

            $usulMusnah->update([
                'status' => 'ditetapkan',
                'berita_acara_nomor' => NomorService::beritaAcara($this->unitId($request)),
                'ditetapkan_pada' => now(),
                'ditetapkan_oleh' => $request->user()->id,
            ]);

            LogAktivitas::catat('retensi.tetapkan', "{$usulMusnah->nomor} → {$usulMusnah->berita_acara_nomor}");
        }));

        return redirect()->route('retensi.show', $usulMusnah)
            ->with('ok', 'Usul ditetapkan. Berita acara siap dicetak dan diunduh.');
    }

    /**
     * Tindak lanjut berita acara: arsip benar-benar sudah dimusnahkan. Surat
     * terkait berstatus "dimusnahkan" sehingga keluar dari daftar Diarsipkan.
     */
    public function musnahkan(Request $request, UsulMusnah $usulMusnah)
    {
        if (! $usulMusnah->sudahDitetapkan()) {
            return back()->with('err', 'Tetapkan dan terbitkan berita acara sebelum menandai arsip dimusnahkan.');
        }

        if ($usulMusnah->sudahDimusnahkan()) {
            return back()->with('err', 'Arsip pada usul ini sudah ditandai dimusnahkan.');
        }

        $data = $request->validate([
            'tanggal' => ['required', 'date', 'before_or_equal:today'],
            'petugas_id' => ['required', 'integer', 'exists:users,id'],
        ], [
            'tanggal.required' => 'Tanggal pemusnahan wajib diisi.',
            'tanggal.date' => 'Tanggal pemusnahan tidak valid.',
            'tanggal.before_or_equal' => 'Tanggal pemusnahan tidak boleh melewati hari ini.',
            'petugas_id.required' => 'Pilih petugas yang melaksanakan pemusnahan.',
            'petugas_id.exists' => 'Petugas yang dipilih tidak ditemukan.',
        ]);

        DB::transaction(function () use ($usulMusnah, $data) {
            $usulMusnah->update([
                'status' => 'dimusnahkan',
                'dimusnahkan_pada' => $data['tanggal'],
                'dimusnahkan_oleh' => $data['petugas_id'],
            ]);

            $ids = $usulMusnah->item()->whereNotNull('surat_masuk_id')->pluck('surat_masuk_id');

            // Status arsip ditandai, bukan dihapus: jejaknya tetap tercatat.
            SuratMasuk::whereIn('id', $ids)->update(['status' => 'dimusnahkan']);

            LogAktivitas::catat('retensi.musnahkan', "{$usulMusnah->nomor} · {$ids->count()} arsip");
        });

        return redirect()->route('retensi.show', $usulMusnah)
            ->with('ok', 'Arsip ditandai sudah dimusnahkan dan keluar dari daftar Diarsipkan.');
    }

    public function destroy(UsulMusnah $usulMusnah)
    {
        if ($usulMusnah->sudahDitetapkan()) {
            return back()->with('err', 'Usul yang sudah ditetapkan tidak dapat dihapus.');
        }

        $nomor = $usulMusnah->nomor;

        DB::transaction(function () use ($usulMusnah) {
            $usulMusnah->item()->delete();
            $usulMusnah->delete();
        });

        LogAktivitas::catat('retensi.hapus', $nomor);

        return redirect()->route('retensi.index')->with('ok', "Usul musnah {$nomor} dihapus.");
    }

    /** Berita acara siap cetak (HTML). */
    public function beritaAcara(UsulMusnah $usulMusnah)
    {
        return $this->tampilkanBeritaAcara($usulMusnah, false);
    }

    /** Unduh berita acara sebagai PDF (dompdf); HTML siap cetak bila tidak tersedia. */
    public function beritaAcaraPdf(UsulMusnah $usulMusnah)
    {
        return $this->tampilkanBeritaAcara($usulMusnah, true);
    }

    private function tampilkanBeritaAcara(UsulMusnah $usulMusnah, bool $pdf)
    {
        abort_unless($usulMusnah->sudahDitetapkan(), 404, 'Berita acara belum diterbitkan.');

        $usulMusnah->load([
            'item' => fn ($q) => $q->orderBy('no_agenda'), 'pembuat', 'penetap', 'pemusnah',
        ]);

        $html = view('retensi.berita-acara', [
            'usul' => $usulMusnah,
            'pdf' => $pdf,
            'identitas' => PengaturanInstansi::current(),
        ])->render();

        if ($pdf && PdfService::tersedia()) {
            $nama = 'berita-acara-'.preg_replace('/[^A-Za-z0-9]+/', '-', (string) $usulMusnah->berita_acara_nomor).'.pdf';

            return PdfService::unduh($html, $nama, 'portrait');
        }

        return response($html)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    private function unitId(Request $request): int
    {
        return (int) ($request->user()->unit_id ?? UnitKerja::query()->orderBy('id')->value('id'));
    }
}
