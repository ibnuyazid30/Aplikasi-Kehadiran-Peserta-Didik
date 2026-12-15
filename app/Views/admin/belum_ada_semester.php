<?php
/** @var string $title */
?>
<h1 class="h4 mb-3"><?= e($title) ?></h1>
<div class="alert alert-info">
    Belum ada semester. Buat semester terlebih dahulu melalui menu
    <a href="<?= e(url('/admin/semester/tambah')) ?>" class="alert-link">Semester &rarr; Buka Semester Baru</a>.
</div>
