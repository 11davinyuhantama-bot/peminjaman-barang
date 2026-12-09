<?php
require dirname(__DIR__).'/config.php';
require_student();
feature_start('Beranda Siswa','dashboard');
$userId=(int)$_SESSION['admin']['id'];
$stmt=db()->prepare("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE id_user=? AND status IN ('menunggu','disetujui')");
$stmt->execute([$userId]);
$active=(int)$stmt->fetchColumn();
$stmt=db()->prepare("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE id_user=? AND status='menunggu'");
$stmt->execute([$userId]);
$pending=(int)$stmt->fetchColumn();
echo '<div class="stat-grid"><article class="stat-card"><div class="stat-top"><span class="stat-icon lavender">⇄</span><span class="stat-trend">Unit aktif</span></div><strong class="stat-number">'.number_format($active).'<small> dari 3 unit</small></strong><p>Total unit menunggu persetujuan atau sedang dipinjam.</p></article><article class="stat-card"><div class="stat-top"><span class="stat-icon amber">◷</span><span class="stat-trend">Unit menunggu</span></div><strong class="stat-number">'.number_format($pending).'<small> unit</small></strong><p>Unit pada pengajuan yang belum diproses petugas.</p></article></div>';
echo '<div class="page-actions"><a class="button button-export" href="/peminjaman_barang/siswa/katalog.php">▦ Lihat katalog barang</a><a class="button button-primary" href="/peminjaman_barang/siswa/ajukan.php">＋ Ajukan peminjaman</a><a class="button button-export" href="/peminjaman_barang/siswa/riwayat.php">Lihat riwayat</a></div>';
$stmt=db()->prepare('SELECT p.id_peminjaman,p.tgl_pinjam,p.tgl_kembali_rencana,p.status,b.nama_barang FROM peminjaman p JOIN barang b ON b.id_barang=p.id_barang WHERE p.id_user=? ORDER BY p.tgl_pengajuan DESC LIMIT 8');
$stmt->execute([$userId]);
$rows=array_map(fn($r)=>['id'=>'#PJM-'.str_pad((string)$r['id_peminjaman'],3,'0',STR_PAD_LEFT),'barang'=>$r['nama_barang'],'pinjam'=>date('d M Y',strtotime($r['tgl_pinjam'])),'kembali'=>date('d M Y',strtotime($r['tgl_kembali_rencana'])),'status'=>'<span class="status status-'.e($r['status']).'">'.e(ucfirst($r['status'])).'</span>'],$stmt->fetchAll());
feature_table(['ID'=>'id','Barang'=>'barang','Tgl pinjam'=>'pinjam','Rencana kembali'=>'kembali','Status'=>'status'],$rows);
feature_end();
