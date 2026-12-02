<?php

namespace App\Providers;

use App\Models\PengaturanInstansi;
use App\Support\ViteDevServer;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Satu aturan sandi untuk reset, profil, dan penggantian sandi wajib.
        Password::defaults(fn () => Password::min(10)->letters()->numbers());

        // Email tautan reset sandi berbahasa Indonesia dengan alamat yang mengikuti
        // APP_URL, memakai kelas notifikasi bawaan agar alur token Laravel tetap utuh.
        ResetPassword::toMailUsing(function ($notifiable, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));

            $berlaku = (int) config('auth.passwords.users.expire', 60);

            return (new MailMessage)
                ->subject('Atur Ulang Kata Sandi SiSuma')
                ->greeting('Halo '.$notifiable->name.',')
                ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun dinas Anda.')
                ->action('Atur Kata Sandi Baru', $url)
                ->line("Tautan ini berlaku {$berlaku} menit dan hanya dapat dipakai satu kali.")
                ->line('Bila Anda tidak meminta pengaturan ulang, abaikan email ini. Kata sandi lama tetap berlaku.');
        });

        // Identitas instansi dibaca dari satu tempat, yaitu menu Pengaturan Instansi.
        View::composer(['layouts.sisurat', 'layouts.guest', 'laporan.pdf', 'arsip.pdf'], function ($view) {
            $view->with('identitas', $this->identitasInstansi());
        });

        $this->abaikanHotFileMati();
    }

    /**
     * Baris pengaturan instansi; sebelum migrasi dijalankan dipakai nilai config
     * agar halaman login tetap bisa dirender (mis. saat pengujian).
     */
    private function identitasInstansi(): PengaturanInstansi
    {
        try {
            return PengaturanInstansi::current();
        } catch (QueryException $galat) {
            // Hanya tabel yang belum dimigrasi yang boleh memakai nilai config;
            // galat lain diteruskan agar tidak tersamarkan sebagai halaman normal.
            if (Schema::hasTable('pengaturan_instansi')) {
                throw $galat;
            }

            return new PengaturanInstansi([
                'nama' => config('sisurat.instansi.nama'),
                'unit' => config('sisurat.instansi.unit'),
            ]);
        }
    }

    /**
     * Vite yang berhenti mendadak meninggalkan public/hot; tanpa ini setiap
     * halaman memuat aset dari port yang sudah tidak mendengarkan.
     */
    private function abaikanHotFileMati(): void
    {
        // Tanpa public/hot pun Vite memakai aset build, jadi cukup hidup() yang
        // diperiksa; berkas kosong menjaga pembacaan tetap tanpa origin dev.
        if ($this->app->runningUnitTests() || ViteDevServer::hidup()) {
            return;
        }

        Vite::useHotFile(storage_path('framework/vite.hot-kosong'));
    }
}
