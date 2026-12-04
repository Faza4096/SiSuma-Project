# Cadangan & Pemulihan Data — SiSuma

Panduan mencadangkan basis data dan berkas surat SiSuma, mengatur rotasi, serta
memulihkannya saat dibutuhkan. Prosedur pemulihan di dokumen ini sudah dijalankan
dan diverifikasi (lihat bagian 7).

---

## 1. Apa yang dicadangkan

Satu berkas `cadangan-YYYYmmdd-HHMMSS.tar.gz` berisi:

| Isi arsip | Keterangan |
| --- | --- |
| `database.sql` | Dump seluruh tabel basis data (`mysqldump`, atau dump PDO bila biner tidak tersedia). |
| `storage-app/…` | Seluruh isi `storage/app` — lampiran surat, kartu register PDF, bukti tindak lanjut, foto profil. |

Yang **tidak** ikut: `.env`, kode aplikasi, `vendor/`, `node_modules/`, dan berkas
publik. Cadangan menyimpan data pribadi surat dinas — simpan di media dengan akses
terbatas.

Lokasi bawaan: `storage/backups/` (di luar `storage/app`, jadi cadangan tidak
mencadangkan dirinya sendiri; sudah masuk `.gitignore`).

## 2. Perintah

```sh
php artisan sisuma:cadangkan
```

Opsi:

| Opsi | Arti |
| --- | --- |
| `--simpan=N` | Jumlah berkas cadangan terbaru yang dipertahankan (bawaan 7). |

Contoh keluaran:

```
Mencadangkan basis data dan berkas storage/app…
Cadangan dibuat: cadangan-20261127-083113.tar.gz (439,9 KB)
21 tabel basis data, 8 berkas storage/app.
Berkas: /var/www/sisuma/storage/backups/cadangan-20261127-083113.tar.gz
```

Konfigurasi lewat `.env` (opsional):

```
SISUMA_CADANGAN_FOLDER=          # bawaan storage/backups
SISUMA_CADANGAN_SIMPAN=7         # jumlah cadangan yang disimpan
SISUMA_MYSQLDUMP_PATH=mysqldump  # kosongkan untuk memakai dump PDO
```

Setelah mengubah `.env` jalankan `php artisan config:clear` (atau `optimize:clear`).

**Rotasi**: setiap kali perintah berhasil, cadangan terlama dihapus hingga jumlah
berkas tersisa sama dengan `--simpan`/`SISUMA_CADANGAN_SIMPAN`. Minimal satu
berkas selalu dipertahankan.

## 3. Jadwal

Perintah terdaftar di `routes/console.php`:

```php
Schedule::command('sisuma:cadangkan')->dailyAt('01:00')->withoutOverlapping();
```

Pastikan cron scheduler aktif di server (lihat `docs/SIAP-PRODUKSI.md` bagian 7.2):

```
* * * * * cd /var/www/sisuma && php artisan schedule:run >> /dev/null 2>&1
```

Periksa jadwalnya:

```sh
php artisan schedule:list
```

Menjalankan manual (mis. sebelum pemeliharaan):

```sh
php artisan sisuma:cadangkan --simpan=7
```

## 4. Memeriksa isi cadangan

```sh
tar -tzf storage/backups/cadangan-20261127-083113.tar.gz | head
tar -xzOf storage/backups/cadangan-20261127-083113.tar.gz database.sql | head -5
```

Berkas harus memuat `database.sql` dan folder `storage-app/`. Ukuran 0 byte atau
arsip tanpa `database.sql` berarti cadangan gagal — jangan diandalkan.

## 5. Prosedur pemulihan (basis data + berkas)

> Jalankan di server dengan aplikasi dalam mode pemeliharaan agar tidak ada
> penulisan baru selama pemulihan.

```sh
cd /var/www/sisuma
php artisan down
```

1. **Siapkan folder kerja dan ekstrak arsip**

   ```sh
   PULIH=/tmp/sisuma-pulih
   rm -rf "$PULIH" && mkdir -p "$PULIH"
   tar -xzf storage/backups/cadangan-20261127-083113.tar.gz -C "$PULIH"
   ```

2. **Pulihkan basis data ke basis data kosong** (jangan menimpa basis data lama
   sebelum yakin; dump tidak memuat `CREATE DATABASE`)

   ```sh
   mysql -u root -p -e "CREATE DATABASE sisurat_pulih CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p sisurat_pulih < "$PULIH/database.sql"
   ```

3. **Ganti basis data aplikasi** — simpan dulu basis data yang bermasalah sebagai
   arsip, baru buat ulang basis data kosong dengan nama yang dipakai `.env`
   (`DB_DATABASE`) dan impor dump ke sana.

   ```sh
   mysqldump -u root -p sisurat > /tmp/sisurat-sebelum-pulih.sql
   mysql -u root -p -e "DROP DATABASE sisurat; CREATE DATABASE sisurat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p sisurat < "$PULIH/database.sql"
   php artisan config:clear
   php artisan migrate:status   # semua migrasi harus "Ran"
   ```

   Bila pemulihan ternyata tidak sesuai, basis data lama masih dapat diimpor
   kembali dari `/tmp/sisurat-sebelum-pulih.sql`.

4. **Pulihkan berkas**

   ```sh
   php artisan down
   mv storage/app "storage/app.lama-$(date +%Y%m%d%H%M%S)"
   mkdir -p storage/app
   cp -a "$PULIH/storage-app/." storage/app/
   chown -R www-data:www-data storage/app      # sesuaikan pengguna web server
   find storage/app -type d -exec chmod 755 {} \;
   find storage/app -type f -exec chmod 644 {} \;
   php artisan up
   ```

   Di Windows (Laragon) cukup salin isi folder dengan Explorer/PowerShell:
   `Copy-Item "$PULIH\storage-app\*" "storage\app" -Recurse -Force`.

5. **Bersihkan cache dan periksa**

   ```sh
   php artisan optimize:clear
   php artisan optimize            # hanya bila konfigurasi produksi sudah siap
   ```

   Periksa: login, buka satu surat beserta lampirannya, unduh satu kartu register
   PDF, dan buka menu **Diarsipkan**.

6. **Hapus folder kerja** yang berisi data sensitif:

   ```sh
   rm -rf "$PULIH"
   ```

## 6. Memulihkan satu berkas saja

Bila hanya satu lampiran yang hilang, tidak perlu memulihkan seluruh basis data:

```sh
tar -tzf storage/backups/cadangan-20261127-083113.tar.gz | grep -i 'nama-berkas'
tar -xzf storage/backups/cadangan-20261127-083113.tar.gz -C /tmp \
    storage-app/private/lampiran/masuk/berkas.pdf
cp /tmp/storage-app/private/lampiran/masuk/berkas.pdf storage/app/private/lampiran/masuk/
```

## 7. Hasil uji pemulihan

Diuji pada 27 November 2026 di lingkungan pengembangan (MySQL 8.4, Windows/Laragon):

1. `php artisan sisuma:cadangkan --simpan=7` → arsip 439,9 KB berisi
   `database.sql` + 8 berkas `storage-app/` (9 entri).
2. Arsip diekstrak dengan `tar -xzf` ke folder sementara.
3. Basis data uji `sisurat_restore_uji` dibuat, lalu `database.sql` diimpor dengan
   `mysql sisurat_restore_uji < database.sql` — tanpa galat.
4. Perbandingan hasil pulihan dengan basis data asli: **21 tabel = 21 tabel**,
   `users` 5 = 5, `surat_masuk` 1 = 1, `disposisi` 2 = 2.
5. Satu berkas hasil ekstraksi dibandingkan byte-per-byte dengan
   `storage/app` asli (`cmp`) — identik.
6. Basis data dan folder uji dihapus setelah verifikasi.

Uji otomatis (`tests/Feature/CadanganTest.php`) juga memulihkan `database.sql` ke
basis data SQLite baru dan memeriksa baris pengguna ada kembali, sehingga dump yang
rusak akan langsung menggagalkan tes.

## 8. Catatan operasional

- **Uji restore berkala.** Cadangan yang tidak pernah dipulihkan belum terbukti
  berguna. Lakukan sekali per kuartal di server uji.
- **Simpan salinan di luar server** (NAS atau object storage) karena cadangan di
  mesin yang sama ikut hilang bila disk rusak.
- **Enkripsi bila perlu.** Arsip memuat data surat; gunakan enkripsi disk atau
  `gpg` bila disimpan di media yang dipindah-pindahkan:
  `gpg -c cadangan-20261127-083113.tar.gz`.
- **Tanpa `mysqldump`.** Bila biner tidak ditemukan, dump dibuat lewat PDO
  (lebih lambat, hasil tetap dapat diimpor dengan `mysql`). Untuk basis data besar,
  pasang `mysqldump` dan isi `SISUMA_MYSQLDUMP_PATH`.
- **Cadangan berjalan bersamaan dengan pemakaian aplikasi** (mysqldump memakai
  `--single-transaction`), tetapi pemulihan harus dilakukan saat aplikasi
  dimatikan agar tidak ada data yang ditulis ke tengah proses.
