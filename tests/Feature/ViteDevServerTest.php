<?php

namespace Tests\Feature;

use App\Support\ViteDevServer;
use Tests\TestCase;

/**
 * ViteDevServer adalah satu-satunya pembaca public/hot, dipakai CSP dan
 * AppServiceProvider, jadi pembacaan alamatnya diuji langsung.
 */
class ViteDevServerTest extends TestCase
{
    private ?string $publicAsli = null;

    private ?string $direktoriUji = null;

    protected function tearDown(): void
    {
        $this->bersihkan();

        if ($this->publicAsli !== null) {
            $this->app->usePublicPath($this->publicAsli);
        }

        parent::tearDown();
    }

    private function bersihkan(): void
    {
        if ($this->direktoriUji === null) {
            return;
        }

        @unlink($this->direktoriUji.DIRECTORY_SEPARATOR.'hot');
        @rmdir($this->direktoriUji);
        $this->direktoriUji = null;
    }

    private function pakaiHot(?string $isi): void
    {
        $this->publicAsli ??= $this->app->publicPath();

        $this->bersihkan();

        $this->direktoriUji = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sisuma-vite-'.bin2hex(random_bytes(4));
        mkdir($this->direktoriUji);

        if ($isi !== null) {
            file_put_contents($this->direktoriUji.DIRECTORY_SEPARATOR.'hot', $isi);
        }

        $this->app->usePublicPath($this->direktoriUji);
    }

    public function test_alamat_mengikuti_isi_hot_file(): void
    {
        $this->pakaiHot('http://127.0.0.1:5199');

        $this->assertSame(['host' => '127.0.0.1', 'port' => 5199], ViteDevServer::alamat());
        $this->assertSame(['http://127.0.0.1:5199', 'http://localhost:5199'], ViteDevServer::origins());
    }

    public function test_origin_ipv6_dinormalkan_dan_websocket_mengikuti_skema(): void
    {
        $origin = ViteDevServer::dariIsi('http://[::1]:5200');

        $this->assertSame(['http://127.0.0.1:5200', 'http://localhost:5200'], $origin);
        $this->assertStringNotContainsString('[::1]', implode(' ', $origin));

        $this->assertSame(
            ['https://vite.contoh.test:6000'],
            ViteDevServer::dariIsi('https://vite.contoh.test:6000'),
        );
        $this->assertSame('ws://127.0.0.1:5173', ViteDevServer::websocket('http://127.0.0.1:5173'));
        $this->assertSame('wss://vite.contoh.test:6000', ViteDevServer::websocket('https://vite.contoh.test:6000'));
    }

    public function test_alamat_memakai_port_bawaan_skema(): void
    {
        $this->pakaiHot('https://vite.contoh.test');
        $this->assertSame(['host' => 'vite.contoh.test', 'port' => 443], ViteDevServer::alamat());

        $this->pakaiHot('http://vite.contoh.test');
        $this->assertSame(['host' => 'vite.contoh.test', 'port' => 80], ViteDevServer::alamat());
    }

    public function test_alamat_null_tanpa_isi_yang_bisa_dibaca(): void
    {
        $this->pakaiHot(null);
        $this->assertNull(ViteDevServer::alamat());
        $this->assertNull(ViteDevServer::isi());
        $this->assertSame([], ViteDevServer::origins());
        $this->assertFalse(ViteDevServer::hidup());

        $this->pakaiHot("  \n ");
        $this->assertNull(ViteDevServer::alamat());
        $this->assertSame([], ViteDevServer::origins());

        $this->pakaiHot('bukan-url');
        $this->assertNull(ViteDevServer::alamat());
    }

    public function test_hidup_false_saat_tidak_ada_yang_mendengarkan(): void
    {
        $this->pakaiHot('http://127.0.0.1:1');

        $this->assertFalse(ViteDevServer::hidup());
    }

    public function test_hidup_true_saat_port_mendengarkan(): void
    {
        $soket = stream_socket_server('tcp://127.0.0.1:0', $kode, $pesan);

        $this->assertNotFalse($soket, $pesan ?: 'soket uji gagal dibuat');

        $alamat = stream_socket_get_name($soket, false);
        $port = (int) substr($alamat, strrpos($alamat, ':') + 1);

        try {
            $this->pakaiHot('http://127.0.0.1:'.$port);

            $this->assertTrue(ViteDevServer::hidup());
        } finally {
            fclose($soket);
        }
    }
}
