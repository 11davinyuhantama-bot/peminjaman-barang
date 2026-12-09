<?php
require dirname(__DIR__,2).'/config.php';
require_staff();
$schemaReady=asset_schema_ready();
feature_start('Data Barang','barang');
$rows=db()->query('SELECT b.*,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori ORDER BY b.id_barang DESC')->fetchAll();
foreach($rows as &$row){
    $codes=ensure_barang_unit_codes((int)$row['id_barang']);
    $row['kode_label']=$codes[0]??$row['kode_barang'];
    $row['jumlah_kode']=count($codes);
}
unset($row);
$rows=array_map(function($row){
    $row['foto']=!empty($row['gambar'])?'<img class="item-thumbnail" src="/peminjaman_barang/'.e($row['gambar']).'" alt="Foto '.e($row['nama_barang']).'">':'<span class="item-thumbnail no-photo">▦</span>';
    $row['barcode_html']='<div class="barcode-cell"><svg class="barcode-svg js-barcode" data-value="'.e($row['kode_label']).'"></svg><a href="label.php?id='.(int)$row['id_barang'].'">Cetak label</a></div>';
    $row['lokasi_tahun']=e(($row['lokasi']??'')?:'Lokasi belum diisi').'<small class="sub-cell">'.e(($row['tahun_perolehan']??'')?:'Tahun belum diisi').'</small>';
    $row['kelompok']=e(($row['kode_kelompok']??'')?:'—').'<small class="sub-cell">'.e(ucfirst($row['metode_label']??'kelompok')).'</small>';
    $row['aksi']='<div class="row-actions"><a href="edit.php?id='.(int)$row['id_barang'].'">Edit</a><form method="post" action="delete.php" onsubmit="return confirm(\'Hapus barang ini?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.(int)$row['id_barang'].'"><button>Hapus</button></form></div>';
    return $row;
},$rows);
echo '<div class="page-actions"><a class="button button-export" href="labels.php">▤ Cetak semua label F4</a><a class="button button-primary" href="create.php">＋ Tambah barang</a></div>';
if(!$schemaReady)echo '<div class="alert schema-alert">Database belum dimigrasikan untuk lokasi, tahun perolehan, kode kelompok, dan urutan kode aset. Jalankan <code>database/upgrade_asset_labels.sql</code> pada database <strong>db_peminjaman_barang</strong>, lalu muat ulang halaman.</div>';
feature_table(['Foto'=>fn($r)=>$r['foto'],'Kode aset'=>fn($r)=>e($r['kode_label']).'<small class="sub-cell">'.(int)$r['jumlah_kode'].' kode unit</small>','Nama barang'=>'nama_barang','Lokasi / tahun'=>fn($r)=>$r['lokasi_tahun'],'Kelompok / label'=>fn($r)=>$r['kelompok'],'Stok'=>'stok','Barcode'=>fn($r)=>$r['barcode_html'],'Aksi'=>'aksi'],$rows);
echo '<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.12.3/dist/JsBarcode.all.min.js"></script><script>if(window.JsBarcode)document.querySelectorAll(".js-barcode").forEach(el=>JsBarcode(el,el.dataset.value,{format:"CODE128",displayValue:false,margin:0,width:1,height:28}));</script>';
feature_end();
