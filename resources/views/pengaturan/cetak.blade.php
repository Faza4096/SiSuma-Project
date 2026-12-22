@extends('layouts.sisurat')

@section('judul', 'Posisi Cetak Isian')
@section('subjudul', 'Jarak baris dan geseran isian kartu register agar pas dengan form instansi yang sudah tercetak.')

@section('isi')
    <form method="POST" action="{{ route('pengaturan.cetak.update') }}" class="grid items-start gap-4 lg:grid-cols-3">
        @csrf
        @method('PUT')

        <div class="gov-card lg:col-span-2">
            <div class="gov-card-head">
                <p class="gov-card-title">Isian di Form Blanko</p>
                <p class="text-[11.5px] text-slate-500">Hanya untuk cetak isian, bukan kartu lengkap</p>
            </div>

            <div class="grid gap-4 px-5 py-4 sm:grid-cols-2">
                <div>
                    <label class="gov-label" for="blanko_ukuran_teks">Ukuran teks isian (pt)</label>
                    <input id="blanko_ukuran_teks" type="number" step="0.5" min="7" max="16" name="blanko_ukuran_teks"
                           value="{{ old('blanko_ukuran_teks', $p->blankoUkuranTeks()) }}" class="gov-input">
                    <p class="gov-help">Default 10 pt; besarkan bila tulisan isian kurang pas dengan garis form.</p>
                </div>
                <div>
                    <label class="gov-label" for="blanko_jarak_baris">Jarak antar baris isian (mm)</label>
                    <input id="blanko_jarak_baris" type="number" step="0.1" min="4" max="20" name="blanko_jarak_baris"
                           value="{{ old('blanko_jarak_baris', $p->blankoJarakBaris()) }}" class="gov-input">
                    <p class="gov-help">Tinggi satu baris isian; default 7 mm.</p>
                </div>
                <div>
                    <label class="gov-label" for="blanko_geser_x">Geser kanan / kiri (mm)</label>
                    <input id="blanko_geser_x" type="number" step="0.5" min="-10" max="10" name="blanko_geser_x"
                           value="{{ old('blanko_geser_x', $p->blankoGeserX()) }}" class="gov-input">
                    <p class="gov-help">Positif menggeser isian ke kanan, negatif ke kiri.</p>
                </div>
                <div>
                    <label class="gov-label" for="blanko_geser_y">Geser bawah / atas (mm)</label>
                    <input id="blanko_geser_y" type="number" step="0.5" min="-10" max="10" name="blanko_geser_y"
                           value="{{ old('blanko_geser_y', $p->blankoGeserY()) }}" class="gov-input">
                    <p class="gov-help">Positif menggeser isian ke bawah, negatif ke atas.</p>
                </div>
                <p class="gov-help sm:col-span-2">
                    Kertas 163 × 215 mm (area cetak 145 × 195 mm). Cetak mode blanko pada skala 100% /
                    <em>Actual size</em>, tumpuk dengan form asli di atas lampu, lalu isi selisihnya:
                    1 mm selisih = 1 satuan. Geseran bebas per isian diatur dengan menyeret teks di
                    halaman uji.
                </p>
            </div>

            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-100 px-5 py-3">
                <a href="{{ route('register.kalibrasi') }}" target="_blank" class="gov-btn-outline">
                    <x-icon name="print" class="h-4 w-4" /> Buka halaman uji
                </a>
                <button class="gov-btn"><x-icon name="check" class="h-4 w-4" /> Simpan Posisi</button>
            </div>
        </div>

        <div class="gov-card p-5 text-[11.5px] leading-relaxed text-slate-500">
            Halaman uji mencetak penanda kotak putus-putus pada tiap isian beserta koordinat x/y (mm) dari
            pojok kiri-atas kertas; bandingkan dengan garis form asli.
            @if (auth()->user()->punyaRole('admin'))
                <span class="mt-2 block">Nama instansi dan lambang diatur di
                    <a href="{{ route('pengaturan.edit') }}" class="gov-link">Pengaturan Instansi</a>.</span>
            @endif
        </div>
    </form>
@endsection
