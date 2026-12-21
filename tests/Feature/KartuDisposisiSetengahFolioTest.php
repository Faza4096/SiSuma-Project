<?php

namespace Tests\Feature;

use App\Models\Disposisi;
use App\Models\PengaturanInstansi;
use App\Models\User;
use App\Services\KartuDisposisiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuatData;
use Tests\TestCase;

/**
 * Regresi tata letak kartu disposisi: kartu dicetak pada setengah folio
 * (16,5 × 21,5 cm), tetap satu halaman, dan tidak ada teks yang melewati area
 * cetak, termasuk saat unit tujuan banyak dan instruksi panjang.
 */
class KartuDisposisiSetengahFolioTest extends TestCase
{
    use BuatData, RefreshDatabase;

    /** Setengah folio dalam poin (165 × 215 mm). */
    private const LEBAR = 467.72;

    /** Kertas form instansi mode blanko dalam poin (163 × 215 mm). */
    private const LEBAR_BLANKO = 462.05;

    private const TINGGI = 609.45;

    public function test_kartu_dengan_banyak_unit_tujuan_tetap_satu_halaman_setengah_folio(): void
    {
        Storage::fake('local');

        $pimpinan = User::factory()->super()->create();

        $surat = $this->suratMasuk($pimpinan, [
            'perihal' => 'Permohonan Data Dukung Program Kesehatan Lingkungan untuk Evaluasi Triwulan IV Tahun Anggaran 2026',
        ]);

        $units = [];
        for ($i = 1; $i <= 8; $i++) {
            $units[] = $this->unit('U' . $i);
        }

        $disposisi = $this->disposisi($surat, $pimpinan, $units, [
            'instruksi' => str_repeat('Segera koordinasikan dengan bidang terkait, siapkan bahan, dan laporkan hasilnya. ', 4),
        ]);

        $pdf = $this->pdfKartu($disposisi);

        $this->assertSame(1, $this->jumlahHalaman($pdf), 'Kartu disposisi meluber ke halaman kedua.');

        [$lebar, $tinggi] = $this->ukuranHalaman($pdf);
        $this->assertEqualsWithDelta(self::LEBAR, $lebar, 1, 'Lebar halaman bukan setengah folio (16,5 cm).');
        $this->assertEqualsWithDelta(self::TINGGI, $tinggi, 1, 'Tinggi halaman bukan setengah folio (21,5 cm).');

        $this->assertIsiTidakMelewatiAreaCetak($pdf);

        // Isi tidak boleh terpotong: unit terakhir dan kalimat terakhir instruksi ikut tercetak.
        $teks = $this->teksPdf($pdf);
        $this->assertStringContainsString('Unit U8', $teks);
        $this->assertStringContainsString('laporkan hasilnya', $teks);
    }

    /**
     * Isi yang lebih panjang dari contoh di atas (perihal beberapa baris, 10 unit
     * tujuan, instruksi beberapa paragraf) harus tetap muat satu halaman setengah
     * folio dengan ukuran teks standar 10pt.
     */
    public function test_isi_lebih_panjang_tetap_satu_halaman_setengah_folio(): void
    {
        Storage::fake('local');

        $pimpinan = User::factory()->super()->create();

        $surat = $this->suratMasuk($pimpinan, [
            'perihal' => 'Permohonan Data Dukung Program Kesehatan Lingkungan untuk Evaluasi Triwulan IV Tahun Anggaran 2026 beserta Rekapitulasi Capaian Kinerja dan Rencana Tindak Lanjut Setiap Puskesmas',
        ]);

        $units = [];
        for ($i = 1; $i <= 10; $i++) {
            $units[] = $this->unit('Bidang Kesehatan ' . $i);
        }

        $disposisi = $this->disposisi($surat, $pimpinan, $units, [
            'instruksi' => str_repeat('Segera koordinasikan dengan bidang terkait, siapkan bahan dukung, jadwalkan rapat, dan laporkan hasilnya. ', 6),
        ]);

        $pdf = $this->pdfKartu($disposisi);

        $this->assertSame(1, $this->jumlahHalaman($pdf), 'Kartu disposisi meluber ke halaman kedua.');
        $this->assertIsiTidakMelewatiAreaCetak($pdf);

        // Masih ada sisa ruang aman di bawah kartu, bukan sekadar pas di batas halaman.
        $this->assertGreaterThanOrEqual(
            10 * 72 / 25.4 + 24,
            $this->posisiTeksTerbawah($pdf),
            'Sisa ruang aman di bawah kartu kurang dari 8 mm.'
        );

        $teks = $this->teksPdf($pdf);
        $this->assertStringContainsString('Unit Bidang Kesehatan 10', $teks);
        $this->assertStringContainsString('laporkan hasilnya', $teks);
    }

    /**
     * Mode blanko mencetak isian saja di atas form yang sudah tercetak di instansi:
     * kop, label, kotak, dan garis tidak ikut tercetak, tetapi posisi isian tetap
     * sama dengan kartu lengkap sehingga pas dengan form.
     */
    public function test_cetak_isian_blanko_tanpa_menggeser_posisi_isian(): void
    {
        Storage::fake('local');

        $pimpinan = User::factory()->super()->create();

        $surat = $this->suratMasuk($pimpinan, [
            'perihal' => 'Undangan Rapat Koordinasi Kesehatan Lingkungan',
        ]);

        $disposisi = $this->disposisi($surat, $pimpinan, [$this->unit('Sekretariat')], [
            'indeks' => '400.7/2',
            'instruksi' => 'Hadir tepat waktu dan siapkan bahan.',
        ]);

        $lengkap = $this->pdfKartu($disposisi);
        $isian = app(KartuDisposisiService::class)->unduhIsian($disposisi)->getContent();

        $this->assertSame(1, $this->jumlahHalaman($isian), 'Isian blanko meluber ke halaman kedua.');

        [$lebar, $tinggi] = $this->ukuranHalaman($isian);
        $this->assertEqualsWithDelta(self::LEBAR_BLANKO, $lebar, 1, 'Lebar halaman isian bukan ukuran form instansi (16,3 cm).');
        $this->assertEqualsWithDelta(self::TINGGI, $tinggi, 1, 'Tinggi halaman bukan setengah folio (21,5 cm).');

        $teks = $this->teksPdf($isian);

        // Isian Dari, Perihal, Tgl. Surat, dan No. Surat tetap tercetak pada mode blanko.
        $isianBlanko = [
            '400.7/2',
            'Hadir tepat waktu',
            'Unit Sekretariat',
            'Undangan Rapat Koordinasi',
            $disposisi->nomorSuratAsli(),
            $disposisi->tanggalSurat()?->translatedFormat('d F Y'),
        ];

        foreach ($isianBlanko as $isi) {
            $this->assertStringContainsString($isi, $teks, 'Isian hilang pada mode blanko: '.$isi);
        }

        // Keterangan di samping isian (Dari, Perihal, Tgl. Surat, No. Surat) sudah
        // tercetak pada form instansi, jadi tidak boleh ikut tercetak.
        foreach (['Dari', 'Perihal', 'Tgl. Surat', 'No. Surat'] as $keterangan) {
            $this->assertStringNotContainsString($keterangan, $teks, 'Keterangan form ikut tercetak pada mode blanko: '.$keterangan);
        }

        // Kartu lengkap tetap mencetak seluruh isian tersebut.
        $teksLengkap = $this->teksPdf($lengkap);

        foreach (['Undangan Rapat Koordinasi', 'Perihal', 'Tgl. Surat', 'No. Surat', $disposisi->nomorSuratAsli()] as $isi) {
            $this->assertStringContainsString($isi, $teksLengkap, 'Kartu lengkap kehilangan isian: '.$isi);
        }

        foreach (['KARTU REGISTER', 'TANGGAL PENYELESAIAN', 'INSTRUKSI', 'DITERUSKAN KEPADA', 'Coret yang tidak perlu'] as $cetakan) {
            $this->assertStringNotContainsString($cetakan, $teks, 'Cetakan form ikut tercetak pada mode blanko: '.$cetakan);
        }

        // Setiap baris isian harus berada di posisi yang sama seperti kartu lengkap.
        $this->assertSame(
            [],
            array_values(array_diff($this->posisiTeks($isian), $this->posisiTeks($lengkap))),
            'Ada isian yang bergeser dari posisi kartu lengkap.'
        );
    }

    /**
     * Geseran di Pengaturan Instansi harus menggeser seluruh isian blanko tanpa
     * mengubah ukuran kertas maupun jarak antar-isian.
     */
    public function test_geseran_blanko_menggeser_seluruh_isian(): void
    {
        Storage::fake('local');

        $pimpinan = User::factory()->super()->create();
        $disposisi = $this->disposisi($this->suratMasuk($pimpinan), $pimpinan, [$this->unit('TU')]);

        $tanpa = app(KartuDisposisiService::class)->unduhIsian($disposisi)->getContent();

        PengaturanInstansi::current()->update(['blanko_geser_x' => 3, 'blanko_geser_y' => 2]);

        $geser = app(KartuDisposisiService::class)->unduhIsian($disposisi)->getContent();

        $this->assertSame(1, $this->jumlahHalaman($geser));
        [$lebar, $tinggi] = $this->ukuranHalaman($geser);
        $this->assertEqualsWithDelta(self::LEBAR_BLANKO, $lebar, 1, 'Ukuran kertas berubah karena geseran.');
        $this->assertEqualsWithDelta(self::TINGGI, $tinggi, 1, 'Ukuran kertas berubah karena geseran.');

        $awal = $this->posisiTeks($tanpa);
        $akhir = $this->posisiTeks($geser);

        $this->assertCount(count($awal), $akhir, 'Jumlah baris isian berubah karena geseran.');

        // 3 mm ke kanan, 2 mm ke bawah (sumbu y PDF dihitung dari bawah halaman).
        $dx = 3 * 72 / 25.4;
        $dy = -2 * 72 / 25.4;

        foreach ($awal as $i => $posisi) {
            [$x, $y] = array_map('floatval', explode(' ', $posisi));
            [$x2, $y2] = array_map('floatval', explode(' ', $akhir[$i]));

            $this->assertEqualsWithDelta($x + $dx, $x2, 0.6, 'Isian tidak bergeser tepat '.$dx.' pt ke kanan.');
            $this->assertEqualsWithDelta($y + $dy, $y2, 0.6, 'Isian tidak bergeser tepat '.(-$dy).' pt ke bawah.');
        }
    }

    private function pdfKartu(Disposisi $disposisi): string
    {
        app(KartuDisposisiService::class)->simpan($disposisi);
        $disposisi->refresh();

        return Storage::disk('local')->get($disposisi->kartu_path);
    }

    private function jumlahHalaman(string $pdf): int
    {
        preg_match_all('/\/Count\s+(\d+)/', $pdf, $cocok);

        return $cocok[1] === [] ? 0 : max(array_map('intval', $cocok[1]));
    }

    /** @return array{0: float, 1: float} */
    private function ukuranHalaman(string $pdf): array
    {
        preg_match('/\/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([\d.]+)\s+([\d.]+)\s*\]/', $pdf, $cocok);

        return [(float) ($cocok[1] ?? 0), (float) ($cocok[2] ?? 0)];
    }

    /**
     * Setiap baris teks digambar dari titik (x, y) pada koordinat halaman.
     * Titik itu harus berada di dalam area cetak: margin 10 mm di semua sisi,
     * dengan toleransi 2 poin untuk pembulatan dompdf.
     */
    private function assertIsiTidakMelewatiAreaCetak(string $pdf): void
    {
        $marginX = 10 * 72 / 25.4;
        $marginY = 10 * 72 / 25.4;
        $toleransi = 2.0;

        preg_match_all('/BT\s+(-?[\d.]+)\s+(-?[\d.]+)\s+Td/', $this->teksPdf($pdf), $cocok, PREG_SET_ORDER);

        $this->assertNotEmpty($cocok, 'Tidak ada teks yang terbaca dari PDF kartu.');

        foreach ($cocok as $baris) {
            $x = (float) $baris[1];
            $y = (float) $baris[2];

            $this->assertGreaterThanOrEqual(
                $marginX - $toleransi,
                $x,
                'Teks melewati margin kiri pada baris: ' . $baris[0]
            );

            $this->assertLessThanOrEqual(
                self::LEBAR - $marginX + $toleransi,
                $x,
                'Teks melewati margin kanan pada baris: ' . $baris[0]
            );

            $this->assertGreaterThanOrEqual(
                $marginY - $toleransi,
                $y,
                'Teks melewati margin bawah pada baris: ' . $baris[0]
            );

            $this->assertLessThanOrEqual(
                self::TINGGI - $marginY + $toleransi,
                $y,
                'Teks melewati margin atas pada baris: ' . $baris[0]
            );
        }
    }

    /** Posisi vertikal teks paling bawah (diukur dari tepi bawah halaman). */
    private function posisiTeksTerbawah(string $pdf): float
    {
        preg_match_all('/BT\s+(-?[\d.]+)\s+(-?[\d.]+)\s+Td/', $this->teksPdf($pdf), $cocok, PREG_SET_ORDER);

        return min(array_map(fn ($baris) => (float) $baris[2], $cocok));
    }

    /** @return string[] daftar posisi "x y" tiap baris teks pada halaman. */
    private function posisiTeks(string $pdf): array
    {
        preg_match_all('/BT\s+(-?[\d.]+)\s+(-?[\d.]+)\s+Td/', $this->teksPdf($pdf), $cocok, PREG_SET_ORDER);

        return array_map(fn ($baris) => $baris[1].' '.$baris[2], $cocok);
    }

    /** Isi stream PDF yang sudah didekompres (operator gambar teks). */
    private function teksPdf(string $pdf): string
    {
        if (! preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $cocok)) {
            return '';
        }

        $teks = '';

        foreach ($cocok[1] as $blob) {
            $isi = @gzuncompress($blob);

            if ($isi !== false) {
                $teks .= $isi . "\n";
            }
        }

        return $teks;
    }
}
