<?php

namespace App\Services;

use Illuminate\Http\Response;

/**
 * Pembuat berkas Excel (.xlsx) tanpa pustaka tambahan.
 *
 * Ekstensi zip PHP tidak selalu terpasang, jadi arsip xlsx disusun langsung
 * (deflate bila zlib tersedia, selain itu disimpan apa adanya). Tabel laporan
 * diberi desain: judul, keterangan filter, kepala tabel berwarna, garis sel,
 * lebar kolom, baris belang, panel beku, dan filter otomatis.
 */
class ExcelService
{
    private const JENIS = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /**
     * @param  array<int, string>  $meta  Baris keterangan di bawah judul.
     * @param  array<int, array{label: string, lebar?: float, rata?: string}>  $kolom
     * @param  array<int, array<int, mixed>>  $baris
     */
    public static function unduh(
        string $namaBerkas,
        string $judul,
        array $meta,
        array $kolom,
        array $baris,
        string $namaSheet = 'Laporan',
    ): Response {
        $isi = self::susun($judul, $meta, $kolom, $baris, $namaSheet);

        return response($isi, 200, [
            'Content-Type' => self::JENIS,
            'Content-Disposition' => 'attachment; filename="'.$namaBerkas.'"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private static function susun(string $judul, array $meta, array $kolom, array $baris, string $namaSheet): string
    {
        $kolom = array_values($kolom);
        $jumlahKolom = max(1, count($kolom));
        $terakhir = self::huruf($jumlahKolom);

        $meta = array_values(array_filter(
            array_map(fn ($m) => self::teks((string) $m), $meta),
            fn (string $m) => $m !== '',
        ));

        // Baris 1 judul, baris 2.. keterangan, lalu kepala tabel.
        $barisHeader = count($meta) + 2;
        $barisAwal = $barisHeader + 1;

        $rows = ['<row r="1" ht="26" customHeight="1">'.self::sel('A1', $judul, 1).'</row>'];

        foreach ($meta as $i => $teks) {
            $r = $i + 2;
            $rows[] = '<row r="'.$r.'" ht="15" customHeight="1">'.self::sel('A'.$r, $teks, 2).'</row>';
        }

        $sel = '';
        foreach ($kolom as $i => $k) {
            $sel .= self::sel(self::huruf($i + 1).$barisHeader, $k['label'] ?? '', 3);
        }
        $rows[] = '<row r="'.$barisHeader.'" ht="32" customHeight="1">'.$sel.'</row>';

        $n = $barisAwal;
        foreach ($baris as $satuBaris) {
            $sel = '';
            $zebra = ($n - $barisAwal) % 2 === 1;

            foreach ($kolom as $i => $k) {
                $rata = $k['rata'] ?? 'kiri';
                $gaya = $rata === 'tengah' ? ($zebra ? 7 : 5) : ($zebra ? 6 : 4);
                $sel .= self::sel(self::huruf($i + 1).$n, $satuBaris[$i] ?? '', $gaya);
            }

            $rows[] = '<row r="'.$n.'">'.$sel.'</row>';
            $n++;
        }

        // Merge satu sel tidak bermakna bagi Excel, jadi hanya digabung bila kolomnya lebih dari satu.
        $merges = [];
        $gabung = function (int $baris) use (&$merges, $jumlahKolom, $terakhir): void {
            if ($jumlahKolom > 1) {
                $merges[] = 'A'.$baris.':'.$terakhir.$baris;
            }
        };

        $gabung(1);
        foreach (array_keys($meta) as $i) {
            $gabung($i + 2);
        }

        if ($baris === []) {
            $gabung($barisAwal);
            $rows[] = '<row r="'.$barisAwal.'" ht="24" customHeight="1">'
                .self::sel('A'.$barisAwal, 'Tidak ada data pada filter tersebut.', 4)
                .'</row>';
        }

        $barisTerakhir = max($n - 1, $barisAwal);

        $cols = '';
        foreach ($kolom as $i => $k) {
            $cols .= '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'
                .(float) ($k['lebar'] ?? 18).'" customWidth="1"/>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetPr><pageSetUpPr fitToPage="1"/></sheetPr>'
            .'<dimension ref="A1:'.$terakhir.$barisTerakhir.'"/>'
            .'<sheetViews><sheetView tabSelected="1" workbookViewId="0">'
            .'<pane ySplit="'.$barisHeader.'" topLeftCell="A'.$barisAwal.'" activePane="bottomLeft" state="frozen"/>'
            .'<selection pane="bottomLeft" activeCell="A'.$barisAwal.'" sqref="A'.$barisAwal.'"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="15"/>'
            .'<cols>'.$cols.'</cols>'
            .'<sheetData>'.implode('', $rows).'</sheetData>'
            // Urutan elemen mengikuti skema CT_Worksheet: autoFilter sebelum mergeCells.
            .'<autoFilter ref="A'.$barisHeader.':'.$terakhir.$barisTerakhir.'"/>'
            .($merges === [] ? '' : '<mergeCells count="'.count($merges).'">'
                .implode('', array_map(fn (string $m) => '<mergeCell ref="'.$m.'"/>', $merges))
                .'</mergeCells>')
            .'<pageMargins left="0.35" right="0.35" top="0.55" bottom="0.55" header="0.3" footer="0.3"/>'
            .'<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
            .'</worksheet>';

        return self::zip([
            '[Content_Types].xml' => self::contentTypes(),
            '_rels/.rels' => self::rootRels(),
            'docProps/core.xml' => self::coreProps($judul),
            'docProps/app.xml' => self::appProps(),
            'xl/workbook.xml' => self::workbook(self::namaSheet($namaSheet)),
            'xl/_rels/workbook.xml.rels' => self::workbookRels(),
            'xl/styles.xml' => self::styles(),
            'xl/worksheets/sheet1.xml' => $sheet,
        ]);
    }

    /** Satu sel: angka ditulis sebagai nilai, teks sebagai inline string. */
    private static function sel(string $ref, mixed $nilai, int $gaya): string
    {
        if (is_int($nilai) || is_float($nilai)) {
            return '<c r="'.$ref.'" s="'.$gaya.'"><v>'.$nilai.'</v></c>';
        }

        $teks = self::teks((string) $nilai);

        return $teks === ''
            ? '<c r="'.$ref.'" s="'.$gaya.'"/>'
            : '<c r="'.$ref.'" s="'.$gaya.'" t="inlineStr"><is><t xml:space="preserve">'.$teks.'</t></is></c>';
    }

    private static function teks(string $nilai): string
    {
        $nilai = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $nilai) ?? '';
        $nilai = mb_substr($nilai, 0, 32000);

        return htmlspecialchars($nilai, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Nomor kolom → huruf (1 → A, 27 → AA). */
    private static function huruf(int $nomor): string
    {
        $huruf = '';

        while ($nomor > 0) {
            $nomor--;
            $huruf = chr(65 + $nomor % 26).$huruf;
            $nomor = intdiv($nomor, 26);
        }

        return $huruf;
    }

    private static function namaSheet(string $nama): string
    {
        $nama = trim(preg_replace('/[\\\\\/\?\*\[\]:]+/u', ' ', $nama) ?? '');
        $nama = mb_substr($nama, 0, 31);

        return $nama !== '' ? $nama : 'Laporan';
    }

    private static function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private static function rootRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private static function workbook(string $namaSheet): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.self::teks($namaSheet).'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    private static function workbookRels(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private static function coreProps(string $judul): string
    {
        $waktu = gmdate('Y-m-d\TH:i:s\Z');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" '
            .'xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" '
            .'xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.self::teks($judul).'</dc:title>'
            .'<dc:creator>SiSuma</dc:creator>'
            .'<cp:lastModifiedBy>SiSuma</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$waktu.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$waktu.'</dcterms:modified>'
            .'</cp:coreProperties>';
    }

    private static function appProps(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" '
            .'xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>SiSuma</Application>'
            .'</Properties>';
    }

    /** Gaya: 0 bawaan, 1 judul, 2 keterangan, 3 kepala tabel, 4–7 sel isi (belang). */
    private static function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4">'
            .'<font><sz val="11"/><color rgb="FF1F2937"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><b/><sz val="14"/><color rgb="FF0B2036"/><name val="Calibri"/><family val="2"/></font>'
            .'<font><i/><sz val="9"/><color rgb="FF64748B"/><name val="Calibri"/><family val="2"/></font>'
            .'</fonts>'
            .'<fills count="4">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF0B2036"/><bgColor indexed="64"/></patternFill></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="2">'
            .'<border><left/><right/><top/><bottom/><diagonal/></border>'
            .'<border>'
            .'<left style="thin"><color rgb="FFCBD5E1"/></left>'
            .'<right style="thin"><color rgb="FFCBD5E1"/></right>'
            .'<top style="thin"><color rgb="FFCBD5E1"/></top>'
            .'<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            .'<diagonal/></border>'
            .'</borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1">'
            .'<alignment horizontal="left" vertical="center"/></xf>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="top" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="left" vertical="top" wrapText="1"/></xf>'
            .'<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1">'
            .'<alignment horizontal="center" vertical="top" wrapText="1"/></xf>'
            .'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }

    /**
     * Arsip ZIP sederhana (metode deflate, atau stored bila zlib tidak ada).
     *
     * @param  array<string, string>  $berkas
     */
    private static function zip(array $berkas): string
    {
        $lokal = '';
        $pusat = '';
        $offset = 0;
        [$waktu, $tanggal] = self::waktuDos();

        foreach ($berkas as $nama => $isi) {
            $crc = crc32($isi) & 0xFFFFFFFF;
            $mentah = strlen($isi);
            $metode = 8;
            $padat = function_exists('gzdeflate') ? gzdeflate($isi, 9) : false;

            if ($padat === false || strlen($padat) >= $mentah) {
                $padat = $isi;
                $metode = 0;
            }

            $ukuran = strlen($padat);
            $panjangNama = strlen($nama);

            $lokal .= pack(
                'VvvvvvVVVvv',
                0x04034B50, 20, 0, $metode, $waktu, $tanggal,
                $crc, $ukuran, $mentah, $panjangNama, 0,
            ).$nama.$padat;

            $pusat .= pack(
                'VvvvvvvVVVvvvvvVV',
                0x02014B50, 20, 20, 0, $metode, $waktu, $tanggal,
                $crc, $ukuran, $mentah, $panjangNama, 0, 0, 0, 0, 0, $offset,
            ).$nama;

            $offset += 30 + $panjangNama + $ukuran;
        }

        return $lokal.$pusat.pack(
            'VvvvvVVv',
            0x06054B50, 0, 0, count($berkas), count($berkas), strlen($pusat), $offset, 0,
        );
    }

    /** @return array{0: int, 1: int} */
    private static function waktuDos(): array
    {
        $sekarang = getdate();

        return [
            ($sekarang['hours'] << 11) | ($sekarang['minutes'] << 5) | intdiv($sekarang['seconds'], 2),
            ((max($sekarang['year'], 1980) - 1980) << 9) | ($sekarang['mon'] << 5) | $sekarang['mday'],
        ];
    }
}
