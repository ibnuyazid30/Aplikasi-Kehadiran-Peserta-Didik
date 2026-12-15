<?php

use App\Core\Session;

foreach (Session::alerts() as $alert):
    $type = in_array($alert['type'], ['success', 'danger', 'warning', 'info'], true) ? $alert['type'] : 'info';
    ?>
    <div class="alert alert-<?= e($type) ?> alert-dismissible fade show" role="alert">
        <?= e($alert['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
<?php endforeach; ?>
