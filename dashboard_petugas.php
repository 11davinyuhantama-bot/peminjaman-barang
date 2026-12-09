<?php
require __DIR__.'/config.php';
require_staff();
if(($_SESSION['admin']['role'] ?? '')!=='petugas' && ($_SESSION['admin']['role'] ?? '')!=='admin'){
    http_response_code(403); exit('Akun tidak memiliki akses ke halaman ini.');
}
header('Location: /peminjaman_barang/petugas/index.php');
exit;
