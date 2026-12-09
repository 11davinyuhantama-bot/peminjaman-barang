<?php
require dirname(__DIR__,2).'/config.php';
require_admin();
feature_start('Log Aktivitas','aktivitas');
$rows=db()->query('SELECT l.id_log,l.aktivitas,l.keterangan,l.waktu,u.nama_lengkap,u.username FROM log_aktivitas l LEFT JOIN users u ON u.id_user=l.id_user ORDER BY l.waktu DESC,l.id_log DESC LIMIT 500')->fetchAll();
$rows=array_map(fn($r)=>[
    'id'=>'#'.(int)$r['id_log'],
    'pengguna'=>$r['nama_lengkap']?:($r['username']?:'Sistem'),
    'aktivitas'=>$r['aktivitas'],
    'keterangan'=>$r['keterangan']?:'—',
    'waktu'=>date('d M Y H:i:s',strtotime($r['waktu'])),
],$rows);
echo '<p>Menampilkan paling banyak 500 aktivitas terbaru yang tercatat oleh database.</p>';
feature_table(['ID'=>'id','Pengguna'=>'pengguna','Aktivitas'=>'aktivitas','Keterangan'=>'keterangan','Waktu'=>'waktu'],$rows);
feature_end();
