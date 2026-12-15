<?php
/**
 * Grid jadwal satu kelas (hari x jam ke-n -> mapel + guru), dipakai Admin, Wali Kelas, dan Guru Mapel.
 *
 * @var string  $aksi          URL POST penyimpanan
 * @var array   $kelasRow
 * @var array<int, array<int, array>> $perHari
 * @var array<string, array> $grid    jadwal "rencana" (berlaku pada $mode['acuan'])
 * @var array<string, array> $kini    jadwal yang berlaku hari ini (mode mingguan)
 * @var array   $mode          hasil Jadwal::mode()
 * @var array<string, string> $bentrok
 * @var list<array> $pasangan  pasangan mapel-guru yang boleh dipilih
 * @var array<string, string> $errors
 * @var mixed   $input         isian sebelumnya (flash) atau null
 * @var bool    $bacaSaja      semester arsip: tanpa tombol simpan
 * @var ?int    $hanyaGuruId   null = semua slot bisa diubah; selain itu hanya slot kosong / milik guru ini
 * @var string  $keterangan    teks bantuan di samping tombol simpan
 * @var ?list<int> $guruAktifIds guru aktif yang mengampu mapel (bawaan: dari $pasangan)
 */

$hariList = array_keys($perHari);
$maksJam = $perHari === [] ? 0 : max(array_map('count', $perHari));
$hanyaGuruId = $hanyaGuruId ?? null;
$guruDiPasangan = $guruAktifIds ?? array_map('intval', array_column($pasangan, 'guru_id'));
$mingguan = $mode['mode'] === 'mingguan';
$kini = $mingguan ? $kini : $grid;
$bacaSaja = $bacaSaja || $mode['tutup'];
$tglMulai = $mingguan ? tanggal_indo($mode['mulai']) : '';
$tglMinggu = $mingguan ? tanggal_indo((new DateTimeImmutable($mode['mulai']))->modify('-1 day')->format('Y-m-d')) : '';
?>
<?php if ($mode['mode'] === 'mingguan' && !$mode['tutup']): ?>
    <div class="alert alert-info small">
        <strong>Semester sedang berjalan.</strong> Perubahan jadwal berlaku mulai <strong>Senin, <?= e($tglMulai) ?></strong>;
        minggu ini tetap memakai jadwal lama sampai Minggu, <?= e($tglMinggu) ?>. Data kehadiran yang sudah diisi tetap tersimpan.
        Slot yang belum pernah diisi kehadirannya langsung berubah.
        Perubahan yang belum berlaku bisa diubah lagi, atau dibatalkan dengan memilih kembali isi minggu ini.
    </div>
<?php elseif ($mode['mode'] === 'mingguan'): ?>
    <div class="alert alert-warning small">Semester berakhir sebelum Senin depan, sehingga jadwal tidak bisa diubah lagi.</div>
<?php endif; ?>
<?php if ($errors !== []): ?>
    <div class="alert alert-danger">
        <?php if (!isset($errors['_'])): ?><strong>Slot bermasalah:</strong><?php endif; ?>
        <ul class="mb-0"><?php foreach ($errors as $pesan): ?><li><?= e($pesan) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>
<form method="post" action="<?= e($aksi) ?>">
    <?= csrf_field() ?>
    <fieldset<?= $bacaSaja ? ' disabled' : '' ?>>
    <div class="card shadow-sm mb-3">
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0 tabel-jadwal">
                <thead class="table-light">
                <tr>
                    <th class="text-center" style="width:4rem">Jam</th>
                    <?php foreach ($hariList as $hari): ?>
                        <th class="text-center" style="min-width:11rem"><?= e(nama_hari($hari)) ?></th>
                    <?php endforeach; ?>
                </tr>
                </thead>
                <tbody>
                <?php for ($ke = 1; $ke <= $maksJam; $ke++): ?>
                    <tr>
                        <th class="text-center"><?= $ke ?></th>
                        <?php foreach ($hariList as $hari):
                            $key = $hari . '-' . $ke;
                            $jam = $perHari[$hari][$ke] ?? null;
                            $ada = $grid[$key] ?? null;
                            $sekarang = $kini[$key] ?? null;
                            $berubah = $mingguan && ($sekarang['id'] ?? null) !== ($ada['id'] ?? null);
                            ?>
                            <?php if ($jam === null): ?>
                                <td class="bg-body-secondary text-center text-muted small">&mdash;</td>
                                <?php continue; ?>
                            <?php endif; ?>
                            <td class="<?= isset($errors[$key]) ? 'table-danger' : '' ?>">
                                <div class="small text-muted mb-1"><?= e(substr((string) $jam['jam_mulai'], 0, 5)) ?>&ndash;<?= e(substr((string) $jam['jam_selesai'], 0, 5)) ?></div>
                                <?php if ($berubah): ?>
                                    <div class="small border-start border-3 border-warning ps-2 mb-1">
                                        <span class="text-muted">Minggu ini:</span>
                                        <?= $sekarang !== null ? e($sekarang['mapel'] . ' — ' . $sekarang['guru']) : '<em>kosong</em>' ?>
                                        <div><span class="badge text-bg-warning">Berubah mulai Senin, <?= e($tglMulai) ?></span></div>
                                    </div>
                                <?php endif; ?>
                                <?php if (!$mingguan && $ada !== null && (int) $ada['terkunci'] === 1): ?>
                                    <div class="small">
                                        <strong><?= e($ada['mapel']) ?></strong><br><?= e($ada['guru']) ?>
                                        <div><span class="badge text-bg-secondary" title="Sudah ada data kehadiran">Terkunci</span></div>
                                    </div>
                                <?php elseif ($ada !== null && $hanyaGuruId !== null && (int) $ada['guru_id'] !== $hanyaGuruId): ?>
                                    <div class="small">
                                        <strong><?= e($ada['mapel']) ?></strong><br><?= e($ada['guru']) ?>
                                        <div><span class="badge text-bg-light border" title="Hanya Wali Kelas atau Admin yang bisa mengubah slot guru lain">Guru lain</span></div>
                                    </div>
                                <?php else:
                                    $nilaiLama = $ada !== null ? $ada['mapel_id'] . ':' . $ada['guru_id'] : '';
                                    $nilai = is_array($input) && array_key_exists($key, $input) ? (string) $input[$key] : $nilaiLama;
                                    $adaDiPasangan = false;
                                    ?>
                                    <input type="hidden" name="asal[<?= e($key) ?>]" value="<?= e($nilaiLama) ?>">
                                    <select name="slot[<?= e($key) ?>]" class="form-select form-select-sm" aria-label="<?= e(nama_hari($hari)) ?> jam ke-<?= $ke ?>">
                                        <option value="">&mdash; Kosong &mdash;</option>
                                        <?php foreach ($pasangan as $p):
                                            $v = $p['mapel_id'] . ':' . $p['guru_id'];
                                            $adaDiPasangan = $adaDiPasangan || $v === $nilai;
                                            $kelasLain = $bentrok[$p['guru_id'] . '-' . $hari . '-' . $ke] ?? null;
                                            ?>
                                            <option value="<?= e($v) ?>"<?= selected($nilai, $v) ?><?= $kelasLain !== null && $v !== $nilai ? ' disabled' : '' ?>>
                                                <?= e($p['mapel'] . ' — ' . $p['guru']) ?><?= $kelasLain !== null ? ' (mengajar di ' . e($kelasLain) . ')' : '' ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <?php if ($nilai !== '' && !$adaDiPasangan && $ada !== null && $nilai === $nilaiLama): ?>
                                            <?php $guruMasihAktif = in_array((int) $ada['guru_id'], $guruDiPasangan, true); ?>
                                            <option value="<?= e($nilai) ?>" selected><?= e($ada['mapel'] . ' — ' . $ada['guru']) ?> (<?= $guruMasihAktif ? 'guru tidak lagi mengampu mapel ini' : 'guru nonaktif' ?>)</option>
                                        <?php endif; ?>
                                        <?php
                                        // Pilihan untuk membatalkan perubahan tertunda bila isi minggu ini tidak ada di daftar.
                                        $nilaiKini = $berubah && $sekarang !== null ? $sekarang['mapel_id'] . ':' . $sekarang['guru_id'] : '';
                                        $kiniTersedia = $nilaiKini === '' || in_array($nilaiKini, array_map(static fn ($p) => $p['mapel_id'] . ':' . $p['guru_id'], $pasangan), true);
                                        ?>
                                        <?php if (!$kiniTersedia && ($hanyaGuruId === null || (int) $sekarang['guru_id'] === $hanyaGuruId)): ?>
                                            <option value="<?= e($nilaiKini) ?>"<?= selected($nilai, $nilaiKini) ?>><?= e($sekarang['mapel'] . ' — ' . $sekarang['guru']) ?> (isi minggu ini)</option>
                                        <?php endif; ?>
                                    </select>
                                    <?php if ($mingguan && $ada !== null && (int) $ada['terkunci'] === 1): ?>
                                        <div class="small text-muted mt-1" title="Perubahan slot ini berlaku mulai Senin, <?= e($tglMulai) ?>">Sudah ada data kehadiran</div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (isset($errors[$key])): ?>
                                    <div class="text-danger small mt-1"><?= e($errors[$key]) ?></div>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                <?php endfor; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php if (!$bacaSaja): ?>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button class="btn btn-primary">Simpan Jadwal <?= e($kelasRow['nama']) ?></button>
            <span class="small text-muted"><?= e($keterangan) ?></span>
        </div>
    <?php endif; ?>
    </fieldset>
</form>
