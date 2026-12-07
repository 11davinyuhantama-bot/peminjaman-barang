<?php
require dirname(__DIR__) . '/config.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_asset_schema();
$ids = db()->query('SELECT id_barang FROM barang ORDER BY id_barang')->fetchAll(PDO::FETCH_COLUMN);
foreach ($ids as $id) {
    $codes = ensure_barang_unit_codes((int)$id);
    echo 'Barang #' . (int)$id . ': ' . count($codes) . " kode unit aktif\n";
}
