<?php

namespace App\Http\Middleware;

use App\Support\ViteDevServer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan seluruh respons, termasuk halaman galat yang dirender Kernel
 * di luar pipeline middleware.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        return self::pasang($next($request));
    }

    public static function pasang(Response $response): Response
    {
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Content-Security-Policy', self::kebijakan());

        return $response;
    }

    /**
     * Alpine butuh 'unsafe-eval' (x-data lewat new Function); ganti dengan
     * build CSP-safe (@alpinejs/csp) untuk menghapusnya.
     */
    private static function kebijakan(): string
    {
        $skrip = "'self' 'unsafe-eval'";
        $gaya = "'self' 'unsafe-inline'";
        $gambar = "'self' data:";
        $font = "'self' data:";
        $koneksi = "'self'";

        // Vite dev server memuat aset, font, dan HMR dari origin terpisah yang
        // mengikuti vite.config.js lewat public/hot, bukan nilai tetap. public/hot
        // yang tertinggal setelah Vite mati tidak boleh melonggarkan CSP, karena
        // aset saat itu dilayani dari hasil build.
        if (ViteDevServer::hidup()) {
            $vite = ViteDevServer::origins();
            $aset = self::daftar($vite);

            $skrip .= $aset;
            $gaya .= $aset;
            $gambar .= $aset;
            $font .= $aset;
            $koneksi .= $aset.self::daftar(array_map(ViteDevServer::websocket(...), $vite));
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src {$skrip}",
            "style-src {$gaya}",
            "img-src {$gambar}",
            "font-src {$font}",
            "connect-src {$koneksi}",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** @param list<string> $sumber */
    private static function daftar(array $sumber): string
    {
        return $sumber === [] ? '' : ' '.implode(' ', $sumber);
    }
}
