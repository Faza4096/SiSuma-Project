<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu Register — {{ $instansi->nama }}</title>
    @php
        $margin = $instansi->marginKartu($blanko ?? false);
    @endphp
    <style>
        /* Setengah folio: 16,5 cm × 21,5 cm. Mode blanko menggeser margin agar
           isian pas di form instansi; area cetak tetap 145 × 195 mm. */
        @page { size: 165mm 215mm; margin: {{ $margin['atas'] }}mm {{ $margin['kanan'] }}mm {{ $margin['bawah'] }}mm {{ $margin['kiri'] }}mm; }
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
