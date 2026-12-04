<?php

namespace App\Http\Controllers;

use App\Models\Klasifikasi;
use App\Models\LogAktivitas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KlasifikasiController extends Controller
{
    public function index()
    {
        return view('master.klasifikasi.index', [
            'items' => Klasifikasi::withCount('suratMasuk')->orderBy('kode')->paginate(10),
        ]);
    }

    public function create()
    {
        return view('master.klasifikasi.form', ['item' => new Klasifikasi]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        Klasifikasi::create($data);
        LogAktivitas::catat('klasifikasi.baru', "Klasifikasi {$data['kode']} ditambahkan");

        return redirect()->route('klasifikasi.index')->with('ok', 'Klasifikasi berhasil ditambahkan.');
    }

    public function edit(Klasifikasi $klasifikasi)
    {
        return view('master.klasifikasi.form', ['item' => $klasifikasi]);
    }

    public function update(Request $request, Klasifikasi $klasifikasi)
    {
        $data = $this->validated($request, $klasifikasi);

        $klasifikasi->update($data);
        LogAktivitas::catat('klasifikasi.ubah', "Klasifikasi {$klasifikasi->kode} diperbarui");

        return redirect()->route('klasifikasi.index')->with('ok', 'Klasifikasi berhasil diperbarui.');
    }

    public function destroy(Klasifikasi $klasifikasi)
    {
        if ($klasifikasi->suratMasuk()->exists()) {
            return back()->with('err', 'Klasifikasi masih dipakai surat, tidak dapat dihapus.');
        }

        $kode = $klasifikasi->kode;
        $klasifikasi->delete();
        LogAktivitas::catat('klasifikasi.hapus', "Klasifikasi {$kode} dihapus");

        return redirect()->route('klasifikasi.index')->with('ok', 'Klasifikasi berhasil dihapus.');
    }

    /** Kebijakan retensi: kategori aktif/inaktif/permanen + jumlah tahun. */
    private function validated(Request $request, ?Klasifikasi $klasifikasi = null): array
    {
        $data = $request->validate([
            'kode' => ['required', 'string', 'max:20', Rule::unique('klasifikasi', 'kode')->ignore($klasifikasi?->id)],
            'uraian' => ['required', 'string', 'max:255'],
            'retensi_kategori' => ['nullable', Rule::in(array_keys(Klasifikasi::RETENSI))],
            'retensi_tahun' => [
                'nullable',
                'integer',
                'min:1',
                'max:100',
                Rule::requiredIf(fn () => in_array($request->input('retensi_kategori'), ['aktif', 'inaktif'], true)),
            ],
        ], [
            'retensi_tahun.required' => 'Jumlah tahun retensi wajib diisi untuk kategori aktif atau inaktif.',
            'retensi_tahun.integer' => 'Jumlah tahun retensi harus berupa angka.',
        ]);

        if (! in_array($data['retensi_kategori'] ?? null, ['aktif', 'inaktif'], true)) {
            $data['retensi_tahun'] = null;
        }

        return $data;
    }
}
