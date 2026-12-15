// Halaman Jam Pelajaran: "Salin ke" menyalin jumlah jam serta jam mulai/selesai
// satu hari ke hari lain di dalam form. Belum tersimpan sampai tombol Simpan ditekan;
// validasi tetap dilakukan server.
(function () {
    'use strict';

    var form = document.querySelector('form [data-salin-jam]');
    if (!form) { return; }
    form = form.closest('form');
    var info = document.getElementById('info-salin-jam');

    function enamHari() {
        var r = form.querySelector('input[name=hari_sekolah]:checked');
        return r !== null && r.value === '6';
    }

    function pilihJumlah(hari) {
        return form.querySelector('select[name="jumlah[' + hari + ']"]');
    }

    function namaHari(hari) {
        return pilihJumlah(hari).getAttribute('data-nama-hari');
    }

    function input(jenis, hari, ke) {
        return form.querySelector('input[name="' + jenis + '[' + hari + '][' + ke + ']"]');
    }

    function maksJam() {
        return pilihJumlah(1).options.length;
    }

    // Isi hari (jumlah + jam yang berlaku) sebagai teks untuk dibandingkan.
    function isi(hari) {
        var n = parseInt(pilihJumlah(hari).value, 10) || 0;
        var bagian = [n];
        for (var ke = 1; ke <= n; ke++) {
            bagian.push(input('mulai', hari, ke).value + '-' + input('selesai', hari, ke).value);
        }
        return bagian.join('|');
    }

    function kosong(hari) {
        var n = parseInt(pilihJumlah(hari).value, 10) || 0;
        for (var ke = 1; ke <= n; ke++) {
            if (input('mulai', hari, ke).value !== '' || input('selesai', hari, ke).value !== '') {
                return false;
            }
        }
        return true;
    }

    function salin(dari, ke) {
        var sumber = pilihJumlah(dari);
        var tujuan = pilihJumlah(ke);
        tujuan.value = sumber.value;
        for (var j = 1; j <= maksJam(); j++) {
            input('mulai', ke, j).value = input('mulai', dari, j).value;
            input('selesai', ke, j).value = input('selesai', dari, j).value;
        }
        // Perbarui baris yang tampil sesuai jumlah jam (ditangani app.js).
        tujuan.dispatchEvent(new Event('change'));
    }

    function tampilkanInfo(pesan) {
        info.textContent = pesan;
        info.classList.remove('d-none');
    }

    // Sabtu hanya bisa menjadi tujuan bila sekolah 6 hari.
    function perbaruiPilihan() {
        var enam = enamHari();
        form.querySelectorAll('[data-hanya-6-hari]').forEach(function (li) {
            li.classList.toggle('d-none', !enam);
        });
    }
    form.querySelectorAll('input[name=hari_sekolah]').forEach(function (r) {
        r.addEventListener('change', perbaruiPilihan);
    });
    perbaruiPilihan();

    form.addEventListener('click', function (ev) {
        var tombol = ev.target.closest('[data-salin-jam]');
        if (!tombol) { return; }
        var dari = parseInt(tombol.getAttribute('data-salin-jam'), 10);
        var batas = enamHari() ? 6 : 5;
        var tujuan = [];
        if (tombol.getAttribute('data-salin-ke') === 'semua') {
            for (var h = 1; h <= batas; h++) {
                if (h !== dari) { tujuan.push(h); }
            }
        } else {
            tujuan.push(parseInt(tombol.getAttribute('data-salin-ke'), 10));
        }

        var sumber = isi(dari);
        var ditimpa = tujuan.filter(function (h) { return !kosong(h) && isi(h) !== sumber; });
        if (ditimpa.length > 0
            && !window.confirm('Timpa jam ' + ditimpa.map(namaHari).join(', ') + ' dengan jam ' + namaHari(dari) + '?')) {
            return;
        }
        tujuan.forEach(function (h) { salin(dari, h); });
        tampilkanInfo('Jam ' + namaHari(dari) + ' disalin ke ' + tujuan.map(namaHari).join(', ')
            + '. Klik "Simpan Jam Pelajaran" untuk menyimpan.');
    });
})();
