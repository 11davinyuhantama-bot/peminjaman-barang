<?php
require dirname(__DIR__,2).'/config.php';
require_staff();
feature_start('Pengembalian','pengembalian');
$rows=db()->query('SELECT pg.*,p.id_peminjaman,u.nama_lengkap,b.nama_barang FROM pengembalian pg JOIN peminjaman p ON p.id_peminjaman=pg.id_peminjaman JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY pg.tgl_kembali DESC')->fetchAll();
$rows=array_map(fn($row)=>[
    'id'=>'#'.(int)$row['id_pengembalian'],
    'peminjam'=>$row['nama_lengkap'],
    'barang'=>$row['nama_barang'],
    'tanggal'=>date('d M Y',strtotime($row['tgl_kembali'])),
    'kondisi'=>ucfirst($row['kondisi_kembali']),
    'denda'=>rupiah($row['denda']),
    'aksi'=>'<a href="struk.php?id='.(int)$row['id_pengembalian'].'">Cetak struk</a>',
],$rows);
echo '<div class="page-actions"><a class="button button-primary" href="create.php">＋ Proses pengembalian</a></div>';
feature_table(['ID'=>'id','Peminjam'=>'peminjam','Barang'=>'barang','Tgl kembali'=>'tanggal','Kondisi'=>'kondisi','Denda'=>'denda','Aksi'=>'aksi'],$rows);
feature_end();
