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
    public function test_kelas_blade_ada_di_css_hasil_build(): void
    {
        $css = $this->berkasCss();

        if ($css === null) {
            $this->markTestSkipped('CSS hasil build belum ada. Jalankan `npm run build` lebih dulu.');
        }

        $berkas = $this->berkasBlade();
        $kelasCss = $this->kelasDariCss((string) file_get_contents($css));
        $kelasBlade = $this->kelasBlade($berkas);
        $kelasInline = $this->kelasInline($berkas);

        $this->assertNotEmpty($kelasCss, 'CSS hasil build tidak memuat satu pun kelas.');
        $this->assertNotEmpty($kelasBlade, 'Tidak ada atribut class yang terbaca dari Blade.');

        $hilang = [];

        // Kelas yang memang ditulis inline di Blade tidak perlu ada di CSS build.
        foreach (array_diff_key($kelasBlade, $kelasInline) as $kelas => $asal) {
            if (! isset($kelasCss[$kelas])) {
                $hilang[] = "{$kelas} ({$asal})";
            }
        }

        sort($hilang);

        $this->assertSame([], $hilang, "Kelas ini dipakai Blade tetapi tidak ada di CSS hasil build:\n"
            .implode("\n", $hilang));
    }

    public function test_kelas_dari_merge_bertingkat_terbaca(): void
    {
        $berkas = [
            'views/uji.blade.php' => <<<'BLADE'
                <div {{ $attributes->merge(['class' => 'kelas-satu'], ['class' => 'kelas-dua ' . ($a ? 'kelas-tiga' : '')]) }}>
                <div {{ $attributes->merge($bawaan, ['class' => 'kelas-empat']) }}>
                BLADE,
        ];

        $kelas = $this->kelasBlade($berkas);

        $this->assertArrayHasKey('kelas-satu', $kelas);
        $this->assertArrayHasKey('kelas-dua', $kelas);
        $this->assertArrayHasKey('kelas-tiga', $kelas);
        $this->assertArrayHasKey('kelas-empat', $kelas);
    }

    /**
     * Berkas CSS entri dari manifest Vite, atau null bila belum dibangun.
     * Manifest yang menunjuk berkas hilang berarti build tidak lengkap: uji gagal
     * dengan pesan jelas, bukan dengan galat membaca berkas.
     */
    private function berkasCss(): ?string
    {
        $manifest = public_path('build/manifest.json');

        if (! is_file($manifest)) {
            return null;
        }

        $isi = json_decode((string) file_get_contents($manifest), true);
        $keluaran = $isi['resources/css/app.css']['file'] ?? null;

        if ($keluaran === null) {
            $this->fail('Manifest Vite tidak memuat entri `resources/css/app.css`. Jalankan `npm run build` lebih dulu.');
        }

        $berkas = public_path('build/'.$keluaran);

        if (! is_file($berkas)) {
            $this->fail("Manifest Vite menunjuk `{$keluaran}`, tetapi berkas itu tidak ada. Build tidak lengkap: jalankan `npm run build` lebih dulu.");
        }

        return $berkas;
    }

    /**
     * Semua view Blade, sekali baca untuk kedua pemindaian di bawah.
     *
     * @return array<string, string> path relatif => isi berkas
     */
    private function berkasBlade(): array
    {
        $berkas = [];

        // allFiles ikut membaca view di akar folder views; pola `**/*.blade.php`
        // melewatkannya.
        foreach (File::allFiles(resource_path('views')) as $satu) {
            if (! str_ends_with($satu->getFilename(), '.blade.php')) {
                continue;
            }

            $relatif = str_replace(base_path().DIRECTORY_SEPARATOR, '', $satu->getPathname());
            $berkas[$relatif] = (string) file_get_contents($satu->getPathname());
        }

        return $berkas;
    }

    /**
     * Kumpulkan nama kelas dari teks CSS. Escape Tailwind seperti `.sm\:x`
     * atau `.w-\[10px\]` dilepas kembali agar sama dengan tulisan di Blade.
     *
     * @return array<string, true>
     */
    private function kelasDariCss(string $css): array
    {
        preg_match_all('/(?<![-\w])\.((?:\\.|[^\s,{:>}])+)/', $css, $cocok);

        return array_fill_keys(array_map(fn (string $kelas) => str_replace('\\', '', $kelas), $cocok[1]), true);
    }

    /**
     * Kumpulkan kelas dari atribut class dan dari $attributes->merge(['class'
     * => ...]), termasuk cabang ternary seperti `{{ $ok ? 'bg-leaf-50' : '' }}`.
     *
     * @param  array<string, string>  $berkas
     * @return array<string, string> kelas => berkas asal
     */
    private function kelasBlade(array $berkas): array
    {
        $kelas = [];

        foreach ($berkas as $relatif => $isi) {
            // Awalan `:` dan `x-bind:` tidak dihitung: nilainya ekspresi Alpine.
            preg_match_all('/(?<![-\w:])class\s*=\s*(["\'])(.*?)\1/s', $isi, $cocok);

            foreach ($cocok[2] as $nilai) {
                $this->kumpulkanKelas($nilai, $relatif, $kelas);
            }

            // Komponen menulis kelas lewat merge, jadi kelas itu tidak muncul
            // sebagai atribut class biasa. Satu merge bisa memuat beberapa
            // array class, mis. merge(['class' => 'a'], ['class' => 'b']).
            foreach ($this->argumenMerge($isi) as $argumen) {
                preg_match_all("/\[\s*'class'\s*=>\s*((?:[^\[\]'\"]|'[^']*'|\"[^\"]*\")+)\]/s", $argumen, $gabung);

                foreach ($gabung[1] as $ekspresi) {
                    preg_match_all('/([\'"])(.*?)\1/s', $ekspresi, $literal);

                    foreach ($literal[2] as $teks) {
                        $this->kumpulkanKelas($teks, $relatif, $kelas);
                    }
                }
            }
        }

        return $kelas;
    }

    /**
     * Ambil isi tanda kurung setiap pemanggilan merge(...). Penghitung
     * kedalaman dan status kutip mencegah kurung bersarang seperti
     * `($icon ? ' pl-9' : '')` atau kurung di dalam string memotong argumen.
     *
     * @return list<string>
     */
    private function argumenMerge(string $isi): array
    {
        $argumen = [];
        $panjang = strlen($isi);
        $posisi = 0;

        while (($awal = strpos($isi, 'merge(', $posisi)) !== false) {
            $i = $awal + 6;
            $dalam = 1;
            $kutip = null;

            for (; $i < $panjang && $dalam > 0; $i++) {
                $huruf = $isi[$i];

                if ($kutip !== null) {
                    if ($huruf === '\\') {
                        $i++;
                    } elseif ($huruf === $kutip) {
                        $kutip = null;
                    }
                } elseif ($huruf === "'" || $huruf === '"') {
                    $kutip = $huruf;
                } elseif ($huruf === '(') {
                    $dalam++;
                } elseif ($huruf === ')') {
                    $dalam--;
                }
            }

            $argumen[] = substr($isi, $awal + 6, $i - 1 - ($awal + 6));
            $posisi = $i;
        }

        return $argumen;
    }

    /**
     * Pecah satu nilai class menjadi nama kelas. Bagian statis dibersihkan dari
     * ekspresi Blade, sedangkan isi kutip di cabang ternary ikut diambil, mis.
     * {{ $x ? 'pl-9' : '' }}.
     *
     * @param  array<string, string>  $kelas
     */
    private function kumpulkanKelas(string $nilai, string $relatif, array &$kelas): void
    {
        $statis = (string) preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}/s', ' ', $nilai);
        preg_match_all("/[?:]\s*\(?\s*'([^']*)'/", $nilai, $cabang);
        $kandidat = preg_split('/\s+/', $statis.' '.implode(' ', $cabang[1])) ?: [];

        foreach ($kandidat as $token) {
            // Sisa tanda baca, nama variabel, dan operator bukan kelas.
            if ($token === '' || preg_match("/[{}\$?<>\"'=(),|&:]/", $token)) {
                continue;
            }

            $kelas[$token] ??= $relatif;
        }
    }

    /**
     * Kelas yang ditulis langsung di Blade, bukan dari Tailwind: pemilih di blok
     * <style> halaman (kop surat, kartu disposisi, kalibrasi, PDF) dan kelas yang
     * hanya dipakai sebagai pemilih JavaScript. Namanya didaftar dari isi view,
     * jadi kelas baru tetap diperiksa walau awalannya sama.
     *
     * @param  array<string, string>  $berkas
     * @return array<string, true>
     */
    private function kelasInline(array $berkas): array
    {
        $kelas = [];

        foreach ($berkas as $isi) {
            preg_match_all('/<style\b[^>]*>(.*?)<\/style>/s', $isi, $gaya);

            // Pemilih inline bisa menempel pada tag atau kelas lain, mis.
            // `table.data` dan `.kartu-kertas.kartu-blanko`, jadi setiap `.nama`
            // dihitung. Angka sesudah titik (`.5mm`) tidak ikut karena bukan huruf.
            foreach ($gaya[1] as $css) {
                preg_match_all('/\.([a-zA-Z_][\w-]*)/', $css, $nama);

                foreach ($nama[1] as $satu) {
                    $kelas[$satu] = true;
                }
            }

            preg_match_all("/querySelector(?:All)?\(\s*'\.([\w-]+)'/", $isi, $pemilih);

            foreach ($pemilih[1] as $nama) {
                $kelas[$nama] = true;
            }
        }

        return $kelas;
    }
}
