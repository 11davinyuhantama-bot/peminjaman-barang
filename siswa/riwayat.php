<?php
require dirname(__DIR__).'/config.php';
require_student();
feature_start('Riwayat Peminjaman','riwayat');
$stmt=db()->prepare('SELECT p.id_peminjaman,p.tgl_pinjam,p.tgl_kembali_rencana,p.status,p.catatan,b.nama_barang FROM peminjaman p JOIN barang b ON b.id_barang=p.id_barang WHERE p.id_user=? ORDER BY p.tgl_pengajuan DESC');
$stmt->execute([(int)$_SESSION['admin']['id']]);
$rows=array_map(fn($r)=>['id'=>'#PJM-'.str_pad((string)$r['id_peminjaman'],3,'0',STR_PAD_LEFT),'barang'=>$r['nama_barang'],'pinjam'=>date('d M Y',strtotime($r['tgl_pinjam'])),'kembali'=>date('d M Y',strtotime($r['tgl_kembali_rencana'])),'status'=>'<span class="status status-'.e($r['status']).'">'.e(ucfirst($r['status'])).'</span>','catatan'=>$r['catatan']?:'—','struk'=>'<a href="struk.php?id='.(int)$r['id_peminjaman'].'">Lihat / cetak</a>'],$stmt->fetchAll());
feature_table(['ID'=>'id','Barang'=>'barang','Tgl pinjam'=>'pinjam','Rencana kembali'=>'kembali','Status'=>'status','Catatan'=>'catatan','Struk'=>fn($row)=>$row['struk']],$rows);
feature_end();
