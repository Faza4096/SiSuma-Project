<?php

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Pemeriksa berkas .xlsx untuk hal-hal yang membuat Excel menampilkan
 * pesan "We found a problem with some content" (repair).
 *
 * Yang diperiksa hanya penyebab yang nyata:
 * - arsip ZIP rusak (CRC, ukuran) atau bagian paket hilang;
 * - tipe konten OPC tidak lengkap / relasi menunjuk bagian yang tidak ada;
 * - urutan elemen <worksheet> melanggar urutan CT_Worksheet;
 * - nilai sel tidak sah (referensi sel, tipe, indeks gaya, karakter kontrol);
 * - nama sheet tidak sah, serta merge/autoFilter dengan referensi rusak.
 *
 * Excel mengabaikan banyak hal lain (dimension yang meleset, baris/kolom yang
 * tidak menaik, atribut count, lebar kolom), jadi hal-hal itu tidak diperiksa.
 *
 * Ditulis tanpa ekstensi zip karena ekstensi itu tidak selalu terpasang.
 */
class XlsxBerkas
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const NS_RELASI = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const NS_TIPE = 'http://schemas.openxmlformats.org/package/2006/content-types';

    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const TIPE_WORKBOOK = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml';

    private const TIPE_WORKSHEET = 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml';

    /** Urutan anak <worksheet> menurut skema CT_Worksheet (ECMA-376 Part 1). */
    private const URUTAN_WORKSHEET = [
        'sheetPr', 'dimension', 'sheetViews', 'sheetFormatPr', 'cols', 'sheetData',
        'sheetCalcPr', 'sheetProtection', 'protectedRanges', 'scenarios', 'autoFilter',
        'sortState', 'dataConsolidate', 'customSheetViews', 'mergeCells', 'phoneticPr',
        'conditionalFormatting', 'dataValidations', 'hyperlinks', 'printOptions',
        'pageMargins', 'pageSetup', 'headerFooter', 'rowBreaks', 'colBreaks',
        'customProperties', 'cellWatches', 'ignoredErrors', 'smartTags', 'drawing',
        'legacyDrawing', 'legacyDrawingHF', 'picture', 'oleObjects', 'controls',
        'webPublishItems', 'tableParts', 'extLst',
    ];

    /** @var array<string, string> nama bagian paket => isi */
    private array $bagian = [];

    /** @var array<int, string> */
    private array $pelanggaran = [];

    /** null bila styles.xml tidak ikut diperiksa (mode satu sheet). */
    private ?int $jumlahGaya = null;

    private function __construct() {}

    public static function dari(string $xlsx): self
    {
        $berkas = new self;
        $berkas->bacaZip($xlsx);

        if ($berkas->pelanggaran === []) {
            $berkas->periksaPaket();
        }

        return $berkas;
    }

    /** @return array<int, string> daftar pelanggaran; kosong berarti lolos */
    public function pelanggaran(): array
    {
        return $this->pelanggaran;
    }

    /** XML sheet pertama (atau bagian yang diminta). */
    public function sheet(string $nama = 'xl/worksheets/sheet1.xml'): string
    {
        return $this->bagian[$nama] ?? '';
    }

    /** @return array<int, string> */
    public static function pelanggaranSheet(string $xml): array
    {
        $berkas = new self;
        $berkas->periksaWorksheet('sheet', $xml);

        return $berkas->pelanggaran;
    }

    // ---------------------------------------------------------------- ZIP

    private function bacaZip(string $xlsx): void
    {
        $eocd = strrpos($xlsx, "PK\x05\x06");

        if ($eocd === false) {
            $this->pelanggaran[] = 'ZIP: penanda akhir direktori (EOCD) tidak ditemukan.';

            return;
        }

        $akhir = unpack('vdisk/vdiskIsi/vjumlah/vtotal/Vukuran/Vposisi/vkomentar', substr($xlsx, $eocd + 4, 18));
        $posisi = (int) $akhir['posisi'];
        $jumlah = (int) $akhir['total'];

        if ($posisi + (int) $akhir['ukuran'] !== $eocd) {
            $this->pelanggaran[] = 'ZIP: ukuran direktori pusat tidak cocok dengan EOCD.';
        }

        $rentang = strlen($xlsx);

        for ($i = 0; $i < $jumlah; $i++) {
            if ($posisi < 0 || $posisi + 46 > $rentang || substr($xlsx, $posisi, 4) !== "PK\x01\x02") {
                $this->pelanggaran[] = 'ZIP: entri direktori pusat rusak.';

                return;
            }

            $pusat = unpack(
                'Vtanda/vdibuat/vbutuh/vbendera/vmetode/vwaktu/vtanggal'
                .'/Vcrc/Vpadat/Vmentah/vnama/vextra/vkomentar/vdisk/vinternal/Vatribut/Voffset',
                substr($xlsx, $posisi, 46),
            );
            $nama = substr($xlsx, $posisi + 46, (int) $pusat['nama']);
            $posisi += 46 + (int) $pusat['nama'] + (int) $pusat['extra'] + (int) $pusat['komentar'];

            if (! $this->bacaEntri($xlsx, $nama, $pusat)) {
                return;
            }
        }
    }

    /**
     * Membuka satu entri; melaporkan isi yang tidak bisa dipulihkan.
     *
     * @param  array<string, int>  $pusat
     */
    private function bacaEntri(string $xlsx, string $nama, array $pusat): bool
    {
        $offset = (int) $pusat['offset'];
        $metode = (int) $pusat['metode'];

        if ($offset + 30 > strlen($xlsx) || substr($xlsx, $offset, 4) !== "PK\x03\x04") {
            $this->pelanggaran[] = "ZIP: header lokal entri '{$nama}' rusak.";

            return false;
        }

        // Header lokal: 4 tanda + 5 angka 16-bit + 3 angka 32-bit, lalu nama/extra.
        $lokal = unpack('vbutuh/vbendera/vmetode/vwaktu/vtanggal/Vcrc/Vpadat/Vmentah/vnama/vextra', substr($xlsx, $offset + 4, 26));
        $mulai = $offset + 30 + (int) $lokal['nama'] + (int) $lokal['extra'];
        $padat = substr($xlsx, $mulai, (int) $pusat['padat']);

        if ($metode !== 0 && $metode !== 8) {
            $this->pelanggaran[] = "ZIP: metode kompresi {$metode} pada '{$nama}' tidak didukung.";

            return false;
        }

        $mentah = $metode === 0 ? $padat : (string) @gzinflate($padat);

        if (strlen($mentah) !== (int) $pusat['mentah']) {
            $this->pelanggaran[] = "ZIP: ukuran entri '{$nama}' tidak cocok setelah dibuka.";

            return false;
        }

        if ((crc32($mentah) & 0xFFFFFFFF) !== (int) $pusat['crc']) {
            $this->pelanggaran[] = "ZIP: CRC entri '{$nama}' tidak cocok.";
        }

        $this->bagian[$nama] = $mentah;

        return true;
    }

    // ---------------------------------------------------------------- OPC

    private function periksaPaket(): void
    {
        $tipe = $this->periksaContentTypes();
        $workbook = $this->jalurWorkbook();

        if ($workbook === null) {
            return;
        }

        if (($tipe['/'.$workbook] ?? null) !== self::TIPE_WORKBOOK) {
            $this->pelanggaran[] = "Content types: '{$workbook}' bukan tipe workbook.";
        }

        $this->periksaStyles();
        $this->periksaWorkbook($workbook, $tipe);
    }

    /**
     * Setiap bagian harus punya tipe konten, dan setiap Override harus menunjuk
     * bagian yang ada; tanpa itu Excel menolak membuka paket.
     *
     * @return array<string, string> PartName ('/xl/...') => ContentType
     */
    private function periksaContentTypes(): array
    {
        $akar = $this->akar($this->xml('[Content_Types].xml'), 'Types', self::NS_TIPE);

        if ($akar === null) {
            return [];
        }

        $default = [];
        $override = [];

        foreach ($akar->childNodes as $anak) {
            if (! $anak instanceof DOMElement) {
                continue;
            }

            if ($anak->nodeName === 'Default') {
                $ext = strtolower((string) $this->atribut($anak, 'Extension'));
                $jenis = (string) $this->atribut($anak, 'ContentType');

                if ($ext === '' || $jenis === '') {
                    $this->pelanggaran[] = 'Content types: <Default> tanpa Extension/ContentType.';
                } else {
                    $default[$ext] = $jenis;
                }
            } elseif ($anak->nodeName === 'Override') {
                $nama = (string) $this->atribut($anak, 'PartName');
                $jenis = (string) $this->atribut($anak, 'ContentType');

                if (! str_starts_with($nama, '/') || $jenis === '') {
                    $this->pelanggaran[] = "Content types: <Override> '{$nama}' tidak sah.";
                } else {
                    $override[$nama] = $jenis;
                }

                if ($nama !== '' && ! isset($this->bagian[ltrim($nama, '/')])) {
                    $this->pelanggaran[] = "Content types: bagian '{$nama}' tidak ada di paket.";
                }
            }
        }

        foreach (array_keys($this->bagian) as $nama) {
            $ext = strtolower(pathinfo($nama, PATHINFO_EXTENSION));

            if (! isset($override['/'.$nama]) && ! isset($default[$ext])) {
                $this->pelanggaran[] = "Content types: bagian '{$nama}' tidak punya tipe konten.";
            }
        }

        return $override;
    }

    /** Jalur workbook menurut relasi akar paket. */
    private function jalurWorkbook(): ?string
    {
        $relasi = $this->relasi('_rels/.rels', '');

        if ($relasi === null) {
            return null;
        }

        $utama = array_values(array_filter($relasi, fn (array $r) => str_ends_with($r['tipe'], '/officeDocument')));

        if (count($utama) !== 1) {
            $this->pelanggaran[] = 'Relasi: harus ada tepat satu relasi officeDocument.';

            return null;
        }

        return $utama[0]['tujuan'];
    }

    /**
     * @param  array<string, string>  $tipe
     */
    private function periksaWorkbook(string $jalur, array $tipe): void
    {
        $akar = $this->akar($this->xml($jalur), 'workbook', self::NS);

        if ($akar === null) {
            return;
        }

        $sheets = $this->anak($akar, 'sheets');

        if ($sheets === null) {
            $this->pelanggaran[] = 'Workbook: elemen <sheets> tidak ada.';

            return;
        }

        $relasi = $this->relasi($this->relasiBagian($jalur), dirname($jalur));

        if ($relasi === null) {
            return;
        }

        $daftar = $this->semua($sheets, 'sheet');

        if ($daftar === []) {
            $this->pelanggaran[] = 'Workbook: tidak ada sheet.';
        }

        $dipakai = [];

        foreach ($daftar as $sheet) {
            $nama = (string) $this->atribut($sheet, 'name');

            // Excel menolak nama sheet yang kosong, terlalu panjang, memakai karakter
            // terlarang, atau sama dengan sheet lain.
            if ($nama === '' || $this->teksTerlarang($nama) || mb_strlen($nama) > 31
                || preg_match('#[\\\\/\\?\\*\\[\\]:]#', $nama) || isset($dipakai[mb_strtolower($nama)])) {
                $this->pelanggaran[] = "Workbook: nama sheet '{$nama}' tidak sah atau dipakai dua kali.";
            }

            $dipakai[mb_strtolower($nama)] = true;

            $id = (string) $this->atribut($sheet, 'sheetId');

            if (! ctype_digit($id) || (int) $id < 1) {
                $this->pelanggaran[] = "Workbook: sheetId '{$id}' pada '{$nama}' tidak sah.";
            }

            $tujuan = $relasi[(string) $this->atributNs($sheet, 'id')]['tujuan'] ?? null;

            if ($tujuan === null) {
                $this->pelanggaran[] = "Workbook: relasi sheet '{$nama}' tidak ditemukan.";

                continue;
            }

            if (! isset($this->bagian[$tujuan])) {
                $this->pelanggaran[] = "Workbook: bagian '{$tujuan}' untuk '{$nama}' tidak ada di paket.";

                continue;
            }

            if (($tipe['/'.$tujuan] ?? null) !== self::TIPE_WORKSHEET) {
                $this->pelanggaran[] = "Content types: '{$tujuan}' bukan tipe worksheet.";
            }

            $this->periksaWorksheet($tujuan, $this->bagian[$tujuan]);
        }
    }

    // ------------------------------------------------------------ worksheet

    private function periksaWorksheet(string $nama, string $xml): void
    {
        $akar = $this->akar($this->xml($nama, $xml), 'worksheet', self::NS);

        if ($akar === null) {
            return;
        }

        $this->periksaUrutan($nama, $akar);
        $this->periksaBaris($nama, $akar);
        $this->periksaMerge($nama, $akar);
        $this->periksaAutoFilter($nama, $akar);
    }

    /** Urutan anak yang melanggar CT_Worksheet adalah sebab utama pesan repair. */
    private function periksaUrutan(string $nama, DOMElement $akar): void
    {
        $sebelumnya = -1;

        foreach ($akar->childNodes as $anak) {
            if (! $anak instanceof DOMElement) {
                continue;
            }

            $posisi = array_search($anak->nodeName, self::URUTAN_WORKSHEET, true);

            if ($posisi === false) {
                $this->pelanggaran[] = "{$nama}: elemen <{$anak->nodeName}> tidak ada di skema CT_Worksheet.";

                continue;
            }

            if ($posisi < $sebelumnya) {
                $this->pelanggaran[] = "{$nama}: urutan elemen <{$anak->nodeName}> tidak sesuai skema CT_Worksheet.";
            }

            $sebelumnya = $posisi;
        }
    }

    private function periksaBaris(string $nama, DOMElement $akar): void
    {
        $sheetData = $this->anak($akar, 'sheetData');

        if ($sheetData === null) {
            $this->pelanggaran[] = "{$nama}: elemen <sheetData> tidak ada.";

            return;
        }

        foreach ($this->semua($sheetData, 'row') as $baris) {
            $nomor = $this->atribut($baris, 'r');

            if ($nomor !== null && (! ctype_digit($nomor) || (int) $nomor < 1)) {
                $this->pelanggaran[] = "{$nama}: nomor baris '{$nomor}' tidak sah.";
            }

            foreach ($this->semua($baris, 'c') as $sel) {
                $acuan = $this->atribut($sel, 'r');

                if (self::ref($acuan) === null) {
                    $this->pelanggaran[] = "{$nama}: referensi sel '{$acuan}' tidak sah.";
                }

                $gaya = $this->atribut($sel, 's');

                if ($gaya !== null && $this->jumlahGaya !== null
                    && (! ctype_digit($gaya) || (int) $gaya >= $this->jumlahGaya)) {
                    $this->pelanggaran[] = "{$nama}: indeks gaya {$gaya} pada '{$acuan}' di luar cellXfs.";
                }

                $this->periksaSel($nama, $sel, (string) $acuan);
            }
        }
    }

    private function periksaSel(string $nama, DOMElement $sel, string $acuan): void
    {
        $tipe = $this->atribut($sel, 't');

        if ($tipe !== null && ! in_array($tipe, ['n', 's', 'str', 'inlineStr', 'b', 'e'], true)) {
            $this->pelanggaran[] = "{$nama}: tipe sel '{$tipe}' pada {$acuan} tidak dikenal.";
        }

        $inline = $this->anak($sel, 'is');
        $teks = $inline === null ? null : $this->anak($inline, 't');

        if (($tipe === 'inlineStr' || $inline !== null) && $teks === null) {
            $this->pelanggaran[] = "{$nama}: sel {$acuan} bertipe inlineStr tanpa <is><t>.";
        }

        $isi = $teks === null ? '' : $teks->textContent;

        if ($this->teksTerlarang($isi) || mb_strlen($isi) > 32767) {
            $this->pelanggaran[] = "{$nama}: teks {$acuan} memuat karakter terlarang atau melebihi 32767 karakter.";
        }

        $nilai = $this->anak($sel, 'v');

        if ($nilai !== null && ($tipe === null || $tipe === 'n') && ! is_numeric(trim($nilai->textContent))) {
            $this->pelanggaran[] = "{$nama}: nilai <v> pada {$acuan} bukan angka.";
        }
    }

    private function periksaMerge(string $nama, DOMElement $akar): void
    {
        $mergeCells = $this->anak($akar, 'mergeCells');

        if ($mergeCells === null) {
            return;
        }

        $merge = $this->semua($mergeCells, 'mergeCell');

        if ($merge === []) {
            $this->pelanggaran[] = "{$nama}: <mergeCells> tidak boleh kosong.";
        }

        foreach ($merge as $satu) {
            $ref = (string) $this->atribut($satu, 'ref');
            $rentang = self::rentang($ref);

            if ($rentang === null) {
                $this->pelanggaran[] = "{$nama}: merge '{$ref}' bukan rentang yang sah.";
            } elseif ($rentang[0] === $rentang[1]) {
                $this->pelanggaran[] = "{$nama}: merge '{$ref}' hanya mencakup satu sel.";
            }
        }
    }

    private function periksaAutoFilter(string $nama, DOMElement $akar): void
    {
        $filter = $this->anak($akar, 'autoFilter');

        if ($filter === null) {
            return;
        }

        $ref = (string) $this->atribut($filter, 'ref');

        if (self::rentang($ref) === null) {
            $this->pelanggaran[] = "{$nama}: autoFilter '{$ref}' bukan rentang yang sah.";
        }
    }

    // --------------------------------------------------------------- styles

    /** Indeks font/fill/border di luar tabelnya, atau fill 0/1 yang salah, memicu repair. */
    private function periksaStyles(): void
    {
        if (! isset($this->bagian['xl/styles.xml'])) {
            return;
        }

        $akar = $this->akar($this->xml('xl/styles.xml'), 'styleSheet', self::NS);

        if ($akar === null) {
            return;
        }

        $font = $this->anak($akar, 'fonts');
        $fill = $this->anak($akar, 'fills');
        $border = $this->anak($akar, 'borders');
        $cellXfs = $this->anak($akar, 'cellXfs');

        if ($cellXfs === null) {
            $this->pelanggaran[] = 'Styles: <cellXfs> tidak ada.';

            return;
        }

        $batas = [
            'fontId' => $font === null ? 0 : count($this->semua($font, 'font')),
            'fillId' => $fill === null ? 0 : count($this->semua($fill, 'fill')),
            'borderId' => $border === null ? 0 : count($this->semua($border, 'border')),
        ];

        $xf = $this->semua($cellXfs, 'xf');
        $this->jumlahGaya = max(1, count($xf));

        foreach ($xf as $satu) {
            foreach ($batas as $atribut => $jumlah) {
                $indeks = $this->atribut($satu, $atribut);

                if ($indeks !== null && (! ctype_digit($indeks) || (int) $indeks >= $jumlah)) {
                    $this->pelanggaran[] = "Styles: {$atribut}={$indeks} di luar {$atribut}.";
                }
            }
        }

        // Excel mengharapkan fill 0 = none dan fill 1 = gray125.
        $daftar = $fill === null ? [] : $this->semua($fill, 'fill');
        $pola = fn (int $i): ?string => isset($daftar[$i])
            ? $this->atribut($this->anak($daftar[$i], 'patternFill'), 'patternType')
            : null;

        if ($pola(0) !== 'none' || $pola(1) !== 'gray125') {
            $this->pelanggaran[] = 'Styles: fill pertama harus none lalu gray125.';
        }
    }

    // ---------------------------------------------------------------- relasi

    /**
     * Id relasi => tipe dan jalur bagian tujuan (sudah digabung dengan folder sumber).
     *
     * @return array<string, array{tipe: string, tujuan: string}>|null
     */
    private function relasi(string $jalur, string $dasar): ?array
    {
        $akar = $this->akar($this->xml($jalur), 'Relationships', self::NS_RELASI);

        if ($akar === null) {
            return null;
        }

        $hasil = [];

        foreach ($akar->childNodes as $relasi) {
            if (! $relasi instanceof DOMElement || $relasi->nodeName !== 'Relationship') {
                continue;
            }

            $id = (string) $this->atribut($relasi, 'Id');
            $tujuan = (string) $this->atribut($relasi, 'Target');
            $jenis = (string) $this->atribut($relasi, 'Type');

            if ($id === '' || $tujuan === '' || $jenis === '') {
                $this->pelanggaran[] = "Relasi: entri tanpa Id/Type/Target di '{$jalur}'.";

                continue;
            }

            if ((string) $this->atribut($relasi, 'TargetMode') === 'External') {
                continue;
            }

            $penuh = self::gabungJalur($dasar, $tujuan);

            if (! isset($this->bagian[$penuh])) {
                $this->pelanggaran[] = "Relasi: target '{$tujuan}' dari '{$jalur}' tidak ada di paket.";
            }

            $hasil[$id] = ['tipe' => $jenis, 'tujuan' => $penuh];
        }

        return $hasil;
    }

    private function relasiBagian(string $bagian): string
    {
        $folder = dirname($bagian);

        return ($folder === '.' ? '' : $folder.'/').'_rels/'.basename($bagian).'.rels';
    }

    private static function gabungJalur(string $dasar, string $tujuan): string
    {
        if (str_starts_with($tujuan, '/')) {
            return ltrim($tujuan, '/');
        }

        $bagian = $dasar === '' || $dasar === '.' ? [] : explode('/', $dasar);

        foreach (explode('/', $tujuan) as $langkah) {
            if ($langkah === '' || $langkah === '.') {
                continue;
            }

            if ($langkah === '..') {
                array_pop($bagian);
            } else {
                $bagian[] = $langkah;
            }
        }

        return implode('/', $bagian);
    }

    // ---------------------------------------------------------------- bantu

    private function xml(string $nama, ?string $isi = null): ?DOMDocument
    {
        $isi ??= $this->bagian[$nama] ?? null;

        if ($isi === null) {
            $this->pelanggaran[] = "Paket: bagian '{$nama}' tidak ada.";

            return null;
        }

        if (trim($isi) === '') {
            $this->pelanggaran[] = "Paket: '{$nama}' kosong.";

            return null;
        }

        $dom = new DOMDocument;
        $sebelumnya = libxml_use_internal_errors(true);
        $sah = $dom->loadXML($isi, LIBXML_NONET);
        $galat = libxml_get_errors();
        libxml_clear_errors();
        libxml_use_internal_errors($sebelumnya);

        if (! $sah) {
            $pesan = $galat === [] ? 'tidak dapat diurai' : trim($galat[0]->message);
            $this->pelanggaran[] = "Paket: '{$nama}' bukan XML yang sah ({$pesan}).";

            return null;
        }

        return $dom;
    }

    private function akar(?DOMDocument $dom, string $nama, string $ns): ?DOMElement
    {
        $akar = $dom?->documentElement;

        if ($akar === null || $akar->nodeName !== $nama || $akar->namespaceURI !== $ns) {
            $this->pelanggaran[] = "XML: akar harus <{$nama}> pada namespace {$ns}.";

            return null;
        }

        return $akar;
    }

    private function atribut(DOMElement|DOMNode|null $elemen, string $nama): ?string
    {
        if (! $elemen instanceof DOMElement || ! $elemen->hasAttribute($nama)) {
            return null;
        }

        return $elemen->getAttribute($nama);
    }

    private function atributNs(DOMElement $elemen, string $nama): ?string
    {
        return $elemen->hasAttributeNS(self::NS_R, $nama) ? $elemen->getAttributeNS(self::NS_R, $nama) : null;
    }

    private function anak(DOMElement $induk, string $nama): ?DOMElement
    {
        foreach ($induk->childNodes as $anak) {
            if ($anak instanceof DOMElement && $anak->nodeName === $nama) {
                return $anak;
            }
        }

        return null;
    }

    /** @return array<int, DOMElement> */
    private function semua(DOMElement $induk, string $nama): array
    {
        $hasil = [];

        foreach ($induk->childNodes as $anak) {
            if ($anak instanceof DOMElement && $anak->nodeName === $nama) {
                $hasil[] = $anak;
            }
        }

        return $hasil;
    }

    /** true bila teks memuat karakter kontrol yang dilarang XML 1.0. */
    private function teksTerlarang(string $teks): bool
    {
        return (bool) preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $teks);
    }

    /** @return array{0: int, 1: int}|null kolom, baris */
    private static function ref(?string $ref): ?array
    {
        if ($ref === null || ! preg_match('/^([A-Z]{1,3})([1-9][0-9]{0,6})$/', $ref, $cocok)) {
            return null;
        }

        return [self::kolom($cocok[1]), (int) $cocok[2]];
    }

    /** @return array{0: array{0: int, 1: int}, 1: array{0: int, 1: int}}|null */
    private static function rentang(?string $rentang): ?array
    {
        if ($rentang === null || ! preg_match('/^([A-Z]{1,3}[1-9][0-9]{0,6}):([A-Z]{1,3}[1-9][0-9]{0,6})$/', $rentang, $cocok)) {
            return null;
        }

        $awal = self::ref($cocok[1]);
        $akhir = self::ref($cocok[2]);

        if ($awal === null || $akhir === null || $awal[0] > $akhir[0] || $awal[1] > $akhir[1]) {
            return null;
        }

        return [$awal, $akhir];
    }

    private static function kolom(string $huruf): int
    {
        $nomor = 0;

        foreach (str_split($huruf) as $h) {
            $nomor = $nomor * 26 + (ord($h) - 64);
        }

        return $nomor;
    }
}
