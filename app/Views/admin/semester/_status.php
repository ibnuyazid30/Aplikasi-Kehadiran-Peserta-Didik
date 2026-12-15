<?php
/** @var string $status */
$kelas = ['aktif' => 'text-bg-success', 'draft' => 'text-bg-warning', 'arsip' => 'text-bg-secondary'][$status] ?? 'text-bg-light';
?>
<span class="badge <?= $kelas ?>"><?= e(ucfirst($status)) ?></span>
