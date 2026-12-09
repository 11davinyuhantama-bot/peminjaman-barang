<?php
require dirname(__DIR__).'/config.php';
require_admin();
feature_start('Dashboard','dashboard');
$pdo=db();
$stats=[(int)$pdo->query('SELECT COUNT(*) FROM barang')->fetchColumn(),(int)$pdo->query('SELECT COALESCE(SUM(stok),0) FROM barang')->fetchColumn(),(int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn(),(int)$pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status='disetujui'")->fetchColumn()];
$labels=['Jenis barang','Stok tersedia','Menunggu persetujuan','Sedang dipinjam'];$units=['barang','unit','pengajuan','transaksi'];$hints=['Barang yang terdaftar','Siap untuk dipinjam','Tinjau pengajuan terbaru','Belum dikembalikan'];$colors=['lavender','mint','amber','blue'];$icons=['▦','▣','◷','⇄'];
echo '<div class="stat-grid">';foreach($stats as $i=>$n)echo '<article class="stat-card"><div class="stat-top"><span class="stat-icon '.$colors[$i].'">'.$icons[$i].'</span><span class="stat-trend">'.$labels[$i].'</span></div><strong class="stat-number">'.number_format($n).'<small> '.$units[$i].'</small></strong><p>'.$hints[$i].'</p><div class="stat-foot">Sistem inventaris sekolah</div></article>';echo '</div>';
$recent=$pdo->query('SELECT p.id_peminjaman,p.tgl_pinjam,p.status,u.nama_lengkap,b.nama_barang FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang ORDER BY p.tgl_pengajuan DESC LIMIT 6')->fetchAll();
$recent=array_map(fn($r)=>['id'=>'#PJM-'.str_pad((string)$r['id_peminjaman'],3,'0',STR_PAD_LEFT),'peminjam'=>$r['nama_lengkap'],'barang'=>$r['nama_barang'],'tanggal'=>date('d M Y',strtotime($r['tgl_pinjam'])),'status'=>'<span class="status status-'.e($r['status']).'">'.e(ucfirst($r['status'])).'</span>'],$recent);
echo '<div class="activity-intro"><h2>Aktivitas peminjaman</h2><a href="/peminjaman_barang/petugas/peminjaman/index.php">Lihat semua →</a></div>';
feature_table(['ID'=>'id','Peminjam'=>'peminjam','Barang'=>'barang','Tanggal'=>'tanggal','Status'=>'status'],$recent);
echo '<div class="quick-links"><a href="/peminjaman_barang/petugas/barang/index.php"><span>▦</span><strong>Kelola barang</strong><small>Tambah atau ubah inventaris</small><b>→</b></a><a href="/peminjaman_barang/admin/kategori/index.php"><span>◇</span><strong>Kelola kategori</strong><small>Atur kelompok barang</small><b>→</b></a><a href="/peminjaman_barang/admin/pengguna/index.php"><span>♙</span><strong>Kelola pengguna</strong><small>Atur akun</small><b>→</b></a></div>';
echo '<div class="quick-links"><a href="/peminjaman_barang/admin/aktivitas/index.php"><span>◷</span><strong>Log aktivitas</strong><small>Pantau transaksi terbaru</small><b>→</b></a><a href="/peminjaman_barang/admin/backup/index.php"><span>⇧</span><strong>Backup / Restore</strong><small>Simpan atau pulihkan database SQL</small><b>→</b></a><a href="/peminjaman_barang/petugas/laporan/index.php"><span>▤</span><strong>Cetak laporan</strong><small>Ringkasan transaksi peminjaman</small><b>→</b></a></div>';
feature_end();
