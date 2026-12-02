<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Satu-satunya pembaca public/hot, berkas yang ditulis Vite dari server.host
 * dan server.port di vite.config.js. Dipakai CSP (SecurityHeaders) dan
 * pengecekan dev server yang sudah mati (AppServiceProvider), sehingga alamat
 * Vite tidak pernah ditulis manual di dua tempat.
 */
final class ViteDevServer
{
    /** Lokasi penanda dev server; satu alamat saja untuk seluruh aplikasi. */
    private static function berkas(): string
    {
        return public_path('hot');
    }

    /** Isi public/hot yang sudah dirapikan, atau null bila tidak ada. */
    public static function isi(): ?string
    {
        $berkas = self::berkas();

        if (! is_file($berkas)) {
            return null;
        }

        $isi = @file_get_contents($berkas);

        if ($isi === false || trim($isi) === '') {
            return null;
        }

        return trim($isi);
    }

    /** Alamat host dan port dev server seperti yang diumumkan Vite. */
    public static function alamat(): ?array
    {
        $bagian = parse_url(self::isi() ?? '');

        if (! is_array($bagian) || ! isset($bagian['host'])) {
            return null;
        }

        $port = $bagian['port'] ?? (($bagian['scheme'] ?? 'http') === 'https' ? 443 : 80);

        return ['host' => $bagian['host'], 'port' => (int) $port];
    }

    /**
     * Origin yang boleh dimuat halaman, atau daftar kosong bila aset memakai
     * hasil build.
     *
     * @return list<string>
     */
    public static function origins(): array
    {
        $isi = self::isi();

        return $isi === null ? [] : self::dariIsi($isi);
    }

    /**
     * @return list<string>
     */
    public static function dariIsi(string $isi): array
    {
        $bagian = parse_url(trim($isi));

        if (! is_array($bagian) || ! isset($bagian['host'])) {
            return [];
        }

        $skema = strtolower($bagian['scheme'] ?? 'http');

        if (! in_array($skema, ['http', 'https'], true)) {
            return [];
        }

        $port = isset($bagian['port']) ? ':'.$bagian['port'] : '';
        $host = strtolower(trim($bagian['host'], '[]'));

        // Chrome menolak literal IPv6 ("http://[::1]:5173") sebagai sumber CSP,
        // jadi host loopback dipetakan ke dua alias yang pasti diterima browser.
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true)) {
            return [$skema.'://127.0.0.1'.$port, $skema.'://localhost'.$port];
        }

        return [$skema.'://'.$bagian['host'].$port];
    }

    /** Origin yang sama untuk WebSocket HMR (ws/wss). */
    public static function websocket(string $origin): string
    {
        return (string) preg_replace('/^http(s?)/', 'ws$1', $origin);
    }

    /**
     * Apakah dev server yang tercatat di public/hot masih menerima koneksi.
     * Hasilnya ditahan lima detik agar satu halaman tidak membuka soket
     * berulang kali, tanpa menahan halaman pada server yang sudah mati.
     */
    public static function hidup(): bool
    {
        $alamat = self::alamat();

        if ($alamat === null) {
            return false;
        }

        $kunci = 'vite-hot:'.$alamat['host'].':'.$alamat['port'];

        return (bool) Cache::store('file')->remember(
            $kunci,
            5,
            fn () => self::portMendengarkan($alamat['host'], $alamat['port']),
        );
    }

    /** Vite biasanya mendengarkan di IPv4, sedangkan localhost bisa diarahkan ke IPv6. */
    private static function portMendengarkan(string $host, int $port): bool
    {
        $alamat = in_array($host, ['localhost', '127.0.0.1'], true)
            ? ['127.0.0.1', '::1']
            : [$host];

        foreach ($alamat as $satu) {
            $soket = @fsockopen($satu, $port, $kode, $pesan, 0.2);

            if ($soket !== false) {
                fclose($soket);

                return true;
            }
        }

        return false;
    }
}
