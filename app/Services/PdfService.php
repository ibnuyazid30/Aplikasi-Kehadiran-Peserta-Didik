<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Response;
use App\Core\View;
use App\Models\Pengaturan;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Pembuatan PDF dengan dompdf (bagian 12 "Format PDF").
 *  - Kertas A4 atau F4 (215 x 330 mm), portrait / landscape.
 *  - Kop sekolah + logo, header tabel berulang (thead), nomor halaman "Hal. x dari y".
 */
final class PdfService
{
    public const KERTAS = ['A4' => 'A4', 'F4' => 'F4 (215 × 330 mm)'];

    /** Ukuran F4 dalam point (1 mm = 72/25.4 pt). */
    private const F4 = [0.0, 0.0, 609.45, 935.43];

    public static function kertas(?string $nilai): string
    {
        return isset(self::KERTAS[$nilai ?? '']) ? (string) $nilai : 'A4';
    }

    /**
     * Merender view PDF (app/Views/pdf/...) di dalam layout pdf/_layout lalu mengirimkannya inline.
     *
     * @param array $data data view; 'judul' wajib
     */
    public static function unduh(string $template, array $data, string $namaFile, string $kertas = 'A4', string $orientasi = 'portrait'): Response
    {
        $data['sekolah'] = self::sekolah();
        $data['tanggalCetak'] = tanggal_indo(today());
        $html = View::render($template, $data, 'pdf/_layout');
        return Response::inline(self::render($html, $kertas, $orientasi), $namaFile, 'application/pdf');
    }

    public static function render(string $html, string $kertas, string $orientasi): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setChroot([base_path()]);
        $options->setDefaultFont('DejaVu Sans');
        $options->setTempDir(self::folderTmp());
        $options->setFontCache(self::folderTmp());

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper(self::kertas($kertas) === 'F4' ? self::F4 : 'A4', $orientasi === 'landscape' ? 'landscape' : 'portrait');
        $dompdf->render();

        // Nomor halaman di kanan bawah setiap halaman.
        $canvas = $dompdf->getCanvas();
        $font = $dompdf->getFontMetrics()->getFont('DejaVu Sans');
        $canvas->page_text($canvas->get_width() - 110, $canvas->get_height() - 24, 'Hal. {PAGE_NUM} dari {PAGE_COUNT}', $font, 7, [0.35, 0.35, 0.35]);
        $canvas->page_text(36, $canvas->get_height() - 24, 'Dicetak ' . tanggal_indo(today()) . ' - ' . (Pengaturan::get('nama_sekolah') ?? ''), $font, 7, [0.35, 0.35, 0.35]);

        return (string) $dompdf->output();
    }

    /**
     * Data kop sekolah: nama, alamat, logo (data URI), kepala sekolah.
     */
    public static function sekolah(): array
    {
        $logo = null;
        $nama = Pengaturan::get('logo_sekolah');
        if ($nama !== null && preg_match('/^logo_[a-f0-9]{32}\.(png|jpg)$/', $nama)) {
            $file = storage_path('uploads/' . $nama);
            if (is_file($file)) {
                $mime = str_ends_with($nama, '.png') ? 'image/png' : 'image/jpeg';
                $logo = 'data:' . $mime . ';base64,' . base64_encode((string) file_get_contents($file));
            }
        }
        return [
            'nama'       => Pengaturan::get('nama_sekolah') ?? '',
            'alamat'     => Pengaturan::get('alamat_sekolah') ?? '',
            'logo'       => $logo,
            'kepsek'     => Pengaturan::get('kepala_sekolah_nama') ?? '',
            'kepsek_nip' => Pengaturan::get('kepala_sekolah_nip') ?? '',
        ];
    }

    private static function folderTmp(): string
    {
        $dir = storage_path('cache/pdf');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }
}
