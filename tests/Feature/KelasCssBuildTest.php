<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Memastikan setiap kelas yang ditulis di atribut class Blade ikut terkompilasi
 * ke CSS hasil build. Pemangkasan content Tailwind bisa menghilangkan kelas yang
 * masih dipakai, dan halaman tetap terbuka sehingga kesalahannya tidak terlihat
 * di uji lain.
 *
 * Uji ini butuh hasil `npm run build`. Bila manifest Vite belum ada (folder
 * public/build diabaikan Git), uji dilewati.
 */
class KelasCssBuildTest extends TestCase
{
    /**
     * Kelas yang memang tidak berasal dari Tailwind: ditulis di blok <style>
     * halaman (kartu disposisi, kalibrasi, PDF) atau hanya dipakai sebagai
     * pemilih JavaScript.
     */
    private const DIKECUALIKAN = [
        '/^kd-/',        // kartu disposisi
        '/^kalibrasi-/', // halaman kalibrasi
        '/^kartu-/',     // kartu disposisi setengah folio
        '/^pilih-/',     // kotak centang yang dipilih lewat querySelector
        '/^kop/',        // kop surat pada PDF dan berita acara
        '/^toolbar/',    // bilah tombol di halaman cetak
        '/^(garis|judul|kecil|nomor|ringkas|ruang|sub-judul|ttd|ttd-wrap|data|secondary)$/',
    ];

    public function test_kelas_blade_ada_di_css_hasil_build(): void
    {
        $css = $this->berkasCss();

        if ($css === null) {
            $this->markTestSkipped('CSS hasil build belum ada. Jalankan `npm run build` lebih dulu.');
        }

        $kelasCss = $this->kelasCss($css);
        $kelasBlade = $this->kelasBlade();

        $this->assertNotEmpty($kelasCss, 'CSS hasil build tidak memuat satu pun kelas.');
        $this->assertNotEmpty($kelasBlade, 'Tidak ada atribut class yang terbaca dari Blade.');

        $hilang = [];

        foreach ($kelasBlade as $kelas => $berkas) {
            if (! isset($kelasCss[$kelas]) && ! $this->dikecualikan($kelas)) {
                $hilang[] = "{$kelas} ({$berkas})";
            }
        }

        sort($hilang);

        $this->assertSame([], $hilang, "Kelas ini dipakai Blade tetapi tidak ada di CSS hasil build:\n"
            .implode("\n", $hilang));
    }

    /** Berkas CSS entri dari manifest Vite, atau null bila belum dibangun. */
    private function berkasCss(): ?string
    {
        $manifest = public_path('build/manifest.json');

        if (! is_file($manifest)) {
            return null;
        }

        $entri = json_decode((string) file_get_contents($manifest), true)['resources/css/app.css'] ?? null;

        return $entri === null ? null : public_path('build/'.$entri['file']);
    }

    /**
     * Kumpulkan nama kelas dari pemilih CSS. Escape Tailwind seperti `.sm\:x`
     * atau `.w-\[10px\]` dilepas kembali agar sama dengan tulisan di Blade.
     *
     * @return array<string, true>
     */
    private function kelasCss(string $berkas): array
    {
        preg_match_all('/(?<![-\w])\.((?:\\.|[^\s,{:>}])+)/', (string) file_get_contents($berkas), $cocok);

        return array_fill_keys(array_map(fn (string $kelas) => str_replace('\\', '', $kelas), $cocok[1]), true);
    }

    /**
     * Kumpulkan kelas dari atribut class di seluruh Blade, termasuk cabang
     * ternary di dalam ekspresi Blade seperti `{{ $ok ? 'bg-leaf-50' : '' }}`.
     *
     * @return array<string, string> kelas => berkas asal
     */
    private function kelasBlade(): array
    {
        $kelas = [];

        // allFiles ikut membaca view di akar folder views; pola `**/*.blade.php`
        // melewatkannya.
        foreach (File::allFiles(resource_path('views')) as $satu) {
            if (! str_ends_with($satu->getFilename(), '.blade.php')) {
                continue;
            }

            $berkas = $satu->getPathname();
            $isi = (string) file_get_contents($berkas);
            $relatif = str_replace(base_path().DIRECTORY_SEPARATOR, '', $berkas);

            // Awalan `:` dan `x-bind:` tidak dihitung: nilainya ekspresi Alpine.
            preg_match_all('/(?<![-\w:])class\s*=\s*(["\'])(.*?)\1/s', $isi, $cocok);

            foreach ($cocok[2] as $nilai) {
                // Bagian statis: buang dulu seluruh ekspresi Blade.
                $kandidat = preg_split('/\s+/', (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', ' ', $nilai)) ?: [];

                // Bagian dinamis: hanya cabang ternary, mis. {{ $x ? 'a' : 'b' }}.
                preg_match_all("/(?:\?|:)\s*\(?\s*'([^']*)'/", $nilai, $cabang);

                foreach ($cabang[1] as $satu) {
                    $kandidat = array_merge($kandidat, preg_split('/\s+/', $satu) ?: []);
                }

                foreach ($kandidat as $token) {
                    // Sisa tanda baca, nama variabel, dan operator bukan kelas.
                    if ($token === '' || preg_match("/[{}\$?<>\"'=(),|&:]/", $token)) {
                        continue;
                    }

                    $kelas[$token] ??= $relatif;
                }
            }
        }

        return $kelas;
    }

    private function dikecualikan(string $kelas): bool
    {
        foreach (self::DIKECUALIKAN as $pola) {
            if (preg_match($pola, $kelas) === 1) {
                return true;
            }
        }

        return false;
    }
}
