<?php
require __DIR__ . '/config.php';
if (!empty($_SESSION['admin'])) { header('Location: dashboard.php'); exit; }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');
    try {
        $stmt = db()->prepare("SELECT id_user,nama_lengkap,username,password,role,status FROM users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        // Skema lampiran menyimpan SHA-256; password_hash juga didukung untuk akun baru.
        $valid = $user && (password_verify($password, $user['password']) || hash_equals(strtolower($user['password']), hash('sha256', $password)));
        if ($valid && $user['role'] === 'admin' && $user['status'] === 'aktif') {
            session_regenerate_id(true);
            $_SESSION['admin'] = ['id' => $user['id_user'], 'nama' => $user['nama_lengkap'], 'username' => $user['username']];
            $target = (string)($_SESSION['redirect_after_login'] ?? '/peminjaman_barang/dashboard.php');
            unset($_SESSION['redirect_after_login']);
            if (!str_starts_with($target, '/peminjaman_barang/')) $target = '/peminjaman_barang/dashboard.php';
            header('Location: '.$target); exit;
        }
        $error = 'Username atau password salah, atau akun bukan admin aktif.';
    } catch (Throwable $ex) {
        $error = 'Database belum terhubung. Pastikan MySQL aktif dan database sudah diimpor.';
    }
}
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Login Admin · Inventara</title><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/style.css"></head>
<body class="login-page"><main class="login-shell"><section class="login-art"><a class="brand brand-light" href="#"><span class="brand-mark">✳</span> inventara</a><div class="art-copy"><span class="eyebrow">SISTEM INVENTARIS SEKOLAH</span><h1>Semua aset,<br><em>terkendali.</em></h1><p>Kelola barang dan peminjaman dengan lebih teratur dalam satu tempat.</p></div><div class="art-bottom"><span class="art-orbit orbit-one"></span><span class="art-orbit orbit-two"></span><div class="floating-card"><span class="floating-icon">↗</span><div><small>Inventaris tertata</small><strong>Lebih mudah dipantau</strong></div><span class="spark">✦</span></div><span class="copyright">© 2026 Inventara · Sistem Peminjaman Barang</span></div></section><section class="login-form-wrap"><div class="login-form"><div class="mobile-brand brand"><span class="brand-mark">✳</span> inventara</div><div class="form-heading"><span class="eyebrow">SELAMAT DATANG KEMBALI</span><h2>Masuk ke akun admin</h2><p>Gunakan akun admin untuk mengelola inventaris.</p></div><?php if ($error): ?><div class="alert"><?= e($error) ?></div><?php endif; ?><form method="post" autocomplete="on"><label for="username">Username</label><div class="input-wrap"><span>◎</span><input id="username" name="username" type="text" placeholder="Masukkan username" autocomplete="username" required value="<?= e($_POST['username'] ?? '') ?>"></div><label for="password">Password</label><div class="input-wrap"><span>⌑</span><input id="password" name="password" type="password" placeholder="Masukkan password" autocomplete="current-password" required><button class="toggle-password" type="button" aria-label="Tampilkan password" onclick="const p=document.getElementById('password');p.type=p.type==='password'?'text':'password'">◉</button></div><button class="button button-primary login-button" type="submit">Masuk ke dashboard <span>→</span></button></form><p class="login-note"><span>▣</span> Halaman ini khusus untuk administrator.</p></div><div class="login-footer">Dibuat untuk membantu pengelolaan inventaris sekolah.</div></section></main></body></html>
