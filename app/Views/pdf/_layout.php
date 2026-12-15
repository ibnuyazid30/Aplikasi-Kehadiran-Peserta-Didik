<?php
/**
 * Layout PDF: kop (baris instansi, nama sekolah, alamat, logo kiri & kanan), judul, isi.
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
    /* Kop: logo pemda (kiri), teks tengah, logo sekolah (kanan), garis tebal + tipis. */
    .kop { width: 100%; border-collapse: collapse; font-family: "DejaVu Serif", serif; }
    .kop td { vertical-align: middle; padding: 0; }
    .kop td.logo { width: 96px; text-align: center; }
    .kop td.logo img { max-width: 90px; max-height: 90px; }
    .kop td.teks { text-align: center; line-height: 1.2; }
    .kop .instansi { font-size: 14px; text-transform: uppercase; }
    .kop .nama { font-size: 18px; font-weight: bold; text-transform: uppercase; margin: 1px 0; }
    .kop .alamat { font-size: 9.5px; }
    .garis-kop { border-top: 2.6px solid #000; border-bottom: 0.8px solid #000; height: 1.6px; margin: 6px 0 8px; }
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
    table.rekap-jam .belum { background: #ececec; color: #777; }
    table.rekap-jam .jam-info { font-size: 6px; font-weight: normal; }
    table.rekap-jam .jam-info.b { font-weight: bold; }
    table.rekap-jam td.ket { font-size: 7px; }
    table.rekap-jam { table-layout: fixed; }
    table.rekap-jam th.tgl, table.rekap-jam td.tgl { width: auto; }
    table.mingguan th, table.mingguan td { font-size: 6.5px; padding: 1.5px 0.5px; }
    table.mingguan { table-layout: fixed; }
    table.mingguan th.tgl, table.mingguan td.tgl { width: auto; }
    table.mingguan td.nama { overflow: hidden; }
    table.mingguan td.nama { font-size: 7px; }
    table.mingguan .hari-awal { border-left: 1.4px solid #000; }
    table.mingguan .hr { font-weight: bold; }
    table.mingguan th.mapel { font-size: 5px; font-weight: normal; }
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
    /* Tabel lebar (matriks bulanan, mingguan, ringkas) dicetak portrait: huruf & sel diperkecil
       agar tetap muat selebar kertas. */
    body.portrait table.bulanan th, body.portrait table.bulanan td,
    body.portrait table.mingguan th, body.portrait table.mingguan td { font-size: 5.5px; padding: 1px 0.5px; }
    body.portrait table.bulanan td.nama, body.portrait table.mingguan td.nama { font-size: 6px; white-space: normal; }
    body.portrait table.bulanan th.hari, body.portrait table.mingguan th.mapel { font-size: 4.5px; }
    body.portrait table.ringkas th, body.portrait table.ringkas td { font-size: 7px; padding: 2px 1.5px; }
</style>
</head>
<body class="<?= e($orientasi ?? 'portrait') ?>">
<table class="kop">
    <tr>
        <?php /* Kolom logo selalu ada (walau kosong) agar teks tetap di tengah. */ ?>
        <td class="logo"><?php if ($sekolah['logo_pemda'] !== null): ?><img src="<?= $sekolah['logo_pemda'] ?>" alt=""><?php endif; ?></td>
        <td class="teks">
            <?php foreach ($sekolah['instansi'] as $baris): ?>
                <div class="instansi"><?= e($baris) ?></div>
            <?php endforeach; ?>
            <div class="nama"><?= e($sekolah['nama']) ?></div>
            <?php foreach ($sekolah['baris_alamat'] as $baris): ?>
                <div class="alamat"><?= e($baris) ?></div>
            <?php endforeach; ?>
        </td>
        <td class="logo"><?php if ($sekolah['logo'] !== null): ?><img src="<?= $sekolah['logo'] ?>" alt=""><?php endif; ?></td>
    </tr>
</table>
<div class="garis-kop"></div>
<h1><?= e($judul) ?></h1>
<?= $content ?>
</body>
</html>
