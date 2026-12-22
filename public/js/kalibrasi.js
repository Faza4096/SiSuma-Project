/*
 * Penanda posisi isian dan alat kalibrasi pada halaman uji.
 *
 * 1. Penanda: setiap elemen ber-atribut data-ukur di dalam area cetak diberi
 *    kotak putus-putus dan keterangan koordinat x/y (mm) dari pojok kiri-atas
 *    kertas, diukur dari tata letak yang sedang tampil.
 * 2. Pembanding: gambar scan/foto form fisik menjadi latar kertas dan
 *    disimpan di peramban (localStorage); tidak ikut tercetak.
 * 3. Pratinjau: penggeser X/Y, jarak baris, dan ukuran teks, ditambah geser
 *    bebas tiap isian dengan menyeretnya di atas kertas.
 *
 * Dipasang dari berkas sendiri karena CSP halaman hanya mengizinkan script
 * dari origin sendiri (tanpa handler sebaris).
 */
(function () {
    'use strict';

    var KUNCI_GAMBAR = 'sisuma.kalibrasi.pembanding';
    var KUNCI_ATRIBUT = 'sisuma.kalibrasi.pembanding.atribut';
    var BATAS_GESER = 40;

    function bulat(nilai) {
        return Math.round(nilai * 100) / 100;
    }

    function angka(nilai) {
        return bulat(nilai).toString().replace('.', ',');
    }

    function baca(masukan, cadangan) {
        var nilai = masukan ? parseFloat(masukan.value) : NaN;
        return isFinite(nilai) ? nilai : cadangan;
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

        lapis.textContent = '';

        Array.prototype.forEach.call(area.querySelectorAll('[data-ukur]'), function (sel) {
            var kotak = sel.getBoundingClientRect();

            if (!kotak.width || !kotak.height) {
                return;
            }

            var kiri = (kotak.left - kotakArea.left) / skala;
            var atas = (kotak.top - kotakArea.top) / skala;

            var bingkai = document.createElement('span');
            bingkai.className = 'kal-kotak';
            bingkai.style.left = kiri + 'mm';
            bingkai.style.top = atas + 'mm';
            bingkai.style.width = (kotak.width / skala) + 'mm';
            bingkai.style.height = (kotak.height / skala) + 'mm';
            lapis.appendChild(bingkai);

            var teks = document.createElement('span');
            teks.className = 'kal-teks';
            teks.style.left = Math.max(0, kiri) + 'mm';
            teks.style.top = Math.max(0, atas - 0.4) + 'mm';
            teks.style.transform = 'translateY(-100%)';
            teks.textContent = (sel.getAttribute('data-ukur') || 'Isian')
                + ' · x ' + angka(kiriMm + kiri)
                + ' · y ' + angka(atasMm + (kotak.bottom - kotakArea.top) / skala) + ' mm';
            lapis.appendChild(teks);
        });
    }

    function siapkanPembanding() {
        var lapis = document.querySelector('[data-kalibrasi-pembanding]');
        var gambar = document.querySelector('[data-kalibrasi-pembanding-gambar]');
        var berkas = document.querySelector('[data-kalibrasi-berkas]');
        var opasitas = document.querySelector('[data-kalibrasi-opasitas]');
        var nilaiOpasitas = document.querySelector('[data-kalibrasi-nilai-opasitas]');
        var putar = document.querySelector('[data-kalibrasi-putar]');
        var nilaiPutar = document.querySelector('[data-kalibrasi-nilai-putar]');
        var fotoX = document.querySelector('[data-kalibrasi-foto-x]');
        var nilaiFotoX = document.querySelector('[data-kalibrasi-nilai-foto-x]');
        var fotoY = document.querySelector('[data-kalibrasi-foto-y]');
        var nilaiFotoY = document.querySelector('[data-kalibrasi-nilai-foto-y]');
        var skalaFoto = document.querySelector('[data-kalibrasi-skala]');
        var nilaiSkalaFoto = document.querySelector('[data-kalibrasi-nilai-skala]');
        var resetFoto = document.querySelector('[data-kalibrasi-reset-foto]');
        var hapus = document.querySelector('[data-kalibrasi-hapus]');

        if (!lapis || !gambar || !berkas) {
            return;
        }

        function aturOpasitas() {
            var persen = parseFloat(opasitas && opasitas.value) || 55;

            gambar.style.opacity = (persen / 100).toFixed(2);

            if (nilaiOpasitas) {
                nilaiOpasitas.textContent = Math.round(persen) + '%';
            }
        }

        // Putar (derajat), geser (mm), dan skala (%) foto pembanding; hanya di layar.
        function aturAtribut(simpan) {
            var derajat = baca(putar, 0);
            var gx = baca(fotoX, 0);
            var gy = baca(fotoY, 0);
            var skala = Math.max(100, baca(skalaFoto, 100));

            gambar.style.transform = 'translate(' + gx + 'mm, ' + gy + 'mm) rotate(' + derajat
                + 'deg) scale(' + (skala / 100) + ')';

            if (nilaiPutar) { nilaiPutar.textContent = angka(derajat) + '°'; }
            if (nilaiFotoX) { nilaiFotoX.textContent = angka(gx) + ' mm'; }
            if (nilaiFotoY) { nilaiFotoY.textContent = angka(gy) + ' mm'; }
            if (nilaiSkalaFoto) { nilaiSkalaFoto.textContent = Math.round(skala) + '%'; }

            if (simpan) {
                try {
                    window.localStorage.setItem(KUNCI_ATRIBUT, JSON.stringify({
                        putar: derajat, x: gx, y: gy, skala: skala
                    }));
                } catch (e) {
                    // Penyimpanan peramban tidak tersedia; cukup tampil di layar.
                }
            }
        }

        function muatAtribut() {
            var data = null;

            try {
                data = JSON.parse(window.localStorage.getItem(KUNCI_ATRIBUT) || 'null');
            } catch (e) {
                data = null;
            }

            if (data && typeof data === 'object') {
                if (putar) { putar.value = data.putar || 0; }
                if (fotoX) { fotoX.value = data.x || 0; }
                if (fotoY) { fotoY.value = data.y || 0; }
                if (skalaFoto) { skalaFoto.value = data.skala || 100; }
            }

            aturAtribut(false);
        }

        function tampilkan(data) {
            if (!data) {
                lapis.hidden = true;
                gambar.style.backgroundImage = '';
                return;
            }

            gambar.style.backgroundImage = 'url("' + data + '")';
            lapis.hidden = false;
            aturOpasitas();
        }

        if (opasitas) {
            opasitas.addEventListener('input', aturOpasitas);
        }

        [putar, fotoX, fotoY, skalaFoto].forEach(function (masukan) {
            if (masukan) {
                masukan.addEventListener('input', function () {
                    aturAtribut(true);
                });
            }
        });

        if (resetFoto) {
            resetFoto.addEventListener('click', function () {
                if (putar) { putar.value = 0; }
                if (fotoX) { fotoX.value = 0; }
                if (fotoY) { fotoY.value = 0; }
                if (skalaFoto) { skalaFoto.value = 100; }
                aturAtribut(true);
            });
        }

        berkas.addEventListener('change', function () {
            var file = berkas.files && berkas.files[0];

            if (!file) {
                return;
            }

            if (file.size > 4 * 1024 * 1024) {
                window.alert('Ukuran gambar melebihi 4 MB. Perkecil gambar lalu coba lagi.');
                berkas.value = '';
                return;
            }

            var pembaca = new FileReader();

            pembaca.onload = function () {
                var data = String(pembaca.result);

                try {
                    window.localStorage.setItem(KUNCI_GAMBAR, data);
                } catch (e) {
                    window.alert('Gambar terlalu besar untuk disimpan di peramban ini. Gambar tetap tampil sampai halaman ditutup.');
                }

                tampilkan(data);
            };

            pembaca.readAsDataURL(file);
        });

        if (hapus) {
            hapus.addEventListener('click', function () {
                try {
                    window.localStorage.removeItem(KUNCI_GAMBAR);
                } catch (e) {
                    // Penyimpanan peramban tidak tersedia; cukup sembunyikan gambar.
                }

                berkas.value = '';
                tampilkan(null);
            });
        }

        try {
            muatAtribut();
            tampilkan(window.localStorage.getItem(KUNCI_GAMBAR));
        } catch (e) {
            tampilkan(null);
        }
    }

    function siapkanKontrol() {
        var kertas = document.querySelector('[data-kalibrasi-kertas]');
        var area = document.querySelector('[data-kalibrasi-area]');
        var lapis = document.querySelector('[data-kalibrasi-penanda]');
        var x = document.querySelector('[data-kalibrasi-x]');
        var y = document.querySelector('[data-kalibrasi-y]');
        var baris = document.querySelector('[data-kalibrasi-baris]');
        var ukuran = document.querySelector('[data-kalibrasi-ukuran]');
        var tanda = document.querySelector('[data-kalibrasi-tanda]');
        var masukanPosisi = document.querySelector('[data-kalibrasi-posisi]');
        var reset = document.querySelector('[data-kalibrasi-reset]');

        if (!kertas || !area || !x || !y || !baris) {
            return;
        }

        // Margin dasar kertas (mm) datang dari server lewat data-* agar aturannya
        // tetap satu sumber dengan PengaturanInstansi::marginKartu().
        var dasarKiri = parseFloat(kertas.dataset.dasarKiri) || 10;
        var dasarKanan = parseFloat(kertas.dataset.dasarKanan) || 8;
        var dasarAtas = parseFloat(kertas.dataset.dasarAtas) || 10;
        var dasarBawah = parseFloat(kertas.dataset.dasarBawah) || 10;

        var keluaran = {
            x: document.querySelector('[data-kalibrasi-nilai-x]'),
            y: document.querySelector('[data-kalibrasi-nilai-y]'),
            baris: document.querySelector('[data-kalibrasi-nilai-baris]'),
            ukuran: document.querySelector('[data-kalibrasi-nilai-ukuran]')
        };

        var isian = Array.prototype.slice.call(kertas.querySelectorAll('[data-isian]'));

        // Geseran bebas per isian (mm), kunci = data-isian.
        var posisi = {};

        try {
            posisi = JSON.parse((masukanPosisi && masukanPosisi.value) || '{}') || {};
        } catch (e) {
            posisi = {};
        }

        function simpanPosisi() {
            if (!masukanPosisi) {
                return;
            }

            var bersih = {};

            Object.keys(posisi).forEach(function (kunci) {
                var p = posisi[kunci];

                if (p && (p.x || p.y)) {
                    bersih[kunci] = { x: bulat(p.x), y: bulat(p.y) };
                }
            });

            masukanPosisi.value = JSON.stringify(bersih);
        }

        function pasangPosisi() {
            isian.forEach(function (el) {
                var kunci = el.getAttribute('data-isian');
                var p = posisi[kunci] || { x: 0, y: 0 };

                el.style.position = 'relative';
                el.style.left = p.x ? p.x + 'mm' : '';
                el.style.top = p.y ? p.y + 'mm' : '';
            });
        }

        function terapkan() {
            var gx = baca(x, 0);
            var gy = baca(y, 0);
            var jarak = baca(baris, 7);
            var teks = baca(ukuran, 10);

            // Geseran menggeser area isian tanpa mengubah ukuran area cetak.
            kertas.style.padding = (dasarAtas + gy) + 'mm '
                + (dasarKanan - gx) + 'mm '
                + (dasarBawah - gy) + 'mm '
                + (dasarKiri + gx) + 'mm';

            area.setAttribute('data-kiri-mm', String(dasarKiri + gx));
            area.setAttribute('data-atas-mm', String(dasarAtas + gy));

            var garisBaris = Math.max(0.5, jarak - 0.6).toFixed(2) + 'mm';

            Array.prototype.forEach.call(kertas.querySelectorAll('.kd-data td.kd-val-col'), function (td) {
                td.style.lineHeight = garisBaris;
            });

            // Ukuran teks isian: semua isian yang tercetak di mode blanko.
            Array.prototype.forEach.call(
                kertas.querySelectorAll('.kd-val, .kd-val-col, .kd-instruksi, .kd-unit'),
                function (el) {
                    el.style.fontSize = teks + 'pt';
                }
            );

            if (keluaran.x) { keluaran.x.textContent = angka(gx) + ' mm'; }
            if (keluaran.y) { keluaran.y.textContent = angka(gy) + ' mm'; }
            if (keluaran.baris) { keluaran.baris.textContent = angka(jarak) + ' mm'; }
            if (keluaran.ukuran) { keluaran.ukuran.textContent = angka(teks) + ' pt'; }

            gambarPenanda();
        }

        function terapkanSemua() {
            pasangPosisi();
            terapkan();
        }

        [x, y, baris, ukuran].forEach(function (masukan) {
            if (masukan) {
                masukan.addEventListener('input', terapkan);
            }
        });

        // Seret isian bebas di atas kertas; jarak layar dikonversi ke mm.
        isian.forEach(function (el) {
            var seret = null;

            el.addEventListener('pointerdown', function (e) {
                if (e.button) {
                    return;
                }

                var kunci = el.getAttribute('data-isian');
                var awal = posisi[kunci] || { x: 0, y: 0 };
                var kotak = area.getBoundingClientRect();
                var lebarMm = parseFloat(area.getAttribute('data-lebar-mm')) || 145;
                var skala = kotak.width / lebarMm;

                if (!skala || !isFinite(skala)) {
                    return;
                }

                seret = {
                    kunci: kunci,
                    x0: e.clientX,
                    y0: e.clientY,
                    ax: awal.x || 0,
                    ay: awal.y || 0,
                    skala: skala
                };

                if (el.setPointerCapture) {
                    try {
                        el.setPointerCapture(e.pointerId);
                    } catch (galat) {
                        // Pointer sintetis atau sudah lepas; seret tetap jalan.
                    }
                }

                e.preventDefault();
            });

            el.addEventListener('pointermove', function (e) {
                if (!seret) {
                    return;
                }

                var gx = Math.min(BATAS_GESER, Math.max(-BATAS_GESER, bulat(seret.ax + (e.clientX - seret.x0) / seret.skala)));
                var gy = Math.min(BATAS_GESER, Math.max(-BATAS_GESER, bulat(seret.ay + (e.clientY - seret.y0) / seret.skala)));

                posisi[seret.kunci] = { x: gx, y: gy };
                el.style.left = gx ? gx + 'mm' : '';
                el.style.top = gy ? gy + 'mm' : '';
                simpanPosisi();
                gambarPenanda();
            });

            function lepas(e) {
                if (!seret) {
                    return;
                }

                if (el.releasePointerCapture && e.pointerId !== undefined) {
                    try {
                        el.releasePointerCapture(e.pointerId);
                    } catch (galat) {
                        // Penangkapan pointer mungkin sudah lepas; abaikan.
                    }
                }

                seret = null;
            }

            el.addEventListener('pointerup', lepas);
            el.addEventListener('pointercancel', lepas);
        });

        if (reset) {
            reset.addEventListener('click', function () {
                posisi = {};
                simpanPosisi();
                terapkanSemua();
            });
        }

        if (tanda && lapis) {
            tanda.addEventListener('change', function () {
                lapis.style.display = tanda.checked ? '' : 'none';
            });
        }

        terapkanSemua();
    }

    function mulai() {
        gambarPenanda();
        siapkanPembanding();
        siapkanKontrol();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', mulai);
    } else {
        mulai();
    }
})();
