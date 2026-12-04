<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Berita Acara Pemusnahan Arsip — {{ $usul->berita_acara_nomor }}</title>
    <style>
        @page { size: A4 portrait; margin: 15mm 18mm; }
        * { box-sizing: border-box; }
        body { font-family: "Times New Roman", Times, serif; font-size: 11pt; color: #000; margin: 0; }
        p { margin: 0 0 2.5mm; line-height: 1.55; text-align: justify; }
        .judul { text-align: center; font-weight: bold; font-size: 13pt; text-decoration: underline; margin: 0 0 1mm; }
        .nomor { text-align: center; font-size: 10.5pt; margin: 0 0 6mm; }
        table.data { width: 100%; border-collapse: collapse; margin: 3mm 0 4mm; }
        table.data th, table.data td { border: 1px solid #333; padding: 1.5mm 2mm; font-size: 9.5pt; vertical-align: top; text-align: left; }
        table.data thead { display: table-header-group; }
        table.data th { background: #eee; font-weight: bold; text-align: center; }
        table.data tr { page-break-inside: avoid; }
        table.ttd { width: 100%; margin-top: 10mm; page-break-inside: avoid; }
        table.ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 10.5pt; }
        .ruang { height: 20mm; }
        .garis { border-top: 1px solid #000; padding-top: 1mm; display: inline-block; min-width: 58mm; }
        .kecil { font-size: 9pt; }
        .toolbar { margin: 0 0 5mm; display: flex; gap: 3mm; }
        .toolbar a, .toolbar button { font-family: Arial, sans-serif; font-size: 9pt; padding: 2mm 4mm; border: 1px solid #0b2036; background: #0b2036; color: #fff; border-radius: 1.5mm; text-decoration: none; cursor: pointer; }
        .toolbar a.secondary { background: #fff; color: #0b2036; }
        @media print { .toolbar { display: none; } }
    </style>
</head>
<body>
@if (! $pdf)
    <div class="toolbar">
        <button type="button" data-cetak>Cetak / Simpan sebagai PDF</button>
        <script src="{{ asset('js/cetak.js') }}" defer></script>
        <a class="secondary" href="{{ route('retensi.berita-acara.pdf', $usul) }}">Unduh PDF</a>
        <a class="secondary" href="{{ route('retensi.show', $usul) }}">Kembali ke Usul</a>
    </div>
@endif

@include('partials.kop-surat')

@php $sudahDimusnahkan = $usul->sudahDimusnahkan(); @endphp

<p class="judul">{{ $sudahDimusnahkan ? 'BERITA ACARA PEMUSNAHAN ARSIP' : 'BERITA ACARA RENCANA PEMUSNAHAN ARSIP' }}</p>
<p class="nomor">Nomor: {{ $usul->berita_acara_nomor }}</p>

@if ($sudahDimusnahkan)
    <p>
        Pemusnahan arsip yang masa retensinya telah berakhir sesuai Jadwal Retensi Arsip yang berlaku
        dilaksanakan pada tanggal {{ $usul->dimusnahkan_pada?->translatedFormat('d F Y') }} oleh
        {{ $usul->pemusnah?->name ?? '................................' }}, bertempat di
        {{ $identitas->namaUnit() }}, {{ $identitas->namaKop() }}, berdasarkan usul musnah
        {{ $usul->nomor }} tanggal {{ $usul->tanggal?->translatedFormat('d F Y') }}.
    </p>

    <p>
        Dokumen ini dicetak ulang dengan nomor <strong>{{ $usul->berita_acara_nomor }}</strong> yang sama
        setelah pelaksanaan pemusnahan dicatat; bukan dokumen bernomor baru.
    </p>
@else
    <p>
        Pada hari ini, {{ $usul->tanggal?->translatedFormat('l') }}, tanggal
        {{ $usul->tanggal?->translatedFormat('d F Y') }}, bertempat di {{ $identitas->namaUnit() }},
        {{ $identitas->namaKop() }}, disusun rencana pemusnahan arsip yang masa retensinya telah berakhir
        sesuai Jadwal Retensi Arsip yang berlaku.
    </p>

    <p>
        <strong>Pemusnahan arsip belum dilaksanakan.</strong> Pelaksanaannya dicatat setelah tanggal dan
        petugas pemusnahan diisi; dokumen lalu dicetak ulang dengan nomor
        <strong>{{ $usul->berita_acara_nomor }}</strong> yang sama (bukan dokumen bernomor baru).
    </p>
@endif

<p>{{ $sudahDimusnahkan ? 'Arsip yang telah dimusnahkan adalah sebagai berikut:' : 'Arsip yang akan dimusnahkan adalah sebagai berikut:' }}</p>

<table class="data">
    <thead>
        <tr>
            <th style="width: 8mm">No</th>
            <th style="width: 33mm">No. Agenda</th>
            <th style="width: 40mm">No. Surat</th>
            <th>Perihal</th>
            <th style="width: 26mm">Retensi</th>
            <th style="width: 22mm">Berakhir</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($usul->item as $i => $item)
            <tr>
                <td style="text-align: center">{{ $i + 1 }}</td>
                <td>{{ $item->no_agenda }}</td>
                <td>{{ $item->no_surat }}</td>
                <td>{{ $item->perihal }}</td>
                <td>{{ $item->retensiLabel() }}</td>
                <td>{{ $item->retensi_sampai?->format('d/m/Y') ?? '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="text-align: center">Tidak ada arsip pada usul ini.</td></tr>
        @endforelse
    </tbody>
</table>

<p>
    Jumlah arsip yang {{ $sudahDimusnahkan ? 'telah dimusnahkan' : 'akan dimusnahkan' }} sebanyak
    <strong>{{ $usul->item->count() }} berkas</strong>.
    Pemusnahan {{ $sudahDimusnahkan ? 'dilakukan' : 'akan dilakukan' }} dengan cara mencacah atau
    menghancurkan berkas sehingga isinya tidak dapat dibaca atau direkonstruksi kembali, dan tidak
    meninggalkan salinan dalam bentuk apa pun.
</p>

@if ($usul->keterangan)
    <p><strong>Keterangan:</strong> {{ $usul->keterangan }}</p>
@endif

<p>
    {{ $sudahDimusnahkan
        ? 'Berita acara ini dibuat dengan sebenarnya untuk dipergunakan sebagaimana mestinya.'
        : 'Berita acara rencana ini dibuat sebagai dasar pelaksanaan pemusnahan arsip.' }}
</p>

<table class="ttd">
    <tr>
        <td>
            Yang membuat usul,
            <div class="ruang"></div>
            <span class="garis">{{ $usul->pembuat?->name ?? '................................' }}</span>
            <div class="kecil">NIP {{ $usul->pembuat?->nip ?: '-' }}</div>
        </td>
        <td>
            {{ $identitas->pejabat_jabatan ?: 'Pejabat Berwenang' }},
            <div class="ruang"></div>
            <span class="garis">{{ $identitas->pejabat_nama ?: '................................' }}</span>
            <div class="kecil">NIP ................................</div>
        </td>
    </tr>
</table>
</body>
</html>
