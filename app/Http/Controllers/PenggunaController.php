<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\Role;
use App\Models\UnitKerja;
use App\Models\User;
use App\Services\SesiPenggunaService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PenggunaController extends Controller
{
    public function index(Request $request)
    {
        $items = User::with(['role', 'unit'])
            ->when($request->query('cari'), function ($q, $cari) {
                $q->where(fn ($w) => $w->where('name', 'like', "%{$cari}%")
                    ->orWhere('email', 'like', "%{$cari}%")
                    ->orWhere('nip', 'like', "%{$cari}%"));
            })
            ->when($request->query('role'), fn ($q, $role) => $q->whereHas('role', fn ($r) => $r->where('nama', $role)))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('master.pengguna.index', ['items' => $items, 'roles' => Role::orderBy('nama')->get()]);
    }

    public function create()
    {
        return view('master.pengguna.form', $this->options(new User()));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        // Satu aturan sandi dengan reset, profil, dan penggantian sandi wajib.
        $data['password'] = $request->validate([
            'password' => ['required', 'string', Password::defaults()],
        ])['password'];
        // Akun baru selalu memakai sandi sementara: wajib diganti saat login pertama.
        $data['must_change_password'] = true;

        $user = User::create($data);
        LogAktivitas::catat('pengguna.baru', "Pengguna {$user->name} ditambahkan");

        return redirect()->route('pengguna.index')->with('ok', 'Pengguna berhasil ditambahkan.');
    }

    public function edit(User $pengguna)
    {
        return view('master.pengguna.form', $this->options($pengguna));
    }

    public function update(Request $request, User $pengguna, SesiPenggunaService $sesi)
    {
        $data = $this->validated($request, $pengguna);
        $sandiDireset = $request->filled('password');

        // Menonaktifkan akun sendiri akan langsung memutus sesi ini.
        if (array_key_exists('aktif', $data) && ! $data['aktif'] && $pengguna->is($request->user())) {
            return back()->withInput()->with('err', 'Anda tidak dapat menonaktifkan akun yang sedang digunakan.');
        }

        // Mengubah peran sendiri dapat mencabut akses administrator tanpa jalan kembali.
        if ($pengguna->is($request->user()) && (int) $data['role_id'] !== (int) $pengguna->role_id) {
            return back()->withInput()->with('err', 'Anda tidak dapat mengubah peran akun sendiri.');
        }

        if ($sandiDireset) {
            $data['password'] = $request->validate([
                'password' => ['string', Password::defaults()],
            ])['password'];
            // Sandi yang direset administrator wajib diganti pengguna.
            $data['must_change_password'] = true;
        }

        $pengguna->update($data);

        if ($sandiDireset) {
            // Perangkat yang sudah masuk harus terlempar: sesi lama dihapus dan
            // cookie "ingat saya" tidak berlaku lagi.
            $pengguna->setRememberToken(Str::random(60));
            $pengguna->save();

            $sesi->putuskan($pengguna);
        }

        LogAktivitas::catat('pengguna.ubah', "Pengguna {$pengguna->name} diperbarui");

        return redirect()->route('pengguna.index')->with('ok', 'Data pengguna berhasil diperbarui.');
    }

    public function destroy(Request $request, User $pengguna)
    {
        if ($pengguna->is($request->user())) {
            return back()->with('err', 'Anda tidak dapat menghapus akun yang sedang digunakan.');
        }

        // Administrator aktif terakhir tidak boleh dihapus maupun dinonaktifkan,
        // agar tidak ada instalasi yang kehilangan akses administrasi.
        if ($pengguna->punyaRole('admin') && $pengguna->aktif
            && User::whereHas('role', fn ($q) => $q->where('nama', 'admin'))->where('aktif', true)->count() <= 1) {
            return back()->with('err', 'Akun administrator aktif terakhir tidak dapat dihapus atau dinonaktifkan.');
        }

        // Surat yang dicatat dan register yang dibuat menahan penghapusan akun
        // (foreign key tanpa onDelete). Surat di arsip terhapus pun masih
        // mereferensikan akun, jadi riwayat diperiksa termasuk yang terhapus.
        // Jejaknya harus tetap utuh: nonaktifkan.
        if ($pengguna->suratMasukDiarsipkan()->withTrashed()->exists() || $pengguna->disposisiDibuat()->withTrashed()->exists()) {
            $pengguna->update(['aktif' => false]);

            return back()->with('ok', 'Akun memiliki riwayat surat atau register, jadi hanya dinonaktifkan.');
        }

        $nama = $pengguna->name;
        $pengguna->delete();
        LogAktivitas::catat('pengguna.hapus', "Pengguna {$nama} dihapus");

        return redirect()->route('pengguna.index')->with('ok', 'Pengguna berhasil dihapus.');
    }

    private function options(User $user): array
    {
        return [
            'item' => $user,
            'roles' => Role::orderBy('nama')->get(),
            'units' => UnitKerja::orderBy('nama')->get(),
        ];
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nip' => ['nullable', 'string', 'max:25'],
            'jabatan' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'role_id' => ['required', 'exists:roles,id'],
            'unit_id' => ['nullable', 'exists:unit_kerja,id'],
            'aktif' => ['sometimes', 'boolean'],
        ]);

        // Form selalu mengirim nilai aktif; permintaan lain tanpa kolom ini
        // tidak boleh diam-diam menonaktifkan akun.
        if ($request->has('aktif')) {
            $data['aktif'] = $request->boolean('aktif');
        }

        return $data;
    }
}
