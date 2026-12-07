<?php
require dirname(__DIR__,2).'/config.php';require_admin();$schemaReady=asset_schema_ready();feature_start('Data Barang','barang');
$rows=db()->query('SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori ORDER BY b.id_barang DESC')->fetchAll();
$scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';$host=$_SERVER['HTTP_HOST']??'localhost';
foreach($rows as &$assetRow){$codes=ensure_barang_unit_codes((int)$assetRow['id_barang']);$assetRow['kode_label']=$codes[0]??$assetRow['kode_barang'];$assetRow['jumlah_kode']=count($codes);}unset($assetRow);
$rows=array_map(function($r)use($scheme,$host){
    $r['foto']=!empty($r['gambar'])?'<img class="item-thumbnail" src="/peminjaman_barang/'.e($r['gambar']).'" alt="Foto '.e($r['nama_barang']).'">':'<span class="item-thumbnail no-photo">▦</span>';
    $url=$scheme.'://'.$host.'/peminjaman_barang/features/barang/scan.php?kode='.rawurlencode($r['kode_label']);
    $r['qr_html']='<div class="qr-cell"><div class="qr-code" data-value="'.e($url).'"></div><a href="label.php?id='.(int)$r['id_barang'].'">Cetak label</a></div>';
    $r['lokasi_tahun']=e(($r['lokasi']??'')?:'Lokasi belum diisi').'<small class="sub-cell">'.e(($r['tahun_perolehan']??'')?:'Tahun belum diisi').'</small>';
    $r['kelompok']=e(($r['kode_kelompok']??'')?:'—').'<small class="sub-cell">'.e(ucfirst($r['metode_label']??'kelompok')).'</small>';
    $r['aksi']='<div class="row-actions"><a href="edit.php?id='.(int)$r['id_barang'].'">Edit</a><form method="post" action="delete.php" onsubmit="return confirm(\'Hapus barang ini?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.(int)$r['id_barang'].'"><button>Hapus</button></form></div>';return $r;
},$rows);
echo '<div class="page-actions"><a class="button button-export" href="labels.php">▤ Cetak semua label F4</a><a class="button button-primary" href="create.php">＋ Tambah barang</a></div>';
if(!$schemaReady)echo '<div class="alert schema-alert">Database belum dimigrasikan untuk lokasi, tahun perolehan, kode kelompok, dan urutan kode aset. Jalankan <code>database/upgrade_asset_labels.sql</code> pada database <strong>db_peminjaman_barang</strong>, lalu muat ulang halaman.</div>';
feature_table(['Foto'=>fn($r)=>$r['foto'],'Kode aset'=>fn($r)=>e($r['kode_label']).'<small class="sub-cell">'.(int)$r['jumlah_kode'].' kode unit</small>','Nama barang'=>'nama_barang','Lokasi / tahun'=>fn($r)=>$r['lokasi_tahun'],'Kelompok / label'=>fn($r)=>$r['kelompok'],'Stok'=>'stok','QR / Label'=>fn($r)=>$r['qr_html'],'Aksi'=>'aksi'],$rows);
echo '<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script><script>document.querySelectorAll(".qr-code").forEach(el=>{if(window.QRCode)new QRCode(el,{text:el.dataset.value,width:54,height:54,colorDark:"#23243a",colorLight:"#ffffff",correctLevel:QRCode.CorrectLevel.M});else el.textContent="QR"});</script>';
feature_end();
