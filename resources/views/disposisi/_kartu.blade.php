@php
    /** @var \App\Models\Disposisi $d */
    $blanko = $blanko ?? false;
    // Mode blanko mengikuti jarak baris form instansi; kartu lengkap tetap 7 mm.
    $jarakBaris = $blanko ? $instansi->blankoJarakBaris() : 7.0;
    $garisBaris = number_format($jarakBaris - 0.6, 2, '.', '');
    $ukuranTeks = $blanko ? $instansi->blankoUkuranTeks() : 10.0;
    // Geseran bebas per isian (mm) hanya untuk mode blanko.
    $posisiIsian = $blanko ? $instansi->blankoPosisiIsian() : [];
    $gayaIsian = function (string $kunci) use ($posisiIsian): string {
        $p = $posisiIsian[$kunci] ?? null;

        return $p
            ? 'position:relative;left:' . number_format($p['x'], 2, '.', '') . 'mm;top:' . number_format($p['y'], 2, '.', '') . 'mm;'
            : '';
    };
@endphp

<style>
    .kd-sheet { width: 100%; font-family: "Times New Roman", Times, serif; font-size: 10.5pt; color: #000; }

    /* Kop instansi: lambang di kiri, nama daerah lalu judul kartu di tengah */
    .kd-kop { width: 100%; border-collapse: collapse; }
    .kd-kop td { vertical-align: middle; }
    .kd-kop-logo { width: 17mm; }
    .kd-kop-logo img { width: 13mm; height: auto; }
    .kd-kop-spacer { width: 8mm; }
    .kd-kop-teks { text-align: center; }
    .kd-kop-nama { font-size: 16pt; font-weight: bold; line-height: 1.05; }
    .kd-kop-judul { font-size: 12.5pt; font-weight: bold; line-height: 1.1; margin-top: .8mm; }

    /* Garis ganda dari dua garis 1px berjarak tetap agar sama di peramban dan dompdf. */
    .kd-garis-ganda { border-top: 1px solid #000; margin-top: 1.6mm; }
    .kd-garis-ganda > div { height: .7mm; border-bottom: 1px solid #000; }

    /* Baris INDEX | TANGGAL PENYELESAIAN, dipisah garis tegak */
    .kd-atas { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .kd-atas > tbody > tr > td { width: 50%; vertical-align: top; padding: 1.4mm 2mm 1.2mm; border-bottom: 1px solid #000; }
    .kd-atas > tbody > tr > td.kd-atas-kiri { border-right: 1px solid #000; }

    /* Label + titik dua + isi bergaris titik-titik */
    .kd-baris { width: 100%; border-collapse: collapse; }
    .kd-baris td { padding: 0; vertical-align: bottom; }
    .kd-baris td.kd-lbl { width: 64pt; white-space: nowrap; }
    .kd-baris td.kd-titik-dua { width: 1%; white-space: nowrap; padding: 0 1.6mm; }

    .kd-lbl { font-size: 10pt; line-height: 5.8mm; }
    .kd-titik-dua { font-size: 10pt; line-height: 5.8mm; }
    .kd-val { width: 100%; font-size: 10pt; line-height: 5.8mm; border-bottom: 1px dotted #000; word-wrap: break-word; }
    .kd-garis-kosong { height: 5.8mm; border-bottom: 1px dotted #000; margin-top: 1.4mm; }
    .kd-tanggal { margin-top: 1.4mm; }

    /* Empat baris data surat */
    .kd-data { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .kd-data td { padding: .3mm 0; vertical-align: bottom; }
    .kd-data td.kd-lbl-col { width: 15%; font-size: 10pt; line-height: 6.4mm; }
    .kd-data td.kd-titik-col { width: 3%; font-size: 10pt; line-height: 6.4mm; }
    .kd-data td.kd-val-col { width: 82%; font-size: 10pt; line-height: 6.4mm; border-bottom: 1px dotted #000; word-wrap: break-word; }

    /* Dua kolom: instruksi dan tujuan disposisi */
    .kd-dua { width: 100%; border-collapse: collapse; table-layout: fixed; border-bottom: 1px solid #000; }
    .kd-dua > tbody > tr > td { padding: 1.6mm; vertical-align: top; height: 64mm; }
    .kd-dua > tbody > tr > td.kd-kiri { width: 62.5%; border-right: 1px solid #000; }
    .kd-dua > tbody > tr > td.kd-kanan { width: 37.5%; }

    .kd-instruksi { font-size: 10pt; line-height: 1.3; margin-top: 1.2mm; white-space: pre-line; overflow-wrap: break-word; }

    .kd-tujuan { width: 100%; border-collapse: collapse; margin-top: 1.4mm; }
    .kd-tujuan td { border: 0; padding: 0 0 .2mm 0; vertical-align: top; }
    .kd-tujuan td.kd-kotak-cell { width: 5mm; padding-top: .6mm; }
    .kd-kotak { display: inline-block; width: 3mm; height: 3mm; border: 1px solid #000; }
    .kd-unit { font-size: 10pt; line-height: 1.3; }

    .kd-catatan { font-size: 7.5pt; font-style: italic; margin-top: 1.2mm; }

    .kd-halaman { page-break-after: always; }
    .kd-halaman-terakhir { page-break-after: auto; }

    /*
     * Mode blanko: lembar form sudah tercetak di instansi, jadi kop, label, kotak,
     * dan garis tidak ikut tercetak. Semuanya disembunyikan (bukan dihapus) supaya
     * ruangnya tetap dan posisi isian sama persis dengan kartu lengkap.
     */
    .kd-overlay .kd-kop-logo img,
    .kd-overlay .kd-kop-nama,
    .kd-overlay .kd-kop-judul,
    .kd-overlay .kd-lbl,
    .kd-overlay .kd-titik-dua,
    .kd-overlay .kd-titik-col,
    .kd-overlay .kd-catatan,
    .kd-overlay .kd-kotak,
    .kd-overlay .kd-garis-ganda,
    .kd-overlay .kd-garis-kosong,
    /*
     * Keterangan di samping isian (Dari, Perihal, Tgl. Surat, No. Surat, dan
     * titik dua) sudah tercetak pada form instansi, jadi tidak ikut dicetak.
     * Isiannya sendiri tetap tercetak. Kolomnya tetap memakan ruang (visibility,
     * bukan display) supaya posisi isian sama persis dengan kartu lengkap.
     */
    .kd-overlay .kd-data td.kd-lbl-col,
    .kd-overlay .kd-data td.kd-titik-col { visibility: hidden; }

    @if ($blanko)
        /*
         * Jarak antar baris isian bisa berbeda dari kartu lengkap karena form
         * instansi tiap tempat tidak sama. Nilai dari Pengaturan Instansi; tinggi
         * baris = line-height + padding 0,3 mm atas-bawah (default 7 mm -> 6,4 mm).
         */
        .kd-overlay .kd-data td.kd-val-col { line-height: {{ $garisBaris }}mm; }

        /* Ukuran teks isian bisa dibesarkan agar pas dengan garis form instansi. */
        .kd-overlay .kd-val,
        .kd-overlay .kd-data td.kd-val-col,
        .kd-overlay .kd-instruksi,
        .kd-overlay .kd-unit { font-size: {{ number_format($ukuranTeks, 2, '.', '') }}pt; }
    @endif

    /* Warna garis dibuat transparan agar tebal garisnya tetap dan tata letak tidak bergeser. */
    .kd-overlay .kd-atas > tbody > tr > td,
    .kd-overlay .kd-atas > tbody > tr > td.kd-atas-kiri,
    .kd-overlay .kd-baris td.kd-val,
    .kd-overlay .kd-data td.kd-val-col,
    .kd-overlay .kd-dua,
    .kd-overlay .kd-dua > tbody > tr > td.kd-kiri { border-color: transparent; }
</style>

<div class="kd-sheet{{ $blanko ? ' kd-overlay' : '' }}">
    <table class="kd-kop">
        <tr>
            <td class="kd-kop-logo">
                @if (! empty($logo))
                    <img src="{{ $logo }}" alt="Lambang {{ $instansi->nama }}">
                @endif
            </td>
            <td class="kd-kop-teks">
                <div class="kd-kop-nama">{{ $instansi->namaKop() }}</div>
                <div class="kd-kop-judul">KARTU REGISTER</div>
            </td>
            <td class="kd-kop-spacer"></td>
        </tr>
    </table>

    <div class="kd-garis-ganda"><div></div></div>

    <table class="kd-atas">
        <tr>
            <td class="kd-atas-kiri">
                <table class="kd-baris">
                    <tr>
                        <td class="kd-lbl">INDEX</td>
                        <td class="kd-titik-dua">:</td>
                        <td class="kd-val" data-ukur="INDEX" data-isian="index" @if ($g = $gayaIsian('index')) style="{{ $g }}" @endif>{{ $d->indeks }}</td>
                    </tr>
                </table>
                <div class="kd-garis-kosong"></div>
            </td>
            <td>
                <div class="kd-lbl">TANGGAL PENYELESAIAN</div>
                <div class="kd-val kd-tanggal" data-ukur="Tanggal Penyelesaian" data-isian="tanggal" @if ($g = $gayaIsian('tanggal')) style="{{ $g }}" @endif>{{ $d->tgl_penyelesaian?->translatedFormat('d F Y') }}</div>
            </td>
        </tr>
    </table>

    <table class="kd-data">
        <tr>
            <td class="kd-lbl-col">Dari</td>
            <td class="kd-titik-col">:</td>
            <td class="kd-val-col" data-ukur="Dari" data-isian="dari" @if ($g = $gayaIsian('dari')) style="{{ $g }}" @endif>{{ $d->asal() }}</td>
        </tr>
        <tr>
            <td class="kd-lbl-col">Perihal</td>
            <td class="kd-titik-col">:</td>
            <td class="kd-val-col" data-ukur="Perihal" data-isian="perihal" @if ($g = $gayaIsian('perihal')) style="{{ $g }}" @endif>{{ $d->perihal() }}</td>
        </tr>
        <tr>
            <td class="kd-lbl-col"></td>
            <td class="kd-titik-col"></td>
            <td class="kd-val-col">&nbsp;</td>
        </tr>
        <tr>
            <td class="kd-lbl-col">Tgl. Surat</td>
            <td class="kd-titik-col">:</td>
            <td class="kd-val-col" data-ukur="Tgl. Surat" data-isian="tgl_surat" @if ($g = $gayaIsian('tgl_surat')) style="{{ $g }}" @endif>{{ $d->tanggalSurat()?->translatedFormat('d F Y') }}</td>
        </tr>
        <tr>
            <td class="kd-lbl-col">No. Surat</td>
            <td class="kd-titik-col">:</td>
            <td class="kd-val-col" data-ukur="No. Surat" data-isian="no_surat" @if ($g = $gayaIsian('no_surat')) style="{{ $g }}" @endif>{{ $d->nomorSuratAsli() }}</td>
        </tr>
    </table>

    <div class="kd-garis-ganda"><div></div></div>

    <table class="kd-dua">
        <tr>
            <td class="kd-kiri">
                <div class="kd-lbl">INSTRUKSI / INFORMASI *)</div>
                <div class="kd-instruksi" data-ukur="Instruksi" data-isian="instruksi" @if ($g = $gayaIsian('instruksi')) style="{{ $g }}" @endif>{{ $d->instruksi }}</div>
            </td>
            <td class="kd-kanan">
                <div class="kd-lbl">DITERUSKAN KEPADA:</div>
                <table class="kd-tujuan" data-ukur="Diteruskan kepada" data-isian="diteruskan" @if ($g = $gayaIsian('diteruskan')) style="{{ $g }}" @endif>
                    @forelse ($d->tujuan as $t)
                        <tr>
                            <td class="kd-kotak-cell"><span class="kd-kotak"></span></td>
                            <td>
                                <div class="kd-unit">{{ $t->unit?->nama ?? '-' }}</div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="kd-unit">—</td></tr>
                    @endforelse
                </table>
            </td>
        </tr>
    </table>

    <div class="kd-catatan">*) Coret yang tidak perlu.</div>
</div>
