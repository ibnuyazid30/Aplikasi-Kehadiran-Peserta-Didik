/* Sistem Kehadiran Siswa - halaman Statistik (Admin): grafik Chart.js, urut tabel, PDF */
(function () {
    'use strict';

    var root = document.getElementById('statistik');
    if (!root || typeof window.Chart === 'undefined') {
        return;
    }

    var Chart = window.Chart;
    var urlData = root.getAttribute('data-url-data');
    var query = JSON.parse(root.getAttribute('data-query') || '{}');

    var WARNA = {
        hijau: '#198754', kuning: '#ffc107', merah: '#dc3545', biru: '#0d6efd',
        biruMuda: '#0dcaf0', abu: '#6c757d', ungu: '#6f42c1', oranye: '#fd7e14'
    };
    var WARNA_LABEL = { Rajin: WARNA.hijau, Cukup: WARNA.kuning, Kurang: WARNA.merah, '-': WARNA.abu };
    var WARNA_STATUS = { S: WARNA.biruMuda, I: WARNA.biru, A: WARNA.merah, D: WARNA.abu, C: WARNA.kuning };
    var NAMA_STATUS = { S: 'Sakit (hari)', I: 'Izin (hari)', A: 'Alpa (hari)', D: 'Dispensasi (hari)', C: 'Cabut (jam)' };

    Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    Chart.defaults.maintainAspectRatio = false;

    // Latar putih supaya PNG untuk PDF tidak transparan.
    var latarPutih = {
        id: 'latarPutih',
        beforeDraw: function (chart) {
            var ctx = chart.canvas.getContext('2d');
            ctx.save();
            ctx.globalCompositeOperation = 'destination-over';
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, chart.width, chart.height);
            ctx.restore();
        }
    };

    function urlDengan(base, tambahan) {
        var u = new URL(base, window.location.href);
        Object.keys(query).forEach(function (k) {
            if (query[k] !== null && query[k] !== '') {
                u.searchParams.set(k, query[k]);
            }
        });
        Object.keys(tambahan || {}).forEach(function (k) {
            u.searchParams.set(k, tambahan[k]);
        });
        return u.toString();
    }

    var cacheData = {};
    function ambil(jenis, tambahan) {
        var params = Object.assign({ jenis: jenis }, tambahan || {});
        var kunci = JSON.stringify(params);
        if (!cacheData[kunci]) {
            cacheData[kunci] = window.apiFetch(urlDengan(urlData, params)).catch(function (err) {
                delete cacheData[kunci];
                throw err;
            });
        }
        return cacheData[kunci];
    }

    var skalaPersen = { min: 0, max: 100, ticks: { callback: function (v) { return v + '%'; } } };
    function labelPersen(ctx) {
        var v = ctx.parsed && typeof ctx.parsed === 'object' ? (ctx.chart.options.indexAxis === 'y' ? ctx.parsed.x : ctx.parsed.y) : ctx.parsed;
        return (ctx.dataset.label ? ctx.dataset.label + ': ' : '') + (v === null || v === undefined ? '–' : String(v).replace('.', ',') + '%');
    }

    // ------------------------------------------------------------------
    // Konfigurasi tiap grafik (dipakai di layar dan untuk PDF)
    // ------------------------------------------------------------------

    var konfigurasi = {
        peringkat: function (d) {
            return {
                type: 'bar',
                data: {
                    labels: d.kelas.map(function (k) { return k.nama; }),
                    datasets: [{
                        label: 'Pengisian gabungan',
                        data: d.kelas.map(function (k) { return k.persen; }),
                        backgroundColor: d.kelas.map(function (k) { return WARNA_LABEL[k.label] || WARNA.abu; })
                    }]
                },
                options: {
                    indexAxis: 'y',
                    scales: { x: skalaPersen },
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: labelPersen } } }
                }
            };
        },
        tren_pengisian: function (d) {
            return {
                type: 'line',
                data: {
                    labels: d.tren.map(function (t) { return t.label; }),
                    datasets: [
                        { label: 'Gabungan', data: d.tren.map(function (t) { return t.persen; }), borderColor: WARNA.biru, backgroundColor: WARNA.biru, tension: 0.2 },
                        { label: 'Per jam', data: d.tren.map(function (t) { return t.persen_jam; }), borderColor: WARNA.ungu, backgroundColor: WARNA.ungu, borderDash: [4, 3], tension: 0.2 },
                        { label: 'Harian', data: d.tren.map(function (t) { return t.persen_har; }), borderColor: WARNA.oranye, backgroundColor: WARNA.oranye, borderDash: [2, 2], tension: 0.2 }
                    ]
                },
                options: { scales: { y: skalaPersen }, plugins: { tooltip: { callbacks: { label: labelPersen } } } }
            };
        },
        kehadiran: function (d) {
            return {
                type: 'bar',
                data: {
                    labels: d.kelas.map(function (k) { return k.nama; }),
                    datasets: [{ label: '% kehadiran', data: d.kelas.map(function (k) { return k.persen; }), backgroundColor: WARNA.hijau }]
                },
                options: { scales: { y: skalaPersen }, plugins: { legend: { display: false }, tooltip: { callbacks: { label: labelPersen } } } }
            };
        },
        tren_kehadiran: function (d) {
            return {
                type: 'line',
                data: {
                    labels: d.map(function (t) { return t.label; }),
                    datasets: [{ label: '% kehadiran', data: d.map(function (t) { return t.persen; }), borderColor: WARNA.hijau, backgroundColor: WARNA.hijau, tension: 0.2 }]
                },
                options: {
                    scales: { y: { suggestedMin: 80, max: 100, ticks: { callback: function (v) { return v + '%'; } } } },
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: labelPersen } } }
                }
            };
        },
        komposisi: function (d) {
            var kode = ['S', 'I', 'A', 'D', 'C'];
            return {
                type: 'doughnut',
                data: {
                    labels: kode.map(function (k) { return NAMA_STATUS[k]; }),
                    datasets: [{ data: kode.map(function (k) { return d.komposisi[k]; }), backgroundColor: kode.map(function (k) { return WARNA_STATUS[k]; }) }]
                },
                options: { plugins: { legend: { position: 'bottom' } } }
            };
        },
        pola_hari: function (d) {
            return {
                type: 'bar',
                data: {
                    labels: d.pola_hari.map(function (h) { return h.label; }),
                    datasets: [{ label: '% tidak hadir', data: d.pola_hari.map(function (h) { return h.persen; }), backgroundColor: WARNA.merah }]
                },
                options: {
                    scales: { y: { beginAtZero: true, ticks: { callback: function (v) { return v + '%'; } } } },
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: labelPersen } } }
                }
            };
        },
        pola_jam: function (d) {
            return {
                type: 'bar',
                data: {
                    labels: d.pola_jam.map(function (j) { return 'Jam ' + j.jam_ke; }),
                    datasets: [
                        { label: 'Cabut (C)', data: d.pola_jam.map(function (j) { return j.C; }), backgroundColor: WARNA.kuning },
                        { label: 'Alpa (A)', data: d.pola_jam.map(function (j) { return j.A; }), backgroundColor: WARNA.merah }
                    ]
                },
                options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
            };
        },
        tingkat: function (d) {
            return {
                type: 'bar',
                data: {
                    labels: d.tingkat.map(function (t) { return 'Tingkat ' + t.label; }),
                    datasets: [{ label: '% kehadiran', data: d.tingkat.map(function (t) { return t.persen; }), backgroundColor: WARNA.biru }]
                },
                options: { scales: { y: skalaPersen }, plugins: { legend: { display: false }, tooltip: { callbacks: { label: labelPersen } } } }
            };
        }
    };

    // Grafik: nama => [id canvas, sumber data]
    var GRAFIK = {
        peringkat: ['grafik-peringkat', 'keaktifan'],
        tren_pengisian: ['grafik-tren-pengisian', 'keaktifan'],
        kehadiran: ['grafik-kehadiran', 'absensi'],
        tren_kehadiran: ['grafik-tren-kehadiran', 'tren_kehadiran'],
        komposisi: ['grafik-komposisi', 'absensi'],
        pola_hari: ['grafik-pola-hari', 'absensi'],
        pola_jam: ['grafik-pola-jam', 'absensi'],
        tingkat: ['grafik-tingkat', 'absensi']
    };
    var TAB_GRAFIK = {
        keaktifan: ['peringkat', 'tren_pengisian'],
        absensi: ['kehadiran', 'tren_kehadiran', 'komposisi', 'pola_hari', 'pola_jam', 'tingkat']
    };

    var selectPeriode = root.querySelector('[data-periode-tren]');
    function periode() {
        return selectPeriode ? selectPeriode.value : 'minggu';
    }

    function dataUntuk(sumber) {
        if (sumber === 'tren_kehadiran') {
            return ambil('tren_kehadiran', { periode: periode() });
        }
        return ambil(sumber);
    }

    var tampil = {};
    function pesanGagal(canvas, err) {
        var p = document.createElement('div');
        p.className = 'alert alert-warning small mb-0';
        p.textContent = 'Grafik gagal dimuat: ' + err.message;
        canvas.parentNode.replaceChild(p, canvas);
    }

    function gambar(nama) {
        var info = GRAFIK[nama];
        var canvas = document.getElementById(info[0]);
        if (!canvas) {
            return Promise.resolve();
        }
        return dataUntuk(info[1]).then(function (d) {
            if (tampil[nama]) {
                tampil[nama].destroy();
            }
            tampil[nama] = new Chart(canvas, konfigurasi[nama](d));
        }).catch(function (err) {
            pesanGagal(canvas, err);
        });
    }

    var sudah = {};
    function initTab(tab) {
        if (sudah[tab]) {
            return;
        }
        sudah[tab] = true;
        (TAB_GRAFIK[tab] || []).forEach(gambar);
    }

    // Tab: lazy init + simpan tab aktif di filter & URL.
    var inputTab = document.querySelector('[data-tab-aktif]');
    root.querySelectorAll('[data-bs-toggle="tab"][data-tab]').forEach(function (btn) {
        btn.addEventListener('shown.bs.tab', function () {
            var tab = btn.getAttribute('data-tab');
            initTab(tab);
            if (inputTab) {
                inputTab.value = tab;
            }
            var u = new URL(window.location.href);
            u.searchParams.set('tab', tab);
            u.searchParams.delete('page');
            window.history.replaceState(null, '', u.toString());
        });
    });
    var aktif = root.querySelector('[data-bs-toggle="tab"][data-tab].active');
    initTab(aktif ? aktif.getAttribute('data-tab') : 'keaktifan');

    // Periode tren kehadiran.
    if (selectPeriode) {
        selectPeriode.addEventListener('change', function () {
            var csv = root.querySelector('[data-csv-tren]');
            if (csv) {
                var u = new URL(csv.href, window.location.href);
                u.searchParams.set('periode', periode());
                csv.href = u.toString();
            }
            if (sudah.absensi) {
                gambar('tren_kehadiran');
            }
        });
    }

    // ------------------------------------------------------------------
    // Urut tabel di sisi klien: table[data-urut] > thead th
    // ------------------------------------------------------------------
    root.querySelectorAll('table[data-urut]').forEach(function (table) {
        var ths = table.querySelectorAll('thead th');
        ths.forEach(function (th, idx) {
            th.classList.add('th-urut');
            th.setAttribute('role', 'button');
            th.setAttribute('tabindex', '0');
            th.setAttribute('aria-sort', 'none');
            var urut = function () {
                var tbody = table.tBodies[0];
                var rows = Array.prototype.slice.call(tbody.rows).filter(function (r) { return r.cells.length === ths.length; });
                if (rows.length < 2) {
                    return;
                }
                var naik = th.getAttribute('aria-sort') !== 'ascending';
                var angka = th.getAttribute('data-tipe') === 'angka';
                var nilai = function (row) {
                    var cell = row.cells[idx];
                    var v = cell.hasAttribute('data-nilai') ? cell.getAttribute('data-nilai') : cell.textContent.trim();
                    return angka ? parseFloat(v) : v.toLocaleLowerCase('id');
                };
                rows.sort(function (a, b) {
                    var x = nilai(a);
                    var y = nilai(b);
                    var hasil = angka ? x - y : x.localeCompare(y, 'id', { numeric: true });
                    return naik ? hasil : -hasil;
                });
                rows.forEach(function (r) { tbody.appendChild(r); });
                ths.forEach(function (o) { o.setAttribute('aria-sort', 'none'); });
                th.setAttribute('aria-sort', naik ? 'ascending' : 'descending');
            };
            th.addEventListener('click', urut);
            th.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    urut();
                }
            });
        });
    });

    // ------------------------------------------------------------------
    // Cetak PDF: gambar grafik di kanvas tersembunyi lalu kirim sebagai PNG.
    // ------------------------------------------------------------------
    // Data dimuat lebih dulu supaya grafik bisa dirender sinkron saat submit
    // (form target _blank harus dikirim langsung dari klik agar tidak diblokir popup blocker).
    var GRAFIK_PDF = ['peringkat', 'tren_pengisian', 'kehadiran', 'tren_kehadiran', 'komposisi'];
    var formPdf = document.querySelector('[data-form-pdf-statistik]');
    if (formPdf) {
        var siap = {};
        var muat = function (sumber) {
            return dataUntuk(sumber).then(function (d) {
                siap[sumber === 'tren_kehadiran' ? 'tren_kehadiran:' + periode() : sumber] = d;
            }).catch(function () { /* grafik ini dilewati di PDF */ });
        };
        ['keaktifan', 'absensi', 'tren_kehadiran'].forEach(muat);
        if (selectPeriode) {
            selectPeriode.addEventListener('change', function () { muat('tren_kehadiran'); });
        }

        formPdf.addEventListener('submit', function () {
            formPdf.querySelectorAll('input[name^="grafik["]').forEach(function (i) { i.remove(); });
            var wadah = document.createElement('div');
            wadah.style.cssText = 'position:fixed;left:-10000px;top:0;width:900px;';
            document.body.appendChild(wadah);
            GRAFIK_PDF.forEach(function (nama) {
                var sumber = GRAFIK[nama][1];
                var d = siap[sumber === 'tren_kehadiran' ? 'tren_kehadiran:' + periode() : sumber];
                if (!d) {
                    return;
                }
                try {
                    var cfg = konfigurasi[nama](d);
                    var tinggi = nama === 'peringkat' ? Math.max(220, 26 * (d.kelas || []).length + 60) : (nama === 'komposisi' ? 340 : 320);
                    var canvas = document.createElement('canvas');
                    canvas.width = 900;
                    canvas.height = Math.min(tinggi, 1200);
                    wadah.appendChild(canvas);
                    cfg.options = Object.assign({}, cfg.options, { responsive: false, animation: false, devicePixelRatio: 1 });
                    cfg.plugins = [latarPutih];
                    var chart = new Chart(canvas, cfg);
                    var url = chart.toBase64Image('image/png');
                    chart.destroy();
                    var input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'grafik[' + nama + ']';
                    input.value = url;
                    formPdf.appendChild(input);
                } catch (err) {
                    // Grafik yang gagal dilewati; PDF tetap memuat tabel.
                }
            });
            wadah.remove();
        });
    }
})();
