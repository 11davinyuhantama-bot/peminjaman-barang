<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/** Validate an active account and start its session. */
function auth_login(PDO $pdo, string $username, string $password): ?array
{
    $stmt = $pdo->prepare('SELECT id_user,nama_lengkap,username,password,role,status FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([$username]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], ['admin', 'petugas', 'peminjam'], true) || $user['status'] !== 'aktif') {
        return null;
    }

    // Database dump lama memakai SHA-256; password_hash digunakan untuk akun baru.
    $passwordMatches = password_verify($password, $user['password'])
        || hash_equals(strtolower((string)$user['password']), hash('sha256', $password));
    if (!$passwordMatches) {
        return null;
    }

    session_regenerate_id(true);
    $_SESSION['admin'] = [
        'id' => (int)$user['id_user'],
        'nama' => $user['nama_lengkap'],
        'username' => $user['username'],
        'role' => $user['role'],
    ];
    return $_SESSION['admin'];
}

function auth_current_user(): ?array
{
    return isset($_SESSION['admin']) && is_array($_SESSION['admin']) ? $_SESSION['admin'] : null;
}

function auth_is_logged_in(): bool
{
    return auth_current_user() !== null;
}

function require_staff(): void
{
    if (!auth_is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/peminjaman_barang/admin/index.php';
        header('Location: /peminjaman_barang/index.php');
        exit;
    }

    // Sesi admin dari versi lama belum menyimpan role.
    $_SESSION['admin']['role'] ??= 'admin';
    if (!in_array($_SESSION['admin']['role'], ['admin', 'petugas'], true)) {
        http_response_code(403);
        exit('Akun tidak memiliki akses ke halaman ini.');
    }
}

function require_admin(): void
{
    require_staff();
    if (($_SESSION['admin']['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Halaman ini hanya dapat diakses administrator.');
    }
}

function require_student(): void
{
    if (!auth_is_logged_in()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/peminjaman_barang/siswa/index.php';
        header('Location: /peminjaman_barang/index.php');
        exit;
    }
    if (($_SESSION['admin']['role'] ?? '') !== 'peminjam') {
        http_response_code(403);
        exit('Halaman ini hanya dapat diakses siswa.');
    }
}

function auth_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
