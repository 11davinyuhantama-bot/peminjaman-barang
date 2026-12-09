<?php
require dirname(__DIR__, 2) . '/config.php';
require_staff();

// Filters apply to the borrowing date so the report period is predictable.
$date_is_valid = static function (string $value): bool {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
};

$start = trim((string) ($_GET['mulai'] ?? ''));
$end = trim((string) ($_GET['sampai'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$category = trim((string) ($_GET['kategori'] ?? ''));
$search = trim((string) ($_GET['cari'] ?? ''));
$allowed_statuses = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];
$error = '';

if (($start !== '' && !$date_is_valid($start)) || ($end !== '' && !$date_is_valid($end))) {
    $error = 'Format tanggal tidak valid.';
} elseif ($start !== '' && $end !== '' && $start > $end) {
    $error = 'Tanggal mulai harus sebelum atau sama dengan tanggal sampai.';
}
if ($status !== '' && !in_array($status, $allowed_statuses, true)) {
    $status = '';
}

$categories = db()->query('SELECT nama_kategori FROM kategori ORDER BY nama_kategori')->fetchAll(PDO::FETCH_COLUMN);
$sql = 'SELECT * FROM v_laporan_peminjaman WHERE 1=1';
$params = [];
if ($start !== '' && $date_is_valid($start)) {
    $sql .= ' AND tgl_pinjam >= ?';
    $params[] = $start;
}
if ($end !== '' && $date_is_valid($end)) {
    $sql .= ' AND tgl_pinjam <= ?';
    $params[] = $end;
}
if ($status !== '') {
    $sql .= ' AND status = ?';
    $params[] = $status;
}
if ($category !== '' && in_array($category, $categories, true)) {
    $sql .= ' AND nama_kategori = ?';
    $params[] = $category;
} else {
    $category = '';
}
if ($search !== '') {
    $sql .= ' AND (peminjam LIKE ? OR nama_barang LIKE ? OR nama_kategori LIKE ?)';
    $term = '%' . $search . '%';
    array_push($params, $term, $term, $term);
}
$sql .= ' ORDER BY tgl_pinjam DESC, id_peminjaman DESC';
$statement = db()->prepare($sql);
$statement->execute($params);
$rows = $statement->fetchAll(PDO::FETCH_ASSOC);

$total_items = array_sum(array_map(static fn ($row) => (int) $row['jumlah'], $rows));
$total_fines = array_sum(array_map(static fn ($row) => (float) $row['denda'], $rows));
$period = ($start !== '' ? date('d-m-Y', strtotime($start)) : 'Awal')
    . ' s.d. ' . ($end !== '' ? date('d-m-Y', strtotime($end)) : 'Sekarang');

feature_start('Laporan','laporan');
?>
<style>
.report-filters{display:flex;flex-wrap:wrap;align-items:end;gap:12px;margin-bottom:18px}
.report-filters label{display:grid;gap:6px;font-size:13px;font-weight:600;color:#374151}
.report-filters input,.report-filters select{min-width:150px;padding:9px 10px;border:1px solid #d1d5db;border-radius:7px;background:#fff;color:#111827}
.report-sheet{display:none;background:#fff;color:#111827}
.report-heading{text-align:center;border-bottom:2px solid #111827;padding-bottom:14px;margin-bottom:18px}
.report-heading h2{font-size:20px;margin:0 0 5px;letter-spacing:.5px}
.report-heading p{margin:0;color:#4b5563;font-size:13px}
.report-title{text-align:center;margin:18px 0}
.report-title h3{font-size:17px;margin:0 0 5px;text-transform:uppercase}
.report-title p{margin:0;font-size:13px;color:#374151}
.report-summary{display:flex;gap:24px;flex-wrap:wrap;margin:14px 0;font-size:13px}
.report-table-wrap{overflow-x:auto}
.report-table{width:100%;border-collapse:collapse;font-size:12px}
.report-table th,.report-table td{border:1px solid #9ca3af;padding:7px 8px;text-align:left;vertical-align:top}
.report-table th{background:#f3f4f6;text-align:center}
.report-table .center{text-align:center}
.report-signatures{display:flex;justify-content:space-between;gap:40px;margin:35px 20px 0;text-align:center;font-size:13px}
.report-signatures > div{width:220px}
.report-signatures .space{height:65px}
@media print{
 @page{size:A4 landscape;margin:12mm}
 body{background:#fff!important;color:#000!important}
 .sidebar,.topbar,.welcome-row,.app-footer,.report-filters,.report-actions,.alert,.data-panel{display:none!important}
 .main-area{margin:0!important;padding:0!important}
 .content{padding:0!important}
 .report-sheet{display:block;border:0;border-radius:0;padding:0;box-shadow:none}
 .report-heading{border-color:#000}
 .report-heading p,.report-title p{color:#222}
 .report-table{font-size:9px}
 .report-table th,.report-table td{border-color:#555;padding:5px}
 .report-table th{background:#eee!important;print-color-adjust:exact;-webkit-print-color-adjust:exact}
 tr{break-inside:avoid}
 .report-signatures{break-inside:avoid;margin-top:28px}
}
</style>

<form class="report-filters" method="get">
    <label>Tanggal pinjam mulai
        <input type="date" name="mulai" value="<?= e($start) ?>">
    </label>
    <label>Sampai tanggal
        <input type="date" name="sampai" value="<?= e($end) ?>">
    </label>
    <label>Status
        <select name="status">
            <option value="">Semua status</option>
            <?php foreach ($allowed_statuses as $option): ?>
                <option value="<?= e($option) ?>" <?= $status === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Kategori
        <select name="kategori">
            <option value="">Semua kategori</option>
            <?php foreach ($categories as $option): ?>
                <option value="<?= e($option) ?>" <?= $category === $option ? 'selected' : '' ?>><?= e($option) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Cari peminjam/barang
        <input type="search" name="cari" value="<?= e($search) ?>" placeholder="Masukkan kata kunci">
    </label>
    <button class="button" type="submit">Terapkan filter</button>
    <a class="button" href="<?= e(basename(__FILE__)) ?>">Reset</a>
</form>

<?php if ($error !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<div class="page-actions report-actions">
    <button class="button button-export" type="button" onclick="window.print()">Cetak laporan</button>
</div>

<?php
$table_rows = array_map(static function ($row) {
    return [
        'id' => '#PJM-' . str_pad((string) $row['id_peminjaman'], 3, '0', STR_PAD_LEFT),
        'peminjam' => $row['peminjam'],
        'barang' => $row['nama_barang'],
        'kategori' => $row['nama_kategori'],
        'jumlah' => (int) $row['jumlah'],
        'pinjam' => date('d M Y', strtotime($row['tgl_pinjam'])),
        'kembali' => !empty($row['tgl_kembali']) ? date('d M Y', strtotime($row['tgl_kembali'])) : '—',
        'denda' => rupiah($row['denda']),
        'status' => '<span class="status status-' . e($row['status']) . '">' . e(ucfirst($row['status'])) . '</span>',
    ];
}, $rows);
feature_table(['ID'=>'id','Peminjam'=>'peminjam','Barang'=>'barang','Kategori'=>'kategori','Jumlah'=>'jumlah','Tgl pinjam'=>'pinjam','Tgl kembali'=>'kembali','Denda'=>'denda','Status'=>'status'], $table_rows);
?>

<section class="report-sheet">
    <header class="report-heading">
        <h2>SMK PGRI 2 PONOROGO</h2>
        <p>Sistem Inventaris dan Peminjaman Barang</p>
    </header>
    <div class="report-title">
        <h3>Laporan Peminjaman dan Pengembalian Barang</h3>
        <p>Periode tanggal pinjam: <?= e($period) ?></p>
        <p>Dicetak: <?= e(date('d-m-Y H:i')) ?> WIB</p>
    </div>

    <div class="report-summary">
        <span><strong>Jumlah transaksi:</strong> <?= count($rows) ?></span>
        <span><strong>Total barang dipinjam:</strong> <?= $total_items ?></span>
        <span><strong>Total denda:</strong> <?= e(rupiah($total_fines)) ?></span>
    </div>

    <div class="report-table-wrap">
        <table class="report-table">
            <thead>
                <tr>
                    <th>No.</th><th>ID</th><th>Nama peminjam</th><th>Barang</th><th>Kategori</th>
                    <th>Jumlah</th><th>Tanggal pinjam</th><th>Rencana kembali</th><th>Tanggal kembali</th><th>Denda</th><th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td class="center" colspan="11">Tidak ada transaksi yang sesuai dengan filter.</td></tr>
                <?php else: ?>
                    <?php foreach ($rows as $index => $row): ?>
                        <tr>
                            <td class="center"><?= $index + 1 ?></td>
                            <td class="center">#PJM-<?= str_pad((string) $row['id_peminjaman'], 3, '0', STR_PAD_LEFT) ?></td>
                            <td><?= e($row['peminjam']) ?></td>
                            <td><?= e($row['nama_barang']) ?></td>
                            <td><?= e($row['nama_kategori']) ?></td>
                            <td class="center"><?= (int) $row['jumlah'] ?></td>
                            <td class="center"><?= e(date('d-m-Y', strtotime($row['tgl_pinjam']))) ?></td>
                            <td class="center"><?= !empty($row['tgl_kembali_rencana']) ? e(date('d-m-Y', strtotime($row['tgl_kembali_rencana']))) : '—' ?></td>
                            <td class="center"><?= !empty($row['tgl_kembali']) ? e(date('d-m-Y', strtotime($row['tgl_kembali']))) : '—' ?></td>
                            <td><?= e(rupiah($row['denda'])) ?></td>
                            <td><?= e(ucfirst($row['status'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="report-signatures">
        <div>
            <div>Mengetahui,<br>Kepala Sekolah</div>
            <div class="space"></div>
            <strong>( ........................................ )</strong>
        </div>
        <div>
            <div>Ponorogo, <?= e(date('d-m-Y')) ?><br>Petugas Inventaris</div>
            <div class="space"></div>
            <strong>( ........................................ )</strong>
        </div>
    </div>
</section>
<?php feature_end(); ?>
