<?php
require __DIR__.'/config.php';
if (!auth_is_logged_in()) {
    $_SESSION['redirect_after_login']='/peminjaman_barang/dashboard.php';
    header('Location: /peminjaman_barang/index.php'); exit;
}
$role=$_SESSION['admin']['role'] ?? 'admin';
$target=match($role){'petugas'=>'petugas/index.php','peminjam'=>'siswa/index.php',default=>'admin/index.php'};
header('Location: /peminjaman_barang/'.$target);
exit;
