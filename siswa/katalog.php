<?php
require dirname(__DIR__).'/config.php';
require_student();
feature_start('Katalog Barang','katalog');
$items=db()->query('SELECT b.id_barang,b.nama_barang,b.kode_barang,b.stok,b.kondisi,b.gambar,b.lokasi,k.nama_kategori FROM barang b JOIN kategori k ON k.id_kategori=b.id_kategori ORDER BY b.nama_barang')->fetchAll();
$rows=array_map(function($item){
    $photo=!empty($item['gambar'])
        ? '<img class="item-thumbnail" src="/peminjaman_barang/'.e($item['gambar']).'" alt="Foto '.e($item['nama_barang']).'">'
        : '<span class="item-thumbnail no-photo">▦</span>';
    $action=(int)$item['stok']>0
        ? '<a href="ajukan.php?id_barang='.(int)$item['id_barang'].'">Ajukan</a>'
        : '<span class="muted">Stok kosong</span>';
    return [
        'foto'=>$photo,
        'kode'=>$item['kode_barang'],
        'barang'=>$item['nama_barang'],
        'kategori'=>$item['nama_kategori'],
        'lokasi'=>$item['lokasi']?:'—',
        'stok'=>(int)$item['stok'],
        'kondisi'=>ucfirst($item['kondisi']),
        'aksi'=>$action,
    ];
},$items);
echo '<p class="catalog-hint">Cari barang berdasarkan nama, kode, kategori, lokasi, atau kondisi. Hasil berubah langsung saat Anda mengetik.</p>';
feature_table(['Foto'=>fn($r)=>$r['foto'],'Kode'=>'kode','Nama barang'=>'barang','Kategori'=>'kategori','Lokasi'=>'lokasi','Stok tersedia'=>'stok','Kondisi'=>'kondisi','Aksi'=>'aksi'],$rows);
feature_end();
