# SiSuma — Alur, Status, dan Hak Akses

Sistem register surat masuk Pemerintah Kabupaten Bogor. Dokumen ini menjelaskan
alur kerja surat masuk, status yang dipakai, matriks hak akses per peran, serta
catatan operasional (notifikasi, jadwal, ekspor, dan keamanan).

Aplikasi hanya mengelola **surat masuk**; modul surat keluar sudah dihapus.

---

## 1. Peran pengguna

Sistem memakai **dua peran**. Keduanya sama-sama menjalankan tata naskah; yang
membedakan adalah akses administratif.

| Peran (`roles.nama`) | Sebutan | Fokus tugas |
| --- | --- | --- |
| `admin` | Administrator | Pengelolaan teknis dan administrasi sistem: pengguna, unit kerja, klasifikasi, instansi, pengaturan instansi, log aktivitas, serta pengawasan seluruh surat. Ikut menjalankan pencatatan, register, tindak lanjut, pengarsipan, dan hapus permanen. |
| `super` | Super TU | Pencatatan surat masuk, pengisian register dan penerusan ke unit kerja, pemantauan tindak lanjut, pengarsipan, dan penyusunan laporan. Tidak membuka menu administrasi. |

Middleware `role:admin,super` menjaga rute operasional surat, sedangkan
`role:admin` menjaga data master, pengaturan, dan log. Policy
(`SuratMasukPolicy`, `DisposisiPolicy`, `DisposisiTujuanPolicy`) memeriksa aturan
yang sama pada level aksi, sehingga tombol yang tidak berhak tidak muncul dan
permintaan langsung tetap ditolak.

Akun **hanya dibuat administrator** melalui menu *Pengguna*; pendaftaran publik
tidak tersedia. Akun baru memakai kata sandi sementara dan **wajib menggantinya
saat login pertama** (middleware `WajibGantiSandi`).

Status akun dikelola dari form pengguna (`users.aktif`). Akun nonaktif tidak dapat
masuk dan sesinya langsung diputus (middleware `AkunAktif`); administrator tidak
dapat menonaktifkan akun yang sedang ia gunakan. Akun yang memiliki riwayat surat
atau register tidak dihapus, melainkan dinonaktifkan. Akun nonaktif dapat
diaktifkan kembali lewat form yang sama atau `php artisan sisurat:reset-sandi`.

Administrator pertama dibuat dari terminal dengan `php artisan sisurat:buat-admin`;
seeder tidak membuat akun apa pun sehingga tidak ada sandi bawaan.

---

## 2. Alur surat masuk

```
Super TU catat surat + scan  →  [diterima]
      ↓ isi register (instruksi & unit tujuan, boleh menyusul)
[didisposisi]
      ↓ unit tujuan menindaklanjuti / mengunggah bukti
[diproses]
      ↓ semua unit tujuan menyatakan selesai
[selesai]
      ↓ catat lokasi arsip fisik
[diarsipkan]
```

### Status surat masuk

| Status | Arti | Pemicu |
| --- | --- | --- |
| `diterima` | Surat tercatat, belum diregister. | Menyimpan surat baru (nomor agenda otomatis `AGD/0001/XI/2026`). |
| `didisposisi` | Register sudah dibuat dan diteruskan, semua unit tujuan masih `belum`. | Menyimpan register dengan unit tujuan. |
| `diproses` | Minimal satu unit tujuan berstatus `diproses` atau `selesai`. | Unit tujuan memperbarui tindak lanjut / mengunggah bukti. |
| `selesai` | Seluruh unit tujuan berstatus `selesai`. | Unit tujuan terakhir menyatakan selesai. |
| `diarsipkan` | Surat selesai dan lokasi arsip fisik dicatat. | Tombol *Arsipkan* pada surat berstatus `selesai`. |

Register boleh disimpan tanpa instruksi dan tanpa unit tujuan; surat tetap
`diterima` sampai penerusan diisi. Perhitungan status dilakukan terpusat di
`DisposisiController::hitungStatusSurat()`. Status `diarsipkan` adalah akhir alur:
perubahan tindak lanjut atau unggahan bukti setelahnya tidak mengembalikan status
surat ke tahap sebelumnya.

### Tindak lanjut register (`disposisi_tujuan.status_tindak_lanjut`)

| Status | Arti |
| --- | --- |
| `belum` | Unit tujuan belum memulai. |
| `diproses` | Sedang ditindaklanjuti (otomatis saat bukti diunggah pertama kali). |
| `selesai` | Selesai; sistem mencatat `tgl_selesai` dan `selesai_oleh`. |

Status tindak lanjut dan unggahan bukti terbuka untuk pengguna dari **unit tujuan**
dan untuk Administrator/Super TU yang memantau seluruh unit
(`DisposisiTujuanPolicy::ubah`).

### Register dan kartu disposisi

- Form register terisi otomatis dari data surat (pengirim, perihal, nomor,
  tanggal, klasifikasi). Pengguna mengisi indeks, batas penyelesaian, instruksi,
  dan unit tujuan.
- Setiap register menghasilkan kartu siap cetak: pratinjau HTML
  (`/register/{id}/kartu`), PDF satu kartu (`/register/{id}/pdf`), dan cetak
  massal beberapa kartu dalam satu PDF (`/register/cetak/pdf?ids[]=…`).
- Kartu disimpan privat di `storage/app/kartu-disposisi` dan dibuat ulang otomatis
  bila berkasnya hilang atau isinya berubah.
- Register dapat dibatalkan; pembatalan mengembalikan status surat sesuai
  tindak lanjut yang tersisa.

---

## 3. Arsip, hapus, dan pemulihan

- Surat **tidak boleh dihapus** bila sudah pernah diregister atau sudah
  `diarsipkan`.
- Penghapusan biasa memakai **SoftDeletes** (`deleted_at`); berkas di disk tidak
  dihapus. Surat pindah ke **Arsip Terhapus** (`/surat-masuk/sampah`) dan dapat
  **dipulihkan** kapan saja.
- Dari halaman yang sama, Administrator/Super TU dapat **menghapus permanen**:
  surat beserta seluruh register dan tujuannya, lampiran dan berkasnya, kartu
  register PDF, serta bukti tindak lanjut. Halaman konfirmasi meminta nomor agenda
  diketik persis sebelum tombol aktif.
- Pengguna yang memiliki riwayat surat atau register hanya **dinonaktifkan**
  (`users.aktif = false`) agar jejak foreign key tetap utuh.
- Log aktivitas mencatat `surat_masuk.hapus`, `surat_masuk.pulihkan`, dan
  `surat_masuk.hapus_permanen`.

---

## 4. Retensi arsip & usul musnah

Kebijakan retensi ditetapkan per klasifikasi di menu **Klasifikasi**: kategori
`aktif`, `inaktif`, atau `permanen`, dengan jumlah tahun untuk kategori aktif dan
inaktif. Saat surat diarsipkan, kebijakan itu **disalin** ke suratnya
(`retensi_kategori`, `retensi_tahun`, dan `retensi_sampai = diarsipkan_pada +
retensi_tahun`), sehingga perubahan klasifikasi di kemudian hari tidak mengubah
status retensi arsip yang sudah tersimpan.

Menu **Retensi** (`/retensi`) menampilkan arsip yang `retensi_sampai`-nya sudah
lewat. Alurnya:

1. Pilih arsip bertanda *siap musnah*, isi tanggal dan keterangan, lalu simpan —
   usul dibuat dengan nomor `USM/0001/XI/2026` berstatus `draf`.
2. Satu arsip hanya boleh masuk satu usul/berita acara; arsip yang sudah tercatat
   tidak muncul lagi di daftar siap musnah.
3. **Tetapkan & Terbitkan Berita Acara** mengubah status menjadi `ditetapkan` dan
   menerbitkan nomor `BA/0001/XI/2026`.
4. **Berita Acara** dapat dicetak dari peramban atau diunduh sebagai PDF, memuat
   daftar arsip, jumlah berkas, keterangan, dan tanda tangan pembuat usul serta
   pejabat dari menu Pengaturan Instansi. Selama arsip belum ditandai dimusnahkan,
   dokumen berjudul *Berita Acara Rencana Pemusnahan Arsip* dan menyatakan bahwa
   pemusnahan belum dilaksanakan.
5. Setelah berkas fisik dimusnahkan, isi **Tandai Sudah Dimusnahkan** dengan
   tanggal pelaksanaan dan petugasnya. Status usul menjadi `dimusnahkan`, seluruh
   surat terkait berstatus **Dimusnahkan** sehingga keluar dari daftar **Arsip**
   (yang hanya memuat `diarsipkan`), tetapi catatannya tetap ada di daftar surat
   masuk, laporan, dan berita acara. Dokumen berubah menjadi *Berita Acara
   Pemusnahan Arsip* dengan **nomor yang sama** (cetak ulang, bukan dokumen
   bernomor baru) dan mencantumkan tanggal serta petugas pelaksana. Detail surat
   yang sudah dimusnahkan menautkan berita acara tersebut.

Usul `draf` masih dapat dihapus; usul `ditetapkan` dan `dimusnahkan` bersifat final.
Arsip permanen atau arsip tanpa kebijakan retensi tidak pernah masuk daftar siap
musnah.

Setiap item usul menyimpan salinan nomor agenda, nomor surat, perihal, dan retensi,
sehingga berita acara yang sudah terbit tetap utuh walau suratnya kemudian dihapus
permanen (relasi item dilepas menjadi kosong, bukan ikut terhapus).

Aplikasi mencatat dan menerbitkan berita acara, lalu mencatat pelaksanaan
pemusnahannya (tanggal dan petugas). Pemusnahan berkas fisik tetap dilakukan manual
sesuai prosedur instansi; log aktivitas mencatat `retensi.musnahkan`.

---

## 5. Matriks hak akses

Keterangan: ✅ penuh, 🚫 tidak boleh.

| Tindakan | admin | super |
| --- | --- | --- |
| Lihat daftar & detail surat (termasuk `rahasia`) | ✅ | ✅ |
| Catat / ubah surat masuk | ✅ | ✅ |
| Hapus surat masuk (soft delete) | ✅ | ✅ |
| Pulihkan surat dari arsip terhapus | ✅ | ✅ |
| Hapus permanen surat + register + berkas | ✅ | ✅ |
| Unduh lampiran surat | ✅ | ✅ |
| Kelola (unggah/hapus) lampiran | ✅ | ✅ |
| Buat register & teruskan ke unit kerja | ✅ | ✅ |
| Batalkan register | ✅ | ✅ |
| Ubah status tindak lanjut & unggah bukti | ✅ semua unit | ✅ semua unit |
| Arsipkan surat masuk | ✅ | ✅ |
| Laporan & ekspor | ✅ | ✅ |
| Kelola pengguna & data master | ✅ | 🚫 |
| Log aktivitas & pengaturan instansi | ✅ | 🚫 |

Catatan `rahasia`: sifat surat tetap tersimpan dan ditandai pada tampilan.
Administrator dan Super TU melihat semua surat; pembatasan berlaku untuk akun
peran lama yang masih ada di basis data tetapi tidak lagi dapat masuk.

---

## 6. Notifikasi

Notifikasi dikirim lewat kanal **database** (lonceng di topbar, halaman
`/notifikasi`) dan **email** (antrean `database`).

| Notifikasi | Penerima | Pemicu |
| --- | --- | --- |
| `DisposisiBaru` | Pengguna unit tujuan | Register disimpan dengan unit tujuan. |
| `StatusTindakLanjut` | Pengguna unit tujuan | Administrator/Super TU memperbarui status tindak lanjut. |
| `PengingatBatasWaktu` | Pengguna unit tujuan | Command `disposisi:ingatkan`. |

Jadwal pengingat ada di `routes/console.php`:

```php
Schedule::command('disposisi:ingatkan')->dailyAt('07:30')->weekdays();
```

Command dapat dijalankan manual (mis. untuk uji):

```sh
php artisan disposisi:ingatkan --hari=2
```

Agar jadwal berjalan di server, cron Laravel scheduler harus aktif:

```
* * * * * cd /path/sisuma && php artisan schedule:run >> /dev/null 2>&1
```

Email memakai `MAIL_MAILER` pada `.env`. Untuk produksi isi SMTP instansi; pada
lingkungan pengembangan `log` cukup (email ditulis ke `storage/logs/laravel.log`).

---

## 7. Laporan & ekspor

Menu **Laporan** (`/laporan`) menyediakan:

- Filter `dari`–`sampai`, `instansi_id`, `klasifikasi_id`, dan `status`.
- Daftar berpaginasi (20 baris per halaman); ringkasan status dihitung dari
  seluruh hasil filter, bukan hanya halaman yang tampil.
- **Ekspor Excel**: berkas `.xlsx` dengan tabel bergaya (judul, keterangan
  filter, kepala tabel berwarna, garis sel, lebar kolom, panel beku, dan filter
  otomatis), memuat seluruh hasil filter.
- **Ekspor PDF**: dibuat dengan dompdf (`dompdf/dompdf`), memuat seluruh hasil
  filter.
- **Laporan Tindak Lanjut** (`/laporan/tindak-lanjut`): status per unit, batas
  waktu, keterlambatan (merah), catatan, dan tautan bukti.
- **Arsip** dan **Register** juga menyediakan ekspor Excel bergaya dengan filter
  yang sedang aktif; ekspor register memuat instruksi, penerusan, dan statusnya.

Semua laporan mematuhi `SuratMasuk::scopeTerlihatOleh()`; laporan tindak lanjut
memakai `DisposisiTujuan::scopeTerlihatOleh()`.

---

## 8. Keamanan & konfigurasi

- Basis data memakai **MySQL** (`DB_CONNECTION=mysql`). `database/database.sqlite`
  tidak disertakan; entri `/database/*.sqlite` masuk `.gitignore`.
- Semua perubahan data memakai `@csrf`; unggahan dibatasi tipe (`pdf,jpg,jpeg,png`)
  dan ukuran (lampiran/bukti maksimal 10 MB, scan surat 5 MB).
- Berkas lampiran, kartu register, dan bukti disimpan di disk privat `storage/app`
  dan hanya dapat diunduh lewat rute ber-otorisasi (`lampiran.unduh`,
  `register.pdf`, `tujuan.bukti.unduh`).
- Kata sandi sementara + `must_change_password` mencegah akun buatan administrator
  dipakai sebelum sandinya diganti. Aturan sandi: minimal 10 karakter, memuat
  huruf dan angka.
- Log aktivitas (`log_aktivitas`) mencatat registrasi, register, perubahan status,
  arsip, unggahan, pemulihan, dan penghapusan.

### Dashboard

`DashboardController` menampilkan antrean sesuai peran:

- **Super TU**: surat yang belum diregister, register yang belum selesai
  ditindaklanjuti, dan surat selesai yang belum diarsipkan.
- **Administrator**: ringkasan akun, log aktivitas terbaru, dan angka registrasi.

### Ringkasan perintah

```sh
php artisan migrate --seed       # skema + data master (unit, klasifikasi, instansi, peran)
php artisan sisurat:buat-admin   # administrator pertama (interaktif)
php artisan sisurat:reset-sandi  # reset sandi & aktifkan akun
php artisan disposisi:ingatkan   # kirim pengingat disposisi
php artisan test                 # seluruh tes fitur
```

### Instalasi awal

1. `php artisan migrate --seed` — membuat tabel dan data master. **Tidak ada akun**
   yang dibuat.
2. `php artisan sisurat:buat-admin` — menanyakan surel, nama, dan kata sandi
   administrator pertama. Sandi diketik tanpa echo, diulang untuk konfirmasi, dan
   tunduk pada aturan minimum 10 karakter dengan huruf serta angka. Untuk
   otomatisasi, opsi tersedia:

   ```sh
   php artisan sisurat:buat-admin kepala@bogorkab.go.id --nama="Nama Lengkap"
   php artisan sisurat:buat-admin kepala@bogorkab.go.id --nama="Nama Lengkap" --sandi="SandiKuat2026"
   ```

   Opsi `--sandi` kurang aman karena tersimpan di riwayat shell; tanpa opsi itu
   sandi ditanyakan secara tersembunyi.
3. Masuk lewat `/login` dengan akun tersebut, lalu tambahkan akun Super TU dari
   menu **Pengguna**. Sandi sementara akun baru wajib diganti saat login pertama.
