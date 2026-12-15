<?php
/**
 * Layout PDF: kop sekolah + logo, judul, isi.
 *
 * @var array  $sekolah
 * @var string $judul
 * @var string $content
 */
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e($judul) ?></title>
<style>
    @page { margin: 34px 36px 42px 36px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #111; }
    .kop { width: 100%; border-bottom: 2.5px double #000; padding-bottom: 6px; margin-bottom: 8px; }
    .kop td { vertical-align: middle; }
    .kop .logo { width: 62px; }
    .kop .logo img { width: 56px; height: 56px; }
    .kop .nama { font-size: 15px; font-weight: bold; text-transform: uppercase; }
    .kop .alamat { font-size: 9px; }
    h1 { font-size: 12px; text-align: center; margin: 6px 0 4px; }
    .info { width: 100%; margin-bottom: 6px; font-size: 9px; }
    .info td { padding: 1px 4px 1px 0; }
    table.tabel { width: 100%; border-collapse: collapse; }
    table.tabel th, table.tabel td { border: 0.6px solid #333; padding: 2.5px 3px; }
    table.tabel th { background: #e8e8e8; text-align: center; font-weight: bold; }
    table.tabel thead { display: table-header-group; }
    table.tabel tfoot { display: table-row-group; }
    table.tabel tr { page-break-inside: avoid; }
    table.matriks th, table.matriks td { padding: 2px 1px; font-size: 7.5px; }
    table.matriks th.hari { font-weight: normal; font-size: 6.5px; }
    table.matriks td.nama { font-size: 7.5px; white-space: nowrap; }
    table.matriks th.tgl, table.matriks td.tgl { width: 2.3%; }
    .arsir { background: #c9c9c9; }
    .kosong { color: #888; }
    .c { text-align: center; }
    .r { text-align: right; }
    .b { font-weight: bold; }
    .tanda { font-size: 7px; color: #555; }
    .keterangan { margin-top: 6px; font-size: 8px; }
    .catatan { margin-top: 4px; font-size: 8px; color: #444; }
    .ttd { width: 100%; margin-top: 18px; page-break-inside: avoid; }
    .ttd td { width: 50%; text-align: center; vertical-align: top; font-size: 9px; }
    .ttd .ruang { height: 52px; }
    .ttd .nm { font-weight: bold; text-decoration: underline; }
    h2 { font-size: 10px; margin: 12px 0 4px; }
</style>
</head>
<body>
<table class="kop">
    <tr>
        <?php if ($sekolah['logo'] !== null): ?>
            <td class="logo"><img src="<?= $sekolah['logo'] ?>" alt=""></td>
        <?php endif; ?>
        <td>
            <div class="nama"><?= e($sekolah['nama']) ?></div>
            <div class="alamat"><?= e($sekolah['alamat']) ?></div>
        </td>
    </tr>
</table>
<h1><?= e($judul) ?></h1>
<?= $content ?>
</body>
</html>
