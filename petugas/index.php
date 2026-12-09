<?php
require dirname(__DIR__).'/config.php';
require_staff();
if (($_SESSION['admin']['role'] ?? '') !== 'petugas') {
    header('Location: /peminjaman_barang/admin/index.php');
    exit;
}
feature_start('Beranda Petugas','dashboard');
$pdo=db();
$stats=[
    (int)$pdo->query('SELECT COUNT(*) FROM barang')->fetchColumn(),
    (int)$pdo->query('SELECT COALESCE(SUM(stok),0) FROM barang')->fetchColumn(),
    (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn(),
    (int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='disetujui'")->fetchColumn(),
];
$late=(int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='disetujui' AND tgl_kembali_rencana<CURDATE()")->fetchColumn();
$labels=['Jenis barang','Stok tersedia','Menunggu persetujuan','Sedang dipinjam'];
$hints=['Barang yang dikelola','Unit yang tersedia saat ini','Periksa pengajuan siswa',$late.' transaksi melewati tanggal kembali'];
$colors=['lavender','mint','amber','blue'];
$icons=['▦','▣','◷','⇄'];
echo '<div class="stat-grid">';
foreach($stats as $i=>$n) echo '<article class="stat-card"><div class="stat-top"><span class="stat-icon '.$colors[$i].'">'.$icons[$i].'</span><span class="stat-trend">'.$labels[$i].'</span></div><strong class="stat-number">'.number_format($n).'<small>'.($i<2?' item':' transaksi').'</small></strong><p>'.$hints[$i].'</p><div class="stat-foot">Ringkasan layanan petugas</div></article>';
echo '</div><div class="quick-links"><a href="/peminjaman_barang/petugas/barang/index.php"><span>▦</span><strong>Data barang & label</strong><small>Kelola stok, cetak label satuan atau massal</small><b>→</b></a><a href="/peminjaman_barang/petugas/peminjaman/index.php"><span>⇄</span><strong>Kelola peminjaman</strong><small>Setujui atau tolak pengajuan siswa</small><b>→</b></a><a href="/peminjaman_barang/petugas/pengembalian/index.php"><span>↩</span><strong>Pengembalian</strong><small>Proses barang kembali dan denda</small><b>→</b></a><a href="/peminjaman_barang/petugas/laporan/index.php"><span>▤</span><strong>Cetak laporan</strong><small>Lihat dan cetak laporan transaksi</small><b>→</b></a></div>';
$recent=$pdo->query('SELECT p.id_peminjaman,p.tgl_pinjam,p.status,u.nama_lengkap,b.nama_barang FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY p.tgl_pengajuan DESC LIMIT 6')->fetchAll();
$recent=array_map(fn($r)=>['id'=>'#PJM-'.str_pad((string)$r['id_peminjaman'],3,'0',STR_PAD_LEFT),'peminjam'=>$r['nama_lengkap'],'barang'=>$r['nama_barang'],'tanggal'=>date('d M Y',strtotime($r['tgl_pinjam'])),'status'=>'<span class="status status-'.e($r['status']).'">'.e(ucfirst($r['status'])).'</span>'],$recent);
echo '<div class="activity-intro"><h2>Aktivitas peminjaman</h2><a href="/peminjaman_barang/petugas/peminjaman/index.php">Lihat semua →</a></div>';
feature_table(['ID'=>'id','Peminjam'=>'peminjam','Barang'=>'barang','Tanggal'=>'tanggal','Status'=>'status'],$recent);
feature_end();
