<?php
/**
 * Pemilih semester (GET). Semester arsip ditandai read-only.
 *
 * @var array  $semester   semester terpilih
 * @var array  $semesters  semua semester
 * @var string $path       path halaman
 * @var array  $query      query lain yang dipertahankan (opsional)
 */

use App\Models\Semester;

$query = $query ?? [];
?>
<form method="get" action="<?= e(url($path)) ?>" class="d-flex flex-wrap align-items-center gap-2 mb-3">
    <?php foreach ($query as $k => $v): ?>
        <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
    <?php endforeach; ?>
    <label for="pilih-semester" class="form-label mb-0 small text-muted">Semester</label>
    <select id="pilih-semester" name="semester" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
        <?php foreach ($semesters as $s): ?>
            <option value="<?= (int) $s['id'] ?>"<?= selected($s['id'], $semester['id']) ?>>
                <?= e(Semester::label($s)) ?> (<?= e(ucfirst($s['status'])) ?>)
            </option>
        <?php endforeach; ?>
    </select>
    <noscript><button class="btn btn-sm btn-outline-secondary">Tampilkan</button></noscript>
    <?php if ($semester['status'] === 'arsip'): ?>
        <span class="badge text-bg-secondary">Arsip &middot; hanya baca</span>
    <?php elseif ($semester['status'] === 'draft'): ?>
        <span class="badge text-bg-warning">Draft</span>
    <?php else: ?>
        <span class="badge text-bg-success">Aktif</span>
    <?php endif; ?>
</form>
