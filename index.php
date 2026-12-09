<?php
require __DIR__ . '/config.php';
if (auth_is_logged_in()) { $role=auth_current_user()['role'] ?? 'admin'; header('Location: '.match($role){'petugas'=>'petugas/index.php','peminjam'=>'siswa/index.php',default=>'admin/index.php'}); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    try {
        $user = auth_login(db(), $username, $password);
        if ($user) {
            $defaultTarget = match($user['role']) {'petugas'=>'/peminjaman_barang/petugas/index.php','peminjam'=>'/peminjaman_barang/siswa/index.php',default=>'/peminjaman_barang/admin/index.php'};
            $target = (string)($_SESSION['redirect_after_login'] ?? $defaultTarget);
            unset($_SESSION['redirect_after_login']);
            $allowedPrefix = match($user['role']) {'petugas'=>['/peminjaman_barang/petugas/'],'peminjam'=>['/peminjaman_barang/siswa/'],default=>['/peminjaman_barang/admin/','/peminjaman_barang/petugas/']};
            $targetAllowed = false;
            foreach($allowedPrefix as $prefix) if(str_starts_with($target,$prefix)) $targetAllowed=true;
            if (!$targetAllowed) $target = $defaultTarget;
            header('Location: '.$target); exit;
        }
        $error = 'Username atau password salah, atau akun belum aktif.';
    } catch (Throwable $ex) {
        $error = 'Database belum terhubung. Pastikan MySQL aktif dan database sudah diimpor.';
    }
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Login Admin · Inventara</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css"></head>
<body class="login-page"><main class="login-shell"><section class="login-art"><a class="brand brand-light" href="#"><span class="brand-mark">✳</span> inventara</a><div class="art-copy"><span class="eyebrow">SISTEM INVENTARIS SEKOLAH</span><h1>Semua aset,<br><em>terkendali.</em></h1><p>Kelola barang dan peminjaman dengan lebih teratur dalam satu tempat.</p></div><div class="art-bottom"><span class="art-orbit orbit-one"></span><span class="art-orbit orbit-two"></span><div class="floating-card"><span class="floating-icon">↗</span><div><small>Inventaris tertata</small><strong>Lebih mudah dipantau</strong></div><span class="spark">✦</span></div><span class="copyright">© 2026 Inventara · Sistem Peminjaman Barang</span></div></section><section class="login-form-wrap"><div class="login-form"><div class="mobile-brand brand"><span class="brand-mark">✳</span> inventara</div><div class="form-heading"><span class="eyebrow">SELAMAT DATANG KEMBALI</span><h2>Masuk ke Inventara</h2><p>Gunakan akun admin, petugas, atau siswa.</p></div><?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?><form method="post" autocomplete="on"><label for="username">Username</label><div class="input-wrap"><span>◎</span><input id="username" name="username" type="text" placeholder="Masukkan username" autocomplete="username" required value="<?= e($_POST['username'] ?? '') ?>"></div><label for="password">Password</label><div class="input-wrap"><span>⌑</span><input id="password" name="password" type="password" placeholder="Masukkan password" autocomplete="current-password" required><button class="toggle-password" type="button" aria-label="Tampilkan password" onclick="const p=document.getElementById('password');p.type=p.type==='password'?'text':'password'">◉</button></div><button class="button button-primary login-button" type="submit">Masuk ke dashboard <span>→</span></button></form><p class="login-note"><span>▣</span> Halaman disesuaikan dengan role akun Anda.</p></div><div class="login-footer">Dibuat untuk membantu pengelolaan inventaris sekolah.</div></section></main></body></html>
