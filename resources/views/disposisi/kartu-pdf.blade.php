<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu Register — {{ $instansi->nama }}</title>
    @php
        $margin = $instansi->marginKartu($blanko ?? false);
        $kertas = $instansi->ukuranKertas($blanko ?? false);
    @endphp
    <style>
        /* Setengah folio: kartu lengkap 165 × 215 mm; mode blanko memakai kertas
           form instansi 163 × 215 mm dan menggeser margin agar isian pas di form;
           area cetak tetap 145 × 195 mm. */
        @page { size: {{ $kertas['lebar'] }}mm {{ $kertas['tinggi'] }}mm; margin: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm; }
        body { margin: 0; font-family: "Times New Roman", Times, serif; color: #000; }
    </style>
</head>
<body>
@foreach ($items as $d)
    <div class="{{ $loop->last ? 'kd-halaman-terakhir' : 'kd-halaman' }}">
        @include('disposisi._kartu', ['d' => $d, 'instansi' => $instansi, 'logo' => $logo, 'blanko' => $blanko ?? false])
    </div>
@endforeach
</body>
</html>
