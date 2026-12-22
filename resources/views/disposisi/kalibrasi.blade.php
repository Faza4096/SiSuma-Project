<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Uji Kalibrasi Isian — SiSuma</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon-lambang.png') }}">
    @vite(['resources/css/app.css'])
    @php
        $margin = $instansi->marginKartu(true);
        $kertas = $instansi->ukuranKertas(true);
        $geserX = $instansi->blankoGeserX();
        $geserY = $instansi->blankoGeserY();
        $jarakBaris = $instansi->blankoJarakBaris();
        $ukuranTeks = $instansi->blankoUkuranTeks();
        $posisiIsian = $instansi->blankoPosisiIsian();
    @endphp
    <style>
        /* Sama seperti mode blanko: kertas form instansi 163 × 215 mm, area isian
           145 × 195 mm. Penggaris memakai titik 0,0 = pojok kiri-atas area isian,
           jadi selisih ke kotak isian pada form instansi terbaca langsung dalam mm. */
        /* Margin @page nol; posisi diatur padding pembungkus agar sama dengan
           hasil cetak kartu dan tidak bergantung pengaturan dialog peramban. */
        @page { size: {{ $kertas['lebar'] }}mm {{ $kertas['tinggi'] }}mm; margin: 0; }

        .kalibrasi-kertas {
            position: relative;
            box-sizing: border-box;
            width: {{ $kertas['lebar'] }}mm;
            height: 215mm;
            margin: 0 auto;
            padding: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm;
            background: #fff;
            border: 1px dashed #94a3b8;
        }

        /* Latar pembanding dari scan/foto form fisik; tidak ikut tercetak.
           Pembungkus memotong gambar di tepi kertas; gambar di dalamnya bisa
           diputar, digeser, dan diskalakan agar foto sejajar dengan penggaris. */
        .kalibrasi-pembanding {
            position: absolute;
            inset: 0;
            overflow: hidden;
            pointer-events: none;
        }
        .kalibrasi-pembanding-gambar {
            position: absolute;
            inset: 0;
            background-position: center;
            background-size: 100% 100%;
            background-repeat: no-repeat;
            transform-origin: center;
        }

        .kalibrasi-panel {
            display: grid;
            gap: 0.75rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid #f1f5f9;
        }

        @media (min-width: 768px) {
            .kalibrasi-panel { grid-template-columns: 1fr 1fr; }
        }

        .kalibrasi-kolom { min-width: 0; }
        .kalibrasi-judul {
            margin: 0 0 0.35rem;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #475569;
        }
        .kalibrasi-baris { display: flex; flex-wrap: wrap; align-items: center; gap: 0.5rem; }
        .kalibrasi-input { max-width: 100%; font-size: 12px; }
        .kalibrasi-opsi {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 0.35rem;
            font-size: 12px;
            color: #334155;
        }
        .kalibrasi-opsi input[type="range"] { flex: 1 1 auto; min-width: 0; accent-color: #1e40af; }
        .kalibrasi-nilai {
            flex: 0 0 4.5em;
            text-align: right;
            font-variant-numeric: tabular-nums;
            color: #0f172a;
        }
        .kalibrasi-catatan { margin: 0.35rem 0 0; font-size: 11px; line-height: 1.5; color: #64748b; }
        .kalibrasi-simpan {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: flex-end;
            gap: 0.5rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid #f1f5f9;
        }
        .kalibrasi-pesan { font-size: 11px; color: #64748b; }
        .kalibrasi-sukses {
            margin-top: 0.75rem;
            padding: 0.5rem 0.75rem;
            border: 1px solid #86efac;
            background: #f0fdf4;
            font-size: 12px;
            color: #166534;
        }

        .kalibrasi-area {
            position: relative;
            width: 145mm;
            height: 195mm;
            outline: 1px solid #94a3b8;
            overflow: visible;
            background-image:
                linear-gradient(to right, rgba(148, 163, 184, 0.45) 1px, transparent 1px),
                linear-gradient(to bottom, rgba(148, 163, 184, 0.45) 1px, transparent 1px);
            background-size: 10mm 10mm;
        }

        .kalibrasi-tick { position: absolute; font-size: 6pt; line-height: 1; color: #475569; }
        .kalibrasi-tick-x { top: 0.5mm; transform: translateX(1px); }
        .kalibrasi-tick-y { left: 1px; transform: translateY(-1.2mm); }

        .kalibrasi-sudut { position: absolute; width: 4mm; height: 4mm; }
        .kalibrasi-sudut::before,
        .kalibrasi-sudut::after { content: ''; position: absolute; background: #475569; }
        .kalibrasi-sudut::before { left: 0; right: 0; top: 50%; height: 0.15mm; }
        .kalibrasi-sudut::after { top: 0; bottom: 0; left: 50%; width: 0.15mm; }

        /* Isian yang benar-benar dicetak mode blanko, digambar di atas penggaris. */
        .kalibrasi-kartu { position: absolute; inset: 0; }

        /* Tiap isian bisa diseret bebas di atas kertas untuk mencocokkan garis form. */
        .kalibrasi-kartu [data-isian] {
            cursor: move;
            user-select: none;
            touch-action: none;
        }

        /* Lapisan penanda: kotak putus-putus + koordinat mm tiap isian. */
        .kalibrasi-penanda { position: absolute; inset: 0; pointer-events: none; }
        .kal-kotak { position: absolute; border: 0.2mm dashed #b91c1c; }
        .kal-teks {
            position: absolute;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 4.5pt;
            line-height: 1.15;
            color: #b91c1c;
            white-space: nowrap;
            background: rgba(255, 255, 255, 0.85);
            padding: 0 0.4mm;
        }

        @media print {
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }
            .toolbar-kalibrasi { display: none !important; }
            .kalibrasi-pembanding { display: none !important; }
            .kalibrasi-bungkus { padding: 0 !important; overflow: visible !important; }
            .kalibrasi-kertas {
                width: {{ $kertas['lebar'] }}mm;
                height: {{ $kertas['tinggi'] }}mm;
                margin: 0;
                padding: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm;
                border: 0;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-100 py-6">

<div class="toolbar-kalibrasi mx-auto mb-4 w-full border border-slate-200 bg-white px-4 py-3" style="max-width: {{ $kertas['lebar'] }}mm">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">Uji Kalibrasi Isian · Blanko ½ Folio</p>
            <p class="mt-0.5 text-xs text-slate-600">
                Geseran saat ini: X {{ $geserX }} mm · Y {{ $geserY }} mm · Jarak baris {{ $jarakBaris }} mm · Ukuran teks {{ $ukuranTeks }} pt
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('register.index') }}" class="gov-btn-outline">
                <x-icon name="arrow-left" class="h-4 w-4" /> Register
            </a>
            <a href="{{ route('pengaturan.cetak.edit') }}" class="gov-btn-outline">
                <x-icon name="building" class="h-4 w-4" /> Atur posisi
            </a>
            <button type="button" data-cetak class="gov-btn">
                <x-icon name="print" class="h-4 w-4" /> Cetak uji
            </button>
        </div>
    </div>
    <p class="mt-3 border-t border-slate-100 pt-3 text-xs leading-relaxed text-slate-600">
        Cetak pada skala 100% (<em>Actual size</em>), form instansi 163 × 215 mm, area isian 145 × 195 mm.
        Kotak putus-putus = posisi isian yang dipakai aplikasi sekarang; angka <strong>x</strong>/<strong>y</strong>
        = jarak dari pojok kiri-atas kertas dalam mm. Seret teks isian langsung di atas kertas untuk
        menggesernya sendiri-sendiri (maks. ±40 mm), atau setel di
        <a href="{{ route('pengaturan.cetak.edit') }}" class="gov-link">Posisi Cetak</a>.
    </p>

    @if (session('ok'))
        <p class="kalibrasi-sukses" role="status">{{ session('ok') }}</p>
    @endif

    @php($bolehSimpan = auth()->user()->punyaRole('admin', 'super'))

    @if ($bolehSimpan)
        <form method="POST" action="{{ route('pengaturan.cetak.update') }}">
            @csrf
            @method('PUT')
            <input type="hidden" name="blanko_posisi_isian" data-kalibrasi-posisi
                   value="{{ $posisiIsian ? json_encode($posisiIsian) : '' }}">
    @endif
    <div class="kalibrasi-panel">
        <div class="kalibrasi-kolom">
            <p class="kalibrasi-judul">Pembanding form (dari scan / foto)</p>
            <div class="kalibrasi-baris">
                <input type="file" accept="image/*" class="kalibrasi-input" data-kalibrasi-berkas>
                <button type="button" class="gov-btn-outline" data-kalibrasi-hapus>Hapus gambar</button>
            </div>
            <label class="kalibrasi-opsi">Kepekatan
                <input type="range" min="10" max="100" step="5" value="55" data-kalibrasi-opasitas>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-opasitas>55%</span>
            </label>
            <label class="kalibrasi-opsi">Putar foto
                <input type="range" min="-10" max="10" step="0.1" value="0" data-kalibrasi-putar>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-putar>0°</span>
            </label>
            <label class="kalibrasi-opsi">Geser foto X
                <input type="range" min="-15" max="15" step="0.5" value="0" data-kalibrasi-foto-x>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-foto-x>0 mm</span>
            </label>
            <label class="kalibrasi-opsi">Geser foto Y
                <input type="range" min="-15" max="15" step="0.5" value="0" data-kalibrasi-foto-y>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-foto-y>0 mm</span>
            </label>
            <label class="kalibrasi-opsi">Skala foto
                <input type="range" min="100" max="140" step="1" value="100" data-kalibrasi-skala>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-skala>100%</span>
            </label>
            <div class="kalibrasi-baris" style="margin-top: 0.5rem">
                <button type="button" class="gov-btn-outline" data-kalibrasi-reset-foto>Reset foto</button>
            </div>
            <p class="kalibrasi-catatan">
                Gambar hanya menjadi latar di layar dan tidak ikut tercetak. Potong scan tepat di tepi
                kertas 163 × 215 mm, lalu putar atau geser sedikit bila foto miring agar sejajar dengan
                penggaris. Besarkan skala foto bila tepi kertas di foto terpotong bingkai atau
                meninggalkan celah putih. Pengaturan foto tersimpan di peramban ini.
            </p>
        </div>
        <div class="kalibrasi-kolom">
            <p class="kalibrasi-judul">Pratinjau hasil cetak</p>
            <label class="kalibrasi-opsi">Geser X
                <input type="range" name="blanko_geser_x" min="-10" max="10" step="0.01" value="{{ $geserX }}" data-kalibrasi-x>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-x>{{ $geserX }} mm</span>
            </label>
            <label class="kalibrasi-opsi">Geser Y
                <input type="range" name="blanko_geser_y" min="-10" max="10" step="0.01" value="{{ $geserY }}" data-kalibrasi-y>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-y>{{ $geserY }} mm</span>
            </label>
            <label class="kalibrasi-opsi">Jarak baris
                <input type="range" name="blanko_jarak_baris" min="4" max="20" step="0.01" value="{{ $jarakBaris }}" data-kalibrasi-baris>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-baris>{{ $jarakBaris }} mm</span>
            </label>
            <label class="kalibrasi-opsi">Ukuran teks
                <input type="range" name="blanko_ukuran_teks" min="7" max="16" step="0.5" value="{{ $ukuranTeks }}" data-kalibrasi-ukuran>
                <span class="kalibrasi-nilai" data-kalibrasi-nilai-ukuran>{{ $ukuranTeks }} pt</span>
            </label>
            <label class="kalibrasi-opsi">
                <input type="checkbox" data-kalibrasi-tanda checked> Tampilkan kotak penanda dan koordinat
            </label>
            <div class="kalibrasi-baris" style="margin-top: 0.5rem">
                <button type="button" class="gov-btn-outline" data-kalibrasi-reset>Reset geseran teks</button>
            </div>
            <p class="kalibrasi-catatan">
                Seret teks isian di atas kertas untuk menggesernya sendiri-sendiri; posisi tiap isian
                tersimpan saat Anda menekan Simpan posisi.
            </p>
        </div>
    </div>

    @if ($bolehSimpan)
        <div class="kalibrasi-simpan">
            <span class="kalibrasi-pesan">Nilai pratinjau belum tersimpan sampai Anda menekan Simpan.</span>
            <button type="submit" class="gov-btn"><x-icon name="check" class="h-4 w-4" /> Simpan posisi</button>
        </div>
        </form>
    @endif
</div>

<div class="kalibrasi-bungkus overflow-x-auto px-3">
    <div class="kalibrasi-kertas" data-kalibrasi-kertas
         data-dasar-kiri="{{ round($margin['kiri'] - $geserX, 2) }}"
         data-dasar-kanan="{{ round($margin['kanan'] + $geserX, 2) }}"
         data-dasar-atas="{{ round($margin['atas'] - $geserY, 2) }}"
         data-dasar-bawah="{{ round($margin['bawah'] + $geserY, 2) }}">
        <div class="kalibrasi-pembanding" data-kalibrasi-pembanding hidden>
            <div class="kalibrasi-pembanding-gambar" data-kalibrasi-pembanding-gambar></div>
        </div>
        <div class="kalibrasi-area" data-kalibrasi-area data-lebar-mm="145"
             data-kiri-mm="{{ $margin['kiri'] }}" data-atas-mm="{{ $margin['atas'] }}">
            {{-- Label sumbu tiap 20 mm; garis bantu tetap 10 mm. --}}
            @for ($x = 0; $x <= 140; $x += 20)
                <span class="kalibrasi-tick kalibrasi-tick-x" style="left: {{ $x }}mm">{{ $x }}</span>
            @endfor
            @for ($y = 0; $y <= 190; $y += 20)
                <span class="kalibrasi-tick kalibrasi-tick-y" style="top: {{ $y }}mm">{{ $y }}</span>
            @endfor

            {{-- Penanda sudut area cetak: sudut miring/berputar saat cetak langsung terlihat. --}}
            <span class="kalibrasi-sudut" style="left: 0; top: 0"></span>
            <span class="kalibrasi-sudut" style="left: 141mm; top: 0"></span>
            <span class="kalibrasi-sudut" style="left: 0; top: 191mm"></span>
            <span class="kalibrasi-sudut" style="left: 141mm; top: 191mm"></span>

            @if ($contoh)
                <div class="kalibrasi-kartu">
                    @include('disposisi._kartu', ['d' => $contoh, 'instansi' => $instansi, 'logo' => null, 'blanko' => true])
                </div>
            @endif

            <div class="kalibrasi-penanda" data-kalibrasi-penanda></div>
        </div>
    </div>
</div>

@if (! $contoh)
    <p class="mt-3 text-center text-xs text-slate-500">
        Belum ada kartu register untuk dipakai sebagai contoh isian; penggaris tetap bisa dicetak.
    </p>
@endif

{{-- CSP hanya mengizinkan script dari origin sendiri, jadi handler cetak dan
     penanda koordinat dipasang dari berkas, bukan onclick sebaris. --}}
<script src="{{ asset('js/kalibrasi.js') }}" defer></script>
<script src="{{ asset('js/cetak.js') }}" defer></script>
</body>
</html>
