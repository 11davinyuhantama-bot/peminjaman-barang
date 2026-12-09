<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

const DB_HOST = '127.0.0.1';
const DB_NAME = 'db_peminjaman_barang';
const DB_USER = 'root';
const DB_PASS = '';

function db(): PDO
{
    static $pdo;
    if (!$pdo) {
        $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function rupiah(mixed $value): string
{
    return 'Rp ' . number_format((float)$value, 0, ',', '.');
}

function save_barang_image(array $upload): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Gambar gagal diunggah.');
    if (($upload['size'] ?? 0) > 3 * 1024 * 1024) throw new RuntimeException('Ukuran gambar maksimal 3 MB.');
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($upload['tmp_name']);
    $extensions = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($extensions[$mime])) throw new RuntimeException('Format gambar harus JPG, PNG, atau WEBP.');
    $folder = __DIR__ . '/uploads/barang';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) throw new RuntimeException('Folder gambar tidak dapat dibuat.');
    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($upload['tmp_name'], $folder . '/' . $filename)) throw new RuntimeException('Gambar tidak dapat disimpan.');
    return 'uploads/barang/' . $filename;
}

function remove_barang_image(?string $path): void
{
    if (!$path || !preg_match('#^uploads/barang/[a-f0-9]{32}\.(jpg|png|webp)$#', $path)) return;
    $fullPath = __DIR__ . '/' . $path;
    if (is_file($fullPath)) @unlink($fullPath);
}

function next_asset_code(string $prefix): string
{
    $allowed = ['PC','RTR','MON','SWT','KBD','PRJ','MSE','MTR','LPT','TLS'];
    if (!in_array($prefix, $allowed, true)) throw new RuntimeException('Jenis kode aset tidak valid.');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('INSERT INTO urutan_kode_aset (prefix, nomor_terakhir) VALUES (?,1) ON DUPLICATE KEY UPDATE nomor_terakhir=nomor_terakhir+1');
        $stmt->execute([$prefix]);
        $stmt = $pdo->prepare('SELECT nomor_terakhir FROM urutan_kode_aset WHERE prefix=? FOR UPDATE');
        $stmt->execute([$prefix]);
        $number = (int)$stmt->fetchColumn();
        $pdo->commit();
        return $prefix . '-' . str_pad((string)$number, 4, '0', STR_PAD_LEFT);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function asset_schema_ready(): bool
{
    $columns = db()->query('SHOW COLUMNS FROM barang')->fetchAll(PDO::FETCH_COLUMN);
    if (array_diff(['gambar','lokasi','tahun_perolehan','kode_kelompok','metode_label'], $columns)) return false;
    $sequences = db()->query("SHOW TABLES LIKE 'urutan_kode_aset'")->fetchColumn();
    $units = db()->query("SHOW TABLES LIKE 'barang_unit'")->fetchColumn();
    return (bool)$sequences && (bool)$units;
}

function ensure_barang_unit_codes(int $idBarang): array
{
    $pdo=db();
    $stmt=$pdo->prepare("SELECT b.kode_barang,b.stok,(SELECT COALESCE(SUM(p.jumlah),0) FROM peminjaman p WHERE p.id_barang=b.id_barang AND p.status='disetujui') AS dipinjam FROM barang b WHERE b.id_barang=?");
    $stmt->execute([$idBarang]);
    $barang=$stmt->fetch();
    if(!$barang)return [];
    $parentCode=(string)$barang['kode_barang'];
    $stmt=$pdo->prepare('INSERT IGNORE INTO barang_unit (id_barang,kode_aset) VALUES (?,?)');
    $stmt->execute([$idBarang,$parentCode]);
    $stmt=$pdo->prepare('SELECT COUNT(*) FROM barang_unit WHERE id_barang=?');
    $stmt->execute([$idBarang]);
    $stmt=$pdo->prepare("SELECT COUNT(*) FROM barang_unit WHERE id_barang=? AND status='aktif'");
    $stmt->execute([$idBarang]);
    $active=(int)$stmt->fetchColumn();
    $target=max(0,(int)$barang['stok']+(int)$barang['dipinjam']);
    $prefix=explode('-',$parentCode,2)[0];
    while($active<$target){
        $code=next_asset_code($prefix);
        $insert=$pdo->prepare('INSERT INTO barang_unit (id_barang,kode_aset) VALUES (?,?)');
        $insert->execute([$idBarang,$code]);
        $active++;
    }
    if($active>$target){
        $remove=$active-$target;
        $stmt=$pdo->prepare("UPDATE barang_unit SET status='nonaktif' WHERE id_unit IN (SELECT id_unit FROM (SELECT id_unit FROM barang_unit WHERE id_barang=? AND status='aktif' ORDER BY id_unit DESC LIMIT {$remove}) AS units_to_archive)");
        $stmt->execute([$idBarang]);
    }
    $stmt=$pdo->prepare("SELECT kode_aset FROM barang_unit WHERE id_barang=? AND status='aktif' ORDER BY id_unit");
    $stmt->execute([$idBarang]);
    return array_column($stmt->fetchAll(),'kode_aset');
}

function require_asset_schema(): void
{
    if (asset_schema_ready()) return;
    http_response_code(503);
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Database perlu diperbarui</title><link rel="stylesheet" href="/peminjaman_barang/assets/style.css"><body class="scan-page"><main class="scan-card"><a class="brand" href="/peminjaman_barang/admin/index.php"><span class="brand-mark">✳</span> inventara</a><div class="alert">Database barang belum memiliki kolom dan tabel yang dibutuhkan untuk foto, lokasi, tahun perolehan, serta kode unik setiap unit.</div><h1>Jalankan migrasi database</h1><p>Di phpMyAdmin, pilih <strong>db_peminjaman_barang</strong>, buka tab <strong>SQL</strong>, lalu jalankan file <code>database/upgrade_asset_labels.sql</code> dan <code>database/upgrade_unit_codes.sql</code> dari folder proyek. Jalankan masing-masing satu kali, kemudian muat ulang halaman.</p><a class="button button-primary" href="/peminjaman_barang/admin/index.php">Kembali ke dashboard</a></main></body></html>';
    exit;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function check_csrf(): void
{
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) {
        http_response_code(400);
        exit('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

function flash(string $message = ''): ?string
{
    if ($message !== '') { $_SESSION['flash'] = $message; return null; }
    $value = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $value;
}

function feature_start(string $title, string $active): void
{
    $role = $_SESSION['admin']['role'] ?? 'admin';
    if ($role === 'peminjam') require_student(); else require_staff();
    $menus = match ($role) {
        'admin' => ['dashboard'=>'Dashboard','barang'=>'Data Barang','kategori'=>'Kategori','peminjaman'=>'Peminjaman','pengembalian'=>'Pengembalian','pengguna'=>'Pengguna','aktivitas'=>'Log Aktivitas','laporan'=>'Laporan','backup'=>'Backup / Restore'],
        'petugas' => ['dashboard'=>'Beranda Petugas','barang'=>'Data Barang','peminjaman'=>'Peminjaman','pengembalian'=>'Pengembalian','laporan'=>'Laporan'],
        default => ['dashboard'=>'Beranda Siswa','katalog'=>'Katalog Barang','ajukan'=>'Ajukan Peminjaman','riwayat'=>'Riwayat Saya'],
    };
    if (!isset($menus[$active])) {
        header('Location: '.match ($role) {'admin'=>'/peminjaman_barang/admin/index.php','petugas'=>'/peminjaman_barang/petugas/index.php',default=>'/peminjaman_barang/siswa/index.php'});
        exit;
    }
    $icons = ['dashboard'=>'◫','barang'=>'▦','kategori'=>'◇','peminjaman'=>'⇄','pengembalian'=>'↩','pengguna'=>'♙','aktivitas'=>'◷','laporan'=>'▤','backup'=>'⇧','katalog'=>'▦','ajukan'=>'＋','riwayat'=>'▤'];
    $name = $_SESSION['admin']['nama'] ?? ($role === 'peminjam' ? 'Siswa' : 'Pengguna');
    $pending = (int)db()->query("SELECT COUNT(*) FROM peminjaman WHERE status='menunggu'")->fetchColumn();
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>'.e($title).' · Inventara</title><link rel="stylesheet" href="/peminjaman_barang/assets/style.css"></head><body class="app-page">';
    $home = match ($role) {'admin'=>'/peminjaman_barang/admin/index.php','petugas'=>'/peminjaman_barang/petugas/index.php',default=>'/peminjaman_barang/siswa/index.php'};
    $roleLabel = match ($role) {'admin'=>'Administrator','petugas'=>'Petugas',default=>'Siswa'};
    $workspaceLabel = match ($role) {'admin'=>'Admin workspace','petugas'=>'Petugas workspace',default=>'Siswa workspace'};
    echo '<aside class="sidebar"><a class="brand" href="'.$home.'"><span class="brand-mark">✳</span> inventara</a><div class="workspace"><span class="workspace-icon">S</span><span><strong>SMK PGRI 2 Ponorogo</strong><small>'.e($workspaceLabel).'</small></span><span class="chevron">⌄</span></div><span class="nav-label">MENU UTAMA</span><nav class="nav-list">';
    foreach ($menus as $key=>$label) {
        $href = match ($role) {
            'admin' => match ($key) {'dashboard'=>$home,'barang'=>'/peminjaman_barang/petugas/barang/index.php','peminjaman'=>'/peminjaman_barang/petugas/peminjaman/index.php','pengembalian'=>'/peminjaman_barang/petugas/pengembalian/index.php','laporan'=>'/peminjaman_barang/petugas/laporan/index.php','backup'=>'/peminjaman_barang/admin/backup/index.php',default=>'/peminjaman_barang/admin/'.$key.'/index.php'},
            'petugas' => $key === 'dashboard' ? $home : '/peminjaman_barang/petugas/'.$key.'/index.php',
            default => match ($key) {'dashboard'=>$home,'katalog'=>'/peminjaman_barang/siswa/katalog.php','ajukan'=>'/peminjaman_barang/siswa/ajukan.php',default=>'/peminjaman_barang/siswa/riwayat.php'},
        };
        echo '<a class="nav-link '.($active===$key?'active':'').'" href="'.$href.'"><span class="nav-icon">'.$icons[$key].'</span>'.e($label).($key==='peminjaman'&&$pending?'<span class="nav-count">'.$pending.'</span>':'').'</a>';
    }
    echo '</nav><div class="sidebar-bottom"><div class="help-card"><span class="help-icon">✦</span><strong>Butuh bantuan?</strong><p>Hubungi pengelola sistem jika ada kendala.</p><a href="mailto:admin@example.com">Hubungi admin <span>↗</span></a></div><a class="profile" href="/peminjaman_barang/logout.php"><span class="avatar">'.e(strtoupper(substr($name,0,1))).'</span><span class="profile-info"><strong>'.e($name).'</strong><small>'.e($roleLabel).' · Keluar</small></span><span class="profile-menu">↗</span></a></div></aside>';
    echo '<main class="main-area"><header class="topbar"><div class="breadcrumb"><span>Workspace</span><b>/</b><strong>'.e($title).'</strong></div><div class="top-actions"><span class="top-date">'.date('d M Y').'</span><a class="avatar avatar-small" href="/peminjaman_barang/logout.php" title="Keluar">'.e(strtoupper(substr($name,0,1))).'</a></div></header><section class="content"><div class="welcome-row"><div><span class="eyebrow">SISTEM INVENTARIS SEKOLAH</span><h1>'.e($title).'</h1><p>Kelola data '.e(strtolower($title)).' sekolah.</p></div></div>';
    if ($message = flash()) echo '<div class="alert success">'.e($message).'</div>';
}

function feature_end(): void
{
    echo '<footer class="app-footer"><span>© 2026 <strong>Inventara</strong> · Sistem Peminjaman Barang</span><span>Pengelolaan inventaris sekolah <b>✦</b></span></footer></section></main></body></html>';
}

function feature_table(array $columns, array $rows): void
{
    echo '<section class="panel data-panel"><div class="panel-heading"><div><h2>Daftar data</h2><p>'.count($rows).' data tersimpan</p></div><div class="table-tools"><label class="search-box"><span>⌕</span><input type="search" placeholder="Cari data…" oninput="const q=this.value.toLowerCase();document.querySelectorAll(\'tbody tr\').forEach(r=>r.hidden=!r.innerText.toLowerCase().includes(q))"></label></div></div><div class="table-scroll"><table><thead><tr>';
    foreach ($columns as $label=>$key) echo '<th>'.e(strtoupper($label)).'</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($columns as $label=>$format) {
            $value = is_callable($format) ? $format($row) : (in_array($format, ['aksi','status'], true) ? ($row[$format] ?? '—') : e($row[$format] ?? '—'));
            echo '<td>'.$value.'</td>';
        }
        echo '</tr>';
    }
    if (!$rows) echo '<tr><td colspan="'.count($columns).'" class="empty">Belum ada data.</td></tr>';
    echo '</tbody></table></div><div class="table-bottom">Menampilkan '.count($rows).' data</div></section>';
}

function form_field(string $label, string $name, mixed $value = '', string $type = 'text', array $options = [], bool $required = true): void
{
    echo '<label class="form-field"><span>'.e($label).'</span>';
    if ($type === 'select') {
        echo '<select name="'.e($name).'" '.($required?'required':'').'>';
        if (!$options) echo '<option value="">Belum ada pilihan tersedia</option>';
        foreach ($options as $key=>$text) echo '<option value="'.e($key).'" '.((string)$value===(string)$key?'selected':'').'>'.e($text).'</option>';
        echo '</select>';
    } else echo '<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.($type==='number'?'min="0"':'').' '.($required?'required':'').'>';
    echo '</label>';
}
