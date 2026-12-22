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
            'blanko_ukuran_teks' => ['sometimes', 'required', 'numeric', 'between:7,16'],
            'blanko_posisi_isian' => ['sometimes', 'nullable', 'string'],
        ]);

        $nilai = [
            'blanko_jarak_baris' => round((float) $data['blanko_jarak_baris'], 2),
            'blanko_geser_x' => round((float) $data['blanko_geser_x'], 2),
            'blanko_geser_y' => round((float) $data['blanko_geser_y'], 2),
        ];

        if (array_key_exists('blanko_ukuran_teks', $data)) {
            $nilai['blanko_ukuran_teks'] = round((float) $data['blanko_ukuran_teks'], 2);
        }

        // Halaman uji mengirim geseran per isian sebagai JSON; formulir Posisi
        // Cetak tidak mengirimnya, jadi isian lama tetap dipakai.
        if ($request->has('blanko_posisi_isian')) {
            $posisi = json_decode((string) $request->input('blanko_posisi_isian', ''), true);
            $bersih = is_array($posisi) ? PengaturanInstansi::rapikanPosisiIsian($posisi) : [];

            $nilai['blanko_posisi_isian'] = $bersih ?: null;
        }

        PengaturanInstansi::current()->update($nilai);

        LogAktivitas::catat('pengaturan.cetak', 'Posisi cetak isian blanko diperbarui');

        return back()->with('ok', 'Posisi cetak isian disimpan dan langsung dipakai saat mencetak.');
    }
}
