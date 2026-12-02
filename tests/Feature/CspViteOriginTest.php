<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Response;
use Tests\TestCase;

/**
 * CSP mengikuti origin Vite dari vite.config.js (lewat public/hot), bukan
 * alamat tetap, dan hanya menambahkannya saat dev server benar-benar hidup.
 */
class CspViteOriginTest extends TestCase
{
    private ?string $publicAsli = null;

    private ?string $direktoriUji = null;

    /** @var resource|null */
    private $pendengar = null;

    protected function tearDown(): void
    {
        $this->tutupPendengar();
        $this->bersihkanDirektori();

        if ($this->publicAsli !== null) {
            $this->app->usePublicPath($this->publicAsli);
        }

        parent::tearDown();
    }

    private function tutupPendengar(): void
    {
        if ($this->pendengar !== null) {
            fclose($this->pendengar);
            $this->pendengar = null;
        }
    }

    private function bersihkanDirektori(): void
    {
        if ($this->direktoriUji === null) {
            return;
        }

        @unlink($this->direktoriUji.DIRECTORY_SEPARATOR.'hot');
        @rmdir($this->direktoriUji);
        $this->direktoriUji = null;
    }

    private function cspDenganHot(?string $isi): string
    {
        $this->publicAsli ??= $this->app->publicPath();

        $this->bersihkanDirektori();

        $this->direktoriUji = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sisuma-csp-'.bin2hex(random_bytes(4));
        mkdir($this->direktoriUji);

        if ($isi !== null) {
            file_put_contents($this->direktoriUji.DIRECTORY_SEPARATOR.'hot', $isi);
        }

        $this->app->usePublicPath($this->direktoriUji);

        return (string) SecurityHeaders::pasang(new Response('ok'))->headers->get('Content-Security-Policy');
    }

    /** Port yang benar-benar menerima koneksi, meniru Vite yang sedang hidup. */
    private function portHidup(): int
    {
        $soket = stream_socket_server('tcp://127.0.0.1:0', $kode, $pesan);

        $this->assertNotFalse($soket, $pesan ?: 'soket uji gagal dibuat');

        $this->pendengar = $soket;
        $nama = stream_socket_get_name($soket, false);

        return (int) substr($nama, strrpos($nama, ':') + 1);
    }

    /** @return array<string, string> */
    private function direktif(string $csp): array
    {
        $hasil = [];

        foreach (explode(';', $csp) as $bagian) {
            $bagian = trim($bagian);

            if ($bagian === '') {
                continue;
            }

            [$nama, $nilai] = array_pad(explode(' ', $bagian, 2), 2, '');

            $hasil[$nama] = $nilai;
        }

        return $hasil;
    }

    public function test_tanpa_berkas_hot_csp_tidak_memuat_origin_vite(): void
    {
        $csp = $this->cspDenganHot(null);

        $this->assertStringNotContainsString('http', $csp);
        $this->assertStringContainsString("script-src 'self' 'unsafe-eval'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
    }

    public function test_hot_basi_tidak_menambah_origin_saat_vite_mati(): void
    {
        // Port 1 tidak pernah mendengarkan, meniru public/hot sisa Vite yang mati.
        $csp = $this->cspDenganHot('http://127.0.0.1:1');

        $this->assertStringNotContainsString('http://127.0.0.1:1', $csp);
        $this->assertStringNotContainsString('ws://', $csp);
        $this->assertStringContainsString("connect-src 'self'", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
    }

    public function test_origin_ditambahkan_lengkap_saat_vite_hidup(): void
    {
        $port = $this->portHidup();
        $direktif = $this->direktif($this->cspDenganHot('http://127.0.0.1:'.$port));

        foreach (['script-src', 'style-src', 'img-src', 'font-src'] as $nama) {
            $this->assertStringContainsString('http://127.0.0.1:'.$port, $direktif[$nama], $nama);
        }

        $this->assertStringContainsString('http://127.0.0.1:'.$port, $direktif['connect-src']);
        $this->assertStringContainsString('ws://127.0.0.1:'.$port, $direktif['connect-src']);
        $this->assertStringNotContainsString('5173', $direktif['connect-src']);
    }

    public function test_host_localhost_dinormalkan_ke_ipv4_juga(): void
    {
        $port = $this->portHidup();
        $direktif = $this->direktif($this->cspDenganHot('http://localhost:'.$port));

        $this->assertStringContainsString('http://127.0.0.1:'.$port, $direktif['script-src']);
        $this->assertStringContainsString('http://localhost:'.$port, $direktif['script-src']);
        $this->assertStringContainsString('ws://localhost:'.$port, $direktif['connect-src']);
    }

    public function test_isi_hot_yang_tidak_valid_diabaikan(): void
    {
        foreach (['bukan-url', '', 'ftp://127.0.0.1:5173'] as $isi) {
            $csp = $this->cspDenganHot($isi);

            $this->assertStringNotContainsString('http', $csp, 'Isi hot: '.var_export($isi, true));
        }
    }
}
