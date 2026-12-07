<?php
require dirname(__DIR__,2).'/config.php';
require_admin();
require_asset_schema();
$id=(int)($_GET['id']??0);
$stmt=db()->prepare('SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori WHERE b.id_barang=?');
$stmt->execute([$id]);
$item=$stmt->fetch();
if(!$item){http_response_code(404);exit('Barang tidak ditemukan.');}
$unitCodes=ensure_barang_unit_codes($id);
$codes=array_slice($unitCodes,0,max(0,(int)$item['stok']));
$copies=count($codes);
$color=['Komputer'=>'#2785d8','Jaringan'=>'#28a779','Elektronika'=>'#ef9b37','Presentasi'=>'#7866d9'][$item['nama_kategori']]??'#2785d8';
$scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
$host=$_SERVER['HTTP_HOST']??'localhost';
$baseUrl=$scheme.'://'.$host.'/peminjaman_barang/features/barang/scan.php?kode=';
$sheets=array_chunk($codes,48);
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Cetak label <?= e($item['nama_barang']) ?></title>
<link rel="stylesheet" href="/peminjaman_barang/assets/style.css">
<style>
:root{--asset-color:<?= e($color) ?>}
@page{size:215mm 330mm;margin:0}
.label-page{background:#eeeef4;min-height:100vh;display:block;padding:76px 20px 30px}
.label-toolbar{position:fixed;z-index:2;top:0;left:0;right:0;display:flex;align-items:center;justify-content:center;gap:8px;background:#eeeef4;padding:14px}
.label-sheet{box-sizing:border-box;width:215mm;height:330mm;padding:15mm 7.5mm;background:white;margin:0 auto 18px;display:grid;grid-template-columns:repeat(4,50mm);grid-template-rows:repeat(12,25mm);gap:0;box-shadow:0 5px 22px #25243a18;break-after:page;page-break-after:always}
.label-sheet:last-child{break-after:auto;page-break-after:auto}
.asset-label{box-sizing:border-box;width:50mm;height:25mm;background:#fff;border:.2mm solid #ddd;display:flex;flex-direction:column;overflow:hidden;font-family:Arial,sans-serif;color:#111}
.asset-label header{text-align:center;font-weight:700;font-size:5.6pt;line-height:1;padding:1.3mm 1mm .8mm;border-bottom:.3mm solid #222;white-space:nowrap}
.label-main{flex:1;min-height:0;display:flex;align-items:center;gap:1mm;padding:.7mm 1.4mm}
.label-qr{width:15mm;height:15mm;flex:0 0 15mm;display:grid;place-items:center;overflow:hidden}
.label-qr img,.label-qr canvas{width:100%!important;height:100%!important;image-rendering:pixelated}
.label-text{min-width:0;display:flex;flex-direction:column;gap:.5mm}
.label-code{font-size:8.4pt;font-weight:800;line-height:1;white-space:nowrap}
.label-name{font-size:5.5pt;line-height:1.1;max-height:6mm;overflow:hidden}
.label-group{font-size:5pt;white-space:nowrap}
.asset-label footer{height:1.5mm;background:var(--asset-color);flex:0 0 1.5mm}
.print-size-hint{align-self:center;color:#67697d;font-size:10px;margin-right:7px}
.screen-button{height:34px;padding:0 12px;font-size:10px}
.screen-link{background:white;color:#555;border-radius:7px;padding:9px 12px;font-size:10px;font-weight:700}
.empty-labels{max-width:440px;margin:30px auto;padding:20px;background:white;border-radius:10px;text-align:center;color:#696b7e;font-size:13px}
@media print{html,body{width:215mm;margin:0!important;padding:0!important;background:#fff!important}.label-page{min-height:0;padding:0}.label-toolbar{display:none!important}.label-sheet{margin:0;box-shadow:none;break-after:page;page-break-after:always}.label-sheet:last-child{break-after:auto;page-break-after:auto}.asset-label{border:.2mm solid #ddd}}
</style>
</head>
<body class="label-page">
<div class="label-toolbar"><span class="print-size-hint">Stok <?= $copies ?> · <?= $copies ?> kode berbeda · kertas F4 · label 50 × 25 mm · skala 100%</span><a class="screen-link" href="index.php">Kembali</a><?php if($copies>0): ?><button class="button button-primary screen-button" onclick="window.print()">Cetak <?= $copies ?> label</button><?php endif; ?></div>
<?php if($copies>0): ?><?php foreach($sheets as $sheet): ?><section class="label-sheet"><?php foreach($sheet as $code): $url=$baseUrl.rawurlencode($code); ?><article class="asset-label"><header>SMK PGRI 2 PONOROGO</header><div class="label-main"><div class="label-qr qr-for-asset" data-value="<?= e($url) ?>"></div><div class="label-text"><strong class="label-code"><?= e($code) ?></strong><span class="label-name"><?= e($item['nama_barang']) ?><?= $item['lokasi']?' · '.e($item['lokasi']):'' ?></span><?php if($item['kode_kelompok']): ?><span class="label-group"><?= e($item['kode_kelompok']) ?></span><?php endif; ?></div></div><footer></footer></article><?php endforeach; ?></section><?php endforeach; ?><?php else: ?><div class="empty-labels">Stok barang saat ini 0, jadi tidak ada label yang dicetak.</div><?php endif; ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>if(window.QRCode)document.querySelectorAll('.qr-for-asset').forEach(el=>new QRCode(el,{text:el.dataset.value,width:160,height:160,colorDark:'#000000',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M}));</script>
</body></html>
