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
    @endphp
    <style>
        /* Sama seperti mode blanko: kertas form instansi 163 × 215 mm, area isian
           145 × 195 mm. Penggaris memakai titik 0,0 = pojok kiri-atas area isian,
           jadi selisih ke kotak isian pada form instansi terbaca langsung dalam mm. */
        @page { size: {{ $kertas['lebar'] }}mm {{ $kertas['tinggi'] }}mm; margin: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm; }

        .kalibrasi-kertas {
            box-sizing: border-box;
            width: {{ $kertas['lebar'] }}mm;
            height: 215mm;
            margin: 0 auto;
            padding: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm;
            background: #fff;
            border: 1px dashed #94a3b8;
        }

        .kalibrasi-area {
            position: relative;
            width: 145mm;
            height: 195mm;
            outline: 1px solid #94a3b8;
            overflow: hidden;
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
            body { background: #fff !important; padding: 0 !important; }
            .toolbar-kalibrasi { display: none !important; }
            .kalibrasi-kertas { width: auto; height: auto; margin: 0; padding: 0; border: 0; }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-100 py-6">

<div class="toolbar-kalibrasi mx-auto mb-4 w-full max-w-[163mm] border border-slate-200 bg-white px-4 py-3">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">Uji Kalibrasi Isian · Blanko ½ Folio</p>
            <p class="mt-0.5 text-xs text-slate-600">
                Geseran saat ini: X {{ $geserX }} mm · Y {{ $geserY }} mm · Jarak baris {{ $jarakBaris }} mm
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
        = jarak dari pojok kiri-atas kertas dalam mm. Ukur selisih kotak ke garis form, lalu setel di
        <a href="{{ route('pengaturan.cetak.edit') }}" class="gov-link">Posisi Cetak</a>.
    </p>
</div>

<div class="overflow-x-auto px-3">
    <div class="kalibrasi-kertas">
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
