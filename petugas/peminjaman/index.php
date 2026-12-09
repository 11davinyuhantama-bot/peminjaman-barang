<?php
require dirname(__DIR__,2).'/config.php';
require_staff();
feature_start('Peminjaman','peminjaman');
$rows=db()->query("SELECT p.*,u.nama_lengkap,b.nama_barang FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY p.tgl_pengajuan DESC")->fetchAll();
$rows=array_map(function($row){
    $status='<span class="status status-'.e($row['status']).'">'.e(ucfirst($row['status'])).'</span>';
    $actions='<div class="row-actions"><a href="edit.php?id='.(int)$row['id_peminjaman'].'">Detail</a>';
    if(in_array($row['status'],['disetujui','dikembalikan'],true)) $actions.='<a href="struk.php?id='.(int)$row['id_peminjaman'].'">Struk</a>';
    if(in_array($row['status'],['menunggu','ditolak'],true)) $actions.='<form method="post" action="delete.php" onsubmit="return confirm(\'Hapus pengajuan ini?\')"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="id" value="'.(int)$row['id_peminjaman'].'"><button>Hapus</button></form>';
    $actions.='</div>';
    return ['id'=>'#PJM-'.str_pad((string)$row['id_peminjaman'],3,'0',STR_PAD_LEFT),'peminjam'=>$row['nama_lengkap'],'barang'=>$row['nama_barang'],'jumlah'=>$row['jumlah'],'tanggal'=>date('d M Y',strtotime($row['tgl_pinjam'])),'status'=>$status,'aksi'=>$actions];
},$rows);
echo '<div class="page-actions"><a class="button button-primary" href="create.php">＋ Buat peminjaman</a></div>';
feature_table(['ID'=>'id','Peminjam'=>'peminjam','Barang'=>'barang','Jumlah'=>'jumlah','Tgl pinjam'=>'tanggal','Status'=>'status','Aksi'=>'aksi'],$rows);
feature_end();
