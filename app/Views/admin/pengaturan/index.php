<?php
/**
 * @var array<string, ?string> $p
 * @var list<string> $zonaWaktu
 */

use App\Services\PeringatanService;

$errors = form_errors();
$v = static fn (string $key) => (string) old($key, (string) ($p[$key] ?? ''));
$adaPwGuru = ($p['password_default_guru_hash'] ?? '') !== '';
$adaPwSek = ($p['password_default_sekretaris_hash'] ?? '') !== '';
$logo = (string) ($p['logo_sekolah'] ?? '');
$logoPemda = (string) ($p['logo_pemda'] ?? '');
?>
<h1 class="h4 mb-3">Pengaturan Sekolah</h1>
<form method="post" action="<?= e(url('/admin/pengaturan')) ?>" enctype="multipart/form-data" novalidate data-form-wajib>
    <?= csrf_field() ?>
    <div class="row g-3">
        <div class="col-12 col-xl-6">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                    <span>Identitas Sekolah &amp; Kop Cetak</span>
                    <a href="<?= e(url('/admin/pengaturan/kop')) ?>" target="_blank" rel="noopener"
                       class="btn btn-sm btn-outline-secondary">Pratinjau Kop (PDF)</a>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label for="kop_instansi" class="form-label">Baris Instansi di Atas Nama Sekolah</label>
                        <textarea id="kop_instansi" name="kop_instansi" rows="2" maxlength="500"
                                  placeholder="PEMERINTAH PROVINSI ...&#10;DINAS PENDIDIKAN"
                                  class="form-control<?= invalid($errors, 'kop_instansi') ?>"><?= e($v('kop_instansi')) ?></textarea>
                        <div class="form-text">Satu baris per baris kop (maks. 5 baris), boleh dikosongkan.</div>
                        <?= feedback($errors, 'kop_instansi') ?>
                    </div>
                    <div class="mb-3">
                        <label for="nama_sekolah" class="form-label">Nama Sekolah <span class="text-danger">*</span></label>
                        <input type="text" id="nama_sekolah" name="nama_sekolah" maxlength="150" required
                               class="form-control<?= invalid($errors, 'nama_sekolah') ?>" value="<?= e($v('nama_sekolah')) ?>">
                        <?= feedback($errors, 'nama_sekolah') ?>
                    </div>
                    <div class="mb-3">
                        <label for="alamat_sekolah" class="form-label">Alamat</label>
                        <textarea id="alamat_sekolah" name="alamat_sekolah" rows="4" maxlength="500"
                                  placeholder="Jalan ..., Kelurahan ...&#10;Kecamatan ..., Kota ... Kode Pos&#10;Telp. ...&#10;Pos-el: ..., Laman: ..."
                                  class="form-control<?= invalid($errors, 'alamat_sekolah') ?>"><?= e($v('alamat_sekolah')) ?></textarea>
                        <div class="form-text">Satu baris per baris kop (maks. 5 baris): alamat, telepon, pos-el, laman.</div>
                        <?= feedback($errors, 'alamat_sekolah') ?>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-12 col-md-7">
                            <label for="kepala_sekolah_nama" class="form-label">Nama Kepala Sekolah</label>
                            <input type="text" id="kepala_sekolah_nama" name="kepala_sekolah_nama" maxlength="100"
                                   class="form-control<?= invalid($errors, 'kepala_sekolah_nama') ?>" value="<?= e($v('kepala_sekolah_nama')) ?>">
                            <?= feedback($errors, 'kepala_sekolah_nama') ?>
                        </div>
                        <div class="col-12 col-md-5">
                            <label for="kepala_sekolah_nip" class="form-label">NIP Kepala Sekolah</label>
                            <input type="text" id="kepala_sekolah_nip" name="kepala_sekolah_nip" maxlength="18" inputmode="numeric"
                                   class="form-control<?= invalid($errors, 'kepala_sekolah_nip') ?>" value="<?= e($v('kepala_sekolah_nip')) ?>">
                            <?= feedback($errors, 'kepala_sekolah_nip') ?>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="logo_pemda" class="form-label">Logo Pemerintah Daerah (kiri kop)</label>
                        <?php if ($logoPemda !== ''): ?>
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <img src="<?= e(url('/admin/pengaturan/logo-pemda')) ?>" alt="Logo pemerintah daerah" class="border rounded" style="max-height:64px;max-width:120px">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="hapus_logo_pemda" value="1" id="hapus_logo_pemda">
                                    <label class="form-check-label small" for="hapus_logo_pemda">Hapus logo</label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="logo_pemda" name="logo_pemda" accept="image/png,image/jpeg"
                               class="form-control<?= invalid($errors, 'logo_pemda') ?>">
                        <div class="form-text">PNG atau JPG, maksimal 1 MB. Boleh dikosongkan.</div>
                        <?= feedback($errors, 'logo_pemda') ?>
                    </div>
                    <div class="mb-1">
                        <label for="logo" class="form-label">Logo Sekolah (kanan kop)</label>
                        <?php if ($logo !== ''): ?>
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <img src="<?= e(url('/logo')) ?>" alt="Logo sekolah" class="border rounded" style="max-height:64px;max-width:120px">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="hapus_logo" value="1" id="hapus_logo">
                                    <label class="form-check-label small" for="hapus_logo">Hapus logo</label>
                                </div>
                            </div>
                        <?php endif; ?>
                        <input type="file" id="logo" name="logo" accept="image/png,image/jpeg"
                               class="form-control<?= invalid($errors, 'logo') ?>">
                        <div class="form-text">PNG atau JPG, maksimal 1 MB. Dipakai di kop cetakan PDF.</div>
                        <?= feedback($errors, 'logo') ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-xl-6">
            <div class="card shadow-sm mb-3">
                <div class="card-header fw-semibold">Aturan Kehadiran</div>
                <div class="card-body">
                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <label for="zona_waktu" class="form-label">Zona Waktu</label>
                            <select id="zona_waktu" name="zona_waktu" class="form-select<?= invalid($errors, 'zona_waktu') ?>">
                                <?php foreach ($zonaWaktu as $z): ?>
                                    <option value="<?= e($z) ?>"<?= selected($v('zona_waktu') ?: 'Asia/Jakarta', $z) ?>><?= e($z) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">WIB: Asia/Jakarta, WITA: Asia/Makassar, WIT: Asia/Jayapura.</div>
                            <?= feedback($errors, 'zona_waktu') ?>
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="batas_edit_hari" class="form-label">Batas Edit Guru Mapel (hari)</label>
                            <input type="number" id="batas_edit_hari" name="batas_edit_hari" min="0" max="60" required
                                   class="form-control<?= invalid($errors, 'batas_edit_hari') ?>" value="<?= e($v('batas_edit_hari')) ?>">
                            <div class="form-text">Berapa hari ke belakang Guru Mapel masih boleh mengisi/mengubah kehadiran.</div>
                            <?= feedback($errors, 'batas_edit_hari') ?>
                        </div>
                        <div class="col-6">
                            <label for="ambang_rajin" class="form-label">Ambang Rajin (%)</label>
                            <input type="number" id="ambang_rajin" name="ambang_rajin" min="1" max="100" required
                                   class="form-control<?= invalid($errors, 'ambang_rajin') ?>" value="<?= e($v('ambang_rajin')) ?>">
                            <?= feedback($errors, 'ambang_rajin') ?>
                        </div>
                        <div class="col-6">
                            <label for="ambang_cukup" class="form-label">Ambang Cukup (%)</label>
                            <input type="number" id="ambang_cukup" name="ambang_cukup" min="0" max="99" required
                                   class="form-control<?= invalid($errors, 'ambang_cukup') ?>" value="<?= e($v('ambang_cukup')) ?>">
                            <?= feedback($errors, 'ambang_cukup') ?>
                        </div>
                        <div class="col-12 small text-muted">
                            Kategori: Rajin &ge; ambang Rajin; Cukup &ge; ambang Cukup; selain itu Kurang.
                        </div>
                        <div class="col-6">
                            <label for="batas_alpa_hari" class="form-label">Batas Alpa (hari)</label>
                            <input type="number" id="batas_alpa_hari" name="batas_alpa_hari" min="0" max="<?= PeringatanService::HARI ?>" required
                                   class="form-control<?= invalid($errors, 'batas_alpa_hari') ?>" value="<?= e($v('batas_alpa_hari')) ?>">
                            <?= feedback($errors, 'batas_alpa_hari') ?>
                        </div>
                        <div class="col-6">
                            <label for="batas_cabut_jam" class="form-label">Batas Cabut (jam)</label>
                            <input type="number" id="batas_cabut_jam" name="batas_cabut_jam" min="0" max="100" required
                                   class="form-control<?= invalid($errors, 'batas_cabut_jam') ?>" value="<?= e($v('batas_cabut_jam')) ?>">
                            <?= feedback($errors, 'batas_cabut_jam') ?>
                        </div>
                        <div class="col-12 small text-muted">
                            Siswa yang mencapai salah satu batas dalam <?= PeringatanService::HARI ?> hari terakhir tampil di Beranda Wali Kelas dan Admin.
                            Isi 0 untuk mematikan.
                        </div>
                    </div>
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-header fw-semibold">Password Default</div>
                <div class="card-body">
                    <p class="small text-muted">Dipakai untuk akun baru dan reset password. Disimpan dalam bentuk hash; kosongkan bila tidak ingin mengubah.</p>
                    <?php foreach (['password_default_guru' => ['Password Default Guru', $adaPwGuru], 'password_default_sekretaris' => ['Password Default Sekretaris', $adaPwSek]] as $name => [$label, $ada]): ?>
                        <div class="mb-3">
                            <label for="<?= e($name) ?>" class="form-label"><?= e($label) ?>
                                <?php if ($ada): ?>
                                    <span class="badge text-bg-success">Sudah diatur</span>
                                <?php else: ?>
                                    <span class="badge text-bg-warning">Belum diatur</span>
                                <?php endif; ?>
                            </label>
                            <div class="input-group has-validation">
                                <input type="password" id="<?= e($name) ?>" name="<?= e($name) ?>" autocomplete="new-password"
                                       class="form-control<?= invalid($errors, $name) ?>"<?= $ada ? '' : ' required' ?>
                                       placeholder="<?= $ada ? 'Kosongkan bila tidak diubah' : 'Wajib diisi' ?>">
                                <button class="btn btn-outline-secondary" type="button" data-toggle-password="#<?= e($name) ?>">Lihat</button>
                            </div>
                            <?= feedback($errors, $name) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <div class="mt-3">
        <button class="btn btn-primary">Simpan Pengaturan</button>
    </div>
</form>
