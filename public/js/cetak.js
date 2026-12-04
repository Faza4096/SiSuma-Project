/**
 * Tombol cetak untuk halaman pratinjau (kartu register, isian blanko, uji
 * kalibrasi, laporan, berita acara).
 *
 * Dipasang lewat event listener, bukan atribut onclick sebaris: CSP aplikasi
 * hanya mengizinkan script dari origin sendiri ('self'), sehingga handler
 * sebaris diblokir peramban dan tombol Cetak tidak bereaksi sama sekali.
 */
document.addEventListener('click', function (event) {
    var tombol = event.target.closest('[data-cetak]');

    if (!tombol) {
        return;
    }

    event.preventDefault();
    window.print();
});
