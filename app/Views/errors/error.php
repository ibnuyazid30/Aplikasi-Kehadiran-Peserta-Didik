<?php
/**
 * @var int $status
 * @var string $title
 * @var string $message
 */
?>
<div class="row justify-content-center">
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-body p-4 text-center">
                <div class="display-5 fw-bold text-secondary"><?= (int) $status ?></div>
                <h1 class="h4 mt-2"><?= e($title) ?></h1>
                <?php if (str_contains($message, "\n")): ?>
                    <pre class="text-start small bg-light p-3 border rounded mt-3"><?= e($message) ?></pre>
                <?php else: ?>
                    <p class="text-muted mb-4"><?= e($message) ?></p>
                <?php endif; ?>
                <a href="<?= e(url('/')) ?>" class="btn btn-primary">Kembali ke Beranda</a>
            </div>
        </div>
    </div>
</div>
