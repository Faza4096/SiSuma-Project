<?php

namespace App\Http\Controllers;

use App\Models\LogAktivitas;
use App\Models\PengaturanInstansi;
use Illuminate\Http\Request;

/**
 * Penyetelan posisi isian saat mencetak mode blanko. Dipisah dari pengaturan
 * identitas instansi supaya staf (Super TU) yang mencetak kartu bisa
 * mencocokkan sendiri dengan form asli tanpa boleh mengubah kop dan lambang.
 */
class PengaturanCetakController extends Controller
{
    public function edit()
    {
        return view('pengaturan.cetak', ['p' => PengaturanInstansi::current()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'blanko_jarak_baris' => ['required', 'numeric', 'between:4,20'],
            'blanko_geser_x' => ['required', 'numeric', 'between:-10,10'],
            'blanko_geser_y' => ['required', 'numeric', 'between:-10,10'],
        ]);

        PengaturanInstansi::current()->update([
            'blanko_jarak_baris' => round((float) $data['blanko_jarak_baris'], 2),
            'blanko_geser_x' => round((float) $data['blanko_geser_x'], 2),
            'blanko_geser_y' => round((float) $data['blanko_geser_y'], 2),
        ]);

        LogAktivitas::catat('pengaturan.cetak', 'Posisi cetak isian blanko diperbarui');

        return back()->with('ok', 'Posisi cetak isian disimpan dan langsung dipakai saat mencetak.');
    }
}
