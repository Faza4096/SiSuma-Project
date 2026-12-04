# SiSuma — Sistem Register Surat Masuk

Aplikasi tata naskah dinas Pemerintah Kabupaten Bogor untuk mencatat surat masuk,
membuat register/disposisi, memantau tindak lanjut unit kerja, dan mengarsipkan
berkas beserta lokasi arsip fisiknya.

Aplikasi ini **hanya mengelola surat masuk**. Modul surat keluar sudah dihapus,
termasuk tabel dan kolom sisanya.

## Fitur

- **Agenda surat masuk** — pencatatan surat dengan nomor agenda otomatis
  (`AGD/0001/XI/2026`), scan/lampiran, klasifikasi, dan sifat surat.
- **Register & kartu disposisi** — instruksi dan penerusan ke unit kerja, kartu
  register siap cetak (HTML dan PDF, satu atau massal), serta ekspor Excel daftar register.
- **Tindak lanjut** — status per unit (`belum`, `diproses`, `selesai`), catatan,
  unggah bukti, pengingat batas waktu lewat email dan lonceng notifikasi.
- **Arsip** — pencatatan lokasi arsip fisik, daftar arsip, ekspor Excel/PDF.
- **Arsip terhapus** — surat yang dihapus dapat dipulihkan atau dihapus permanen
  (beserta register, lampiran, kartu PDF, dan bukti).
- **Retensi arsip** — kategori retensi per klasifikasi (aktif/inaktif/permanen +
  jumlah tahun), penanda arsip siap musnah, usul musnah, dan berita acara siap cetak.
- **Laporan** — rekap surat masuk dan laporan tindak lanjut dengan filter,
  paginasi, serta ekspor Excel dan PDF.
- **Administrasi** — pengguna (termasuk status aktif/nonaktif), unit kerja,
  klasifikasi, instansi, pengaturan instansi, dan log aktivitas.

## Peran

| Peran | Sebutan | Fokus |
| --- | --- | --- |
| `admin` | Administrator | Pengguna, data master, pengaturan instansi, log aktivitas, pengawasan seluruh surat, hapus permanen. |
| `super` | Super TU | Pencatatan surat masuk, register dan penerusan, tindak lanjut, pengarsipan, laporan. |

Detail alur, status, dan matriks hak akses ada di [`docs/ALUR.md`](docs/ALUR.md).

## Teknologi

Laravel 13 (PHP 8.3), MySQL, Blade + Alpine.js, Tailwind CSS (Vite), Laravel Breeze
untuk autentikasi, dan dompdf untuk kartu register serta laporan PDF.

## Instalasi

```sh
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Sesuaikan koneksi basis data (`DB_*`) di `.env`, lalu:

```sh
php artisan migrate --seed
npm run build
```

Seeder hanya mengisi data master (unit kerja, klasifikasi, instansi, peran) —
**tidak ada akun** yang dibuat. Buat administrator pertama dari terminal:

```sh
php artisan sisurat:buat-admin
```

Akun berikutnya dibuat dari menu **Pengguna**. Kata sandi sementara wajib diganti
saat login pertama.

## Menjalankan

```sh
composer run dev
```

Atau terpisah: `php artisan serve`, `npm run dev`, `php artisan queue:work`, dan
`php artisan schedule:work` (pengingat disposisi berjalan Senin–Jumat pukul 07.30).

## Cadangan

```sh
php artisan sisuma:cadangkan --simpan=7
```

Membuat satu arsip `.tar.gz` berisi dump basis data dan `storage/app` di
`storage/backups`, menjaga 7 cadangan terbaru, dan berjalan otomatis setiap pukul
01.00 lewat `schedule:run`. Prosedur pemulihannya ada di
[`docs/CADANGAN-RESTORE.md`](docs/CADANGAN-RESTORE.md).

## Pengujian

```sh
php artisan test
```

## Struktur singkat

| Path | Isi |
| --- | --- |
| `app/Http/Controllers` | Alur surat masuk, register, arsip, laporan, data master. |
| `app/Models` | `SuratMasuk`, `Disposisi`, `DisposisiTujuan`, `User`, data master. |
| `app/Policies` | Aturan akses per aksi (lihat, ubah, arsipkan, pulihkan, hapus permanen). |
| `app/Services` | Nomor agenda, kartu disposisi, hapus permanen, PDF, sesi pengguna. |
| `resources/views` | Antarmuka Blade (layout `layouts/sisurat`). |
| `docs/` | Alur aplikasi dan checklist kesiapan produksi. |

## Dokumentasi

- [`docs/ALUR.md`](docs/ALUR.md) — alur kerja, status, hak akses, notifikasi.
- [`docs/CADANGAN-RESTORE.md`](docs/CADANGAN-RESTORE.md) — cadangan harian dan prosedur pemulihan.
- [`docs/SIAP-PRODUKSI.md`](docs/SIAP-PRODUKSI.md) — checklist sebelum dipakai di instansi.
