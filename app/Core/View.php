<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Renderer template PHP di app/Views. Template menerima variabel dari $data.
 */
final class View
{
    public static function render(string $template, array $data = [], ?string $layout = 'layouts/app'): string
    {
        $content = self::renderFile($template, $data);
        if ($layout === null) {
            return $content;
        }
        return self::renderFile($layout, array_merge($data, ['content' => $content]));
    }

    /**
     * Merender potongan template (partial) tanpa layout.
     */
    public static function partial(string $template, array $data = []): string
    {
        return self::renderFile($template, $data);
    }

    private static function renderFile(string $template, array $data): string
    {
        $file = base_path('app/Views/' . $template . '.php');
        if (!preg_match('#^[A-Za-z0-9_/\-]+$#', $template) || !is_file($file)) {
            throw new RuntimeException('Template tidak ditemukan: ' . $template);
        }
        $level = ob_get_level();
        ob_start();
        try {
            (static function (string $__file, array $__data): void {
                extract($__data, EXTR_SKIP);
                require $__file;
            })($file, $data);
        } catch (\Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
