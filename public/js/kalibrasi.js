/*
 * Penanda posisi isian pada halaman uji kalibrasi.
 *
 * Setiap elemen ber-atribut data-ukur di dalam area cetak diberi kotak
 * putus-putus dan keterangan koordinat x/y (mm) dari pojok kiri-atas kertas.
 * Koordinat diukur dari tata letak yang sedang tampil, lalu dikonversi ke mm
 * memakai lebar area cetak yang diketahui (145 mm), sehingga hasilnya tetap
 * benar walau peramban di-zoom. Penanda ditempatkan dengan satuan mm, jadi
 * posisinya sama saat dicetak.
 *
 * Dipasang dari berkas sendiri karena CSP halaman hanya mengizinkan script
 * dari origin sendiri (tanpa handler sebaris).
 */
(function () {
    'use strict';

    function angkaMm(nilai) {
        return (Math.round(nilai * 10) / 10).toFixed(1).replace('.', ',');
    }

    function gambarPenanda() {
        var area = document.querySelector('[data-kalibrasi-area]');
        var lapis = document.querySelector('[data-kalibrasi-penanda]');

        if (!area || !lapis) {
            return;
        }

        var lebarMm = parseFloat(area.getAttribute('data-lebar-mm')) || 145;
        var kiriMm = parseFloat(area.getAttribute('data-kiri-mm')) || 10;
        var atasMm = parseFloat(area.getAttribute('data-atas-mm')) || 10;

        var kotakArea = area.getBoundingClientRect();
        var skala = kotakArea.width / lebarMm;

        if (!skala || !isFinite(skala)) {
            return;
        }

        var kolom = area.querySelectorAll('[data-ukur]');

        lapis.textContent = '';

        Array.prototype.forEach.call(kolom, function (sel) {
            var kotak = sel.getBoundingClientRect();

            if (!kotak.width || !kotak.height) {
                return;
            }

            var kiri = (kotak.left - kotakArea.left) / skala;
            var atas = (kotak.top - kotakArea.top) / skala;
            var lebar = kotak.width / skala;
            var tinggi = kotak.height / skala;

            var nama = sel.getAttribute('data-ukur') || 'Isian';
            var x = kiriMm + kiri;
            var y = atasMm + (kotak.bottom - kotakArea.top) / skala;

            var bingkai = document.createElement('span');
            bingkai.className = 'kal-kotak';
            bingkai.style.left = kiri + 'mm';
            bingkai.style.top = atas + 'mm';
            bingkai.style.width = lebar + 'mm';
            bingkai.style.height = tinggi + 'mm';
            lapis.appendChild(bingkai);

            var teks = document.createElement('span');
            teks.className = 'kal-teks';
            teks.style.left = Math.max(0, kiri) + 'mm';
            teks.style.top = Math.max(0, atas - 0.4) + 'mm';
            teks.style.transform = 'translateY(-100%)';
            teks.textContent = nama + ' · x ' + angkaMm(x) + ' · y ' + angkaMm(y) + ' mm';
            lapis.appendChild(teks);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', gambarPenanda);
    } else {
        gambarPenanda();
    }
})();
