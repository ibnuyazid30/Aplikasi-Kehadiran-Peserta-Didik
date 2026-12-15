/* Sistem Kehadiran Siswa - JavaScript umum (tanpa framework) */
(function () {
    'use strict';

    var meta = document.querySelector('meta[name="csrf-token"]');

    /**
     * fetch() yang otomatis menyertakan token CSRF dan penanda AJAX.
     * Dipakai oleh semua request AJAX (POST maupun GET JSON).
     */
    window.apiFetch = function (url, options) {
        options = options || {};
        var headers = new Headers(options.headers || {});
        headers.set('X-Requested-With', 'XMLHttpRequest');
        headers.set('Accept', 'application/json');
        if (meta) {
            headers.set('X-CSRF-Token', meta.getAttribute('content'));
        }
        options.headers = headers;
        options.credentials = 'same-origin';
        return fetch(url, options).then(function (response) {
            return response.json().catch(function () {
                return {};
            }).then(function (data) {
                if (!response.ok) {
                    var err = new Error(data.error || ('Permintaan gagal (' + response.status + ')'));
                    err.status = response.status;
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    };

    window.csrfToken = function () {
        return meta ? meta.getAttribute('content') : '';
    };

    // Tombol "Lihat" untuk menampilkan/menyembunyikan password.
    document.addEventListener('click', function (ev) {
        var btn = ev.target.closest('[data-toggle-password]');
        if (!btn) {
            return;
        }
        var input = document.querySelector(btn.getAttribute('data-toggle-password'));
        if (!input) {
            return;
        }
        var tampil = input.type === 'password';
        input.type = tampil ? 'text' : 'password';
        btn.textContent = tampil ? 'Sembunyikan' : 'Lihat';
    });

    // Konfirmasi sebelum aksi penting: <button data-confirm="Yakin?">
    document.addEventListener('submit', function (ev) {
        var submitter = ev.submitter || null;
        var pesan = (submitter && submitter.getAttribute('data-confirm')) || ev.target.getAttribute('data-confirm');
        if (pesan && !window.confirm(pesan)) {
            ev.preventDefault();
        }
    }, true);

    // Validasi sederhana field wajib: <form data-form-wajib novalidate>
    document.querySelectorAll('form[data-form-wajib]').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (!form.checkValidity()) {
                ev.preventDefault();
                ev.stopPropagation();
            }
            form.classList.add('was-validated');
        });
    });

    // Validasi form ganti password di sisi browser (server tetap memvalidasi ulang).
    document.querySelectorAll('form[data-form-password]').forEach(function (form) {
        var min = parseInt(form.getAttribute('data-min-length') || '5', 10);
        var lama = form.querySelector('[name="password_lama"]');
        var baru = form.querySelector('[name="password_baru"]');
        var ulang = form.querySelector('[name="konfirmasi_password"]');

        function tandai(input, pesan) {
            var fb = form.querySelector('[data-feedback-for="' + input.name + '"]');
            input.setCustomValidity(pesan);
            input.classList.toggle('is-invalid', pesan !== '');
            input.classList.toggle('is-valid', pesan === '' && input.value !== '');
            if (fb) {
                fb.textContent = pesan;
            }
        }

        function periksa() {
            var ok = true;
            if (lama) {
                var p0 = lama.value === '' ? 'Password lama wajib diisi.' : '';
                tandai(lama, p0);
                ok = ok && p0 === '';
            }
            var p1 = '';
            if (baru.value === '') {
                p1 = 'Password baru wajib diisi.';
            } else if (baru.value.length < min) {
                p1 = 'Password baru minimal ' + min + ' karakter.';
            }
            tandai(baru, p1);

            var p2 = '';
            if (ulang.value === '') {
                p2 = 'Ulangi password baru.';
            } else if (ulang.value !== baru.value) {
                p2 = 'Konfirmasi password tidak sama dengan password baru.';
            }
            tandai(ulang, p2);
            return ok && p1 === '' && p2 === '';
        }

        [baru, ulang].forEach(function (el) {
            el.addEventListener('input', function () {
                if (form.dataset.dicoba) {
                    periksa();
                }
            });
        });

        form.addEventListener('submit', function (ev) {
            form.dataset.dicoba = '1';
            if (!periksa()) {
                ev.preventDefault();
                ev.stopPropagation();
            }
        });
    });
})();
