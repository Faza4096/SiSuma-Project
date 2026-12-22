<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kartu Register {{ $d->nomorSurat() }} — SiSuma</title>
    <link rel="icon" type="image/png" href="{{ asset('img/favicon-lambang.png') }}">
    @vite(['resources/css/app.css'])
    @php
        $instansi = \App\Models\PengaturanInstansi::current();
        $logo = $instansi->logoDataUri();
        $blanko = request()->boolean('blanko');
        $margin = $instansi->marginKartu($blanko);
        $kertas = $instansi->ukuranKertas($blanko);
    @endphp
    <style>
        /* Setengah folio: kartu lengkap 165 × 215 mm; mode blanko memakai kertas
           form instansi 163 × 215 mm dan menggeser margin agar isian pas di form;
           area cetak tetap 145 × 195 mm. */
        /* Margin @page selalu 0: posisi isian diatur padding pembungkus, jadi
           tidak bergantung pada pilihan margin di dialog cetak peramban. */
        @page { size: {{ $kertas['lebar'] }}mm {{ $kertas['tinggi'] }}mm; margin: 0; }

        .kartu-kertas {
            box-sizing: border-box;
            width: {{ $kertas['lebar'] }}mm;
            max-width: 100%;
            margin: 0 auto;
            padding: 10mm;
            background: #fff;
            border: 1px solid #d7dee7;
        }

        /* Mode blanko di layar: bingkai putus-putus menandai batas kertas cetak dan
           padding mengikuti margin cetak, jadi pratinjau sama dengan hasil cetak. */
        .kartu-kertas.kartu-blanko {
            border-style: dashed;
            padding: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm;
        }

        /* Awalan .kartu-kertas dipakai agar aturan ini menang atas gaya kartu yang
           ikut ter-render setelah blok <style> di kepala halaman. */
        @media screen and (max-width: 760px) {
            .kartu-kertas { padding: 6mm 5mm; }
            .kartu-kertas .kd-kop-logo { width: 16mm; }
            .kartu-kertas .kd-kop-logo img { width: 14mm; }
            .kartu-kertas .kd-kop-nama { font-size: 12.5pt; }
            .kartu-kertas .kd-data > tbody > tr > td.kd-lbl-col { width: 19mm; font-size: 9pt; }
            .kartu-kertas .kd-dua > tbody > tr > td { height: auto; }
        }

        /* Di layar HP kedua kolom ditumpuk agar tetap terbaca tanpa menggeser ke samping. */
        @media screen and (max-width: 520px) {
            .kartu-kertas .kd-atas > tbody > tr > td { display: block; width: 100%; }
            .kartu-kertas .kd-atas > tbody > tr > td.kd-atas-kiri { border-right: 0; }
            .kartu-kertas .kd-dua > tbody > tr > td.kd-kiri,
            .kartu-kertas .kd-dua > tbody > tr > td.kd-kanan {
                display: block;
                width: 100%;
                height: auto;
                border-right: 0;
                border-bottom: 0;
            }
            .kartu-kertas .kd-dua > tbody > tr > td.kd-kiri {
                border-bottom: 1px solid #000;
                min-height: 30mm;
            }
            .kartu-kertas .kd-dua > tbody > tr > td.kd-kanan { min-height: 20mm; }
        }

        @media print {
            html, body { margin: 0 !important; padding: 0 !important; background: #fff !important; }

            /* Toolbar dan catatan mode blanko hanya untuk layar; bila ikut tercetak,
               isian terdorong ke bawah dan bagian bawah kartu terpotong. */
            .toolbar-kartu, .kartu-info { display: none !important; }

            /* Pembungkus tetap seukuran kertas dan padding-nya sama dengan margin
               cetak, sehingga posisi isian di kertas sama dengan pratinjau layar,
               termasuk saat dialog cetak memakai margin sendiri. */
            .kartu-kertas,
            .kartu-kertas.kartu-blanko {
                width: {{ $kertas['lebar'] }}mm;
                max-width: none;
                margin: 0;
                padding: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm;
                border: 0;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-slate-100 py-6">
<div class="toolbar-kartu mx-auto mb-4 flex w-full flex-wrap items-center justify-between gap-3 border border-slate-200 bg-white px-4 py-3" style="max-width: {{ $kertas['lebar'] }}mm">
    <div class="min-w-0">
        <p class="text-[10px] font-bold uppercase tracking-[0.16em] text-slate-500">
            {{ $blanko ? 'Isian Kartu Register · Blanko ½ Folio' : 'Kartu Register · ½ Folio' }}
        </p>
        <p class="truncate font-mono text-sm font-semibold text-gov-900">{{ $d->nomorSurat() }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
        <a href="{{ $d->tautanSurat() }}" class="gov-btn-outline">
            <x-icon name="arrow-left" class="h-4 w-4" /> Kembali
        </a>
        @if ($blanko)
            <a href="{{ route('register.kartu', $d) }}" class="gov-btn-outline">
                <x-icon name="print" class="h-4 w-4" /> Kartu Lengkap
            </a>
            <a href="{{ route('register.pdf', ['disposisi' => $d, 'blanko' => 1]) }}" class="gov-btn-outline">
                <x-icon name="download" class="h-4 w-4" /> Unduh Isian
            </a>
        @else
            <a href="{{ route('register.kartu', ['disposisi' => $d, 'blanko' => 1]) }}" class="gov-btn-outline">
                <x-icon name="print" class="h-4 w-4" /> Cetak Isian
            </a>
            <a href="{{ route('register.pdf', $d) }}" class="gov-btn-outline">
                <x-icon name="download" class="h-4 w-4" /> Unduh PDF
            </a>
        @endif
        <button type="button" data-cetak class="gov-btn">
            <x-icon name="print" class="h-4 w-4" /> Cetak
        </button>
    </div>
</div>

@if ($blanko)
    <p class="kartu-info mx-auto mb-3 w-full text-xs leading-relaxed text-slate-600" style="max-width: {{ $kertas['lebar'] }}mm">
        Mode blanko: kop, label, kotak, dan garis tidak ikut tercetak. Masukkan kertas form
        register yang sudah tercetak di instansi ke printer; hanya isian di bawah ini yang tercetak,
        pada posisi yang sama dengan form. Geseran saat ini: X {{ $instansi->blankoGeserX() }} mm,
        Y {{ $instansi->blankoGeserY() }} mm — atur di
        <a href="{{ route('pengaturan.edit') }}" class="gov-link">Pengaturan Instansi</a>.
    </p>
@endif

<div class="kartu-kertas{{ $blanko ? ' kartu-blanko' : '' }}">
    @include('disposisi._kartu', ['d' => $d, 'instansi' => $instansi, 'logo' => $logo, 'blanko' => $blanko])
</div>

{{-- Handler cetak dipasang dari berkas sendiri: CSP halaman ini hanya
     mengizinkan script dari origin sendiri, jadi onclick sebaris diblokir. --}}
<script src="{{ asset('js/cetak.js') }}" defer></script>
</body>
</html>
