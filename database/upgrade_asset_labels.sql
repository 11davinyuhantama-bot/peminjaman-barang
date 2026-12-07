-- Jalankan satu kali setelah mengimpor dump database.
-- IF NOT EXISTS menjaga kolom gambar jika migrasi foto sebelumnya sudah dijalankan.
ALTER TABLE barang
  ADD COLUMN IF NOT EXISTS gambar VARCHAR(255) NULL AFTER barcode,
  ADD COLUMN IF NOT EXISTS lokasi VARCHAR(100) NULL AFTER gambar,
  ADD COLUMN IF NOT EXISTS tahun_perolehan YEAR NULL AFTER lokasi,
  ADD COLUMN IF NOT EXISTS kode_kelompok VARCHAR(30) NULL AFTER tahun_perolehan,
  ADD COLUMN IF NOT EXISTS metode_label ENUM('unit','kelompok','bendera') NOT NULL DEFAULT 'kelompok' AFTER kode_kelompok;

-- Memetakan contoh data dari dump ke prefix kategori aset yang baru.
UPDATE barang SET kode_barang='LPT-0001', barcode='LPT-0001' WHERE id_barang=1 AND kode_barang='BRG-001';
UPDATE barang SET kode_barang='MSE-0001', barcode='MSE-0001' WHERE id_barang=2 AND kode_barang='BRG-002';
UPDATE barang SET kode_barang='RTR-0001', barcode='RTR-0001' WHERE id_barang=3 AND kode_barang='BRG-003';
UPDATE barang SET kode_barang='SWT-0001', barcode='SWT-0001' WHERE id_barang=4 AND kode_barang='BRG-004';
UPDATE barang SET kode_barang='TLS-0001', barcode='TLS-0001' WHERE id_barang=5 AND kode_barang='BRG-005';
UPDATE barang SET kode_barang='MTR-0001', barcode='MTR-0001' WHERE id_barang=6 AND kode_barang='BRG-006';
UPDATE barang SET kode_barang='TLS-0002', barcode='TLS-0002' WHERE id_barang=7 AND kode_barang='BRG-007';
UPDATE barang SET kode_barang='PRJ-0001', barcode='PRJ-0001' WHERE id_barang=8 AND kode_barang='BRG-008';
UPDATE barang SET kode_barang='KBD-0001', barcode='KBD-0001' WHERE id_barang=9 AND kode_barang='BRG-009';
-- Baris pada dump awal mencatat stok beberapa unit dalam satu baris.
UPDATE barang SET metode_label=IF(stok>1,'kelompok','unit');

CREATE TABLE IF NOT EXISTS urutan_kode_aset (
  prefix VARCHAR(3) NOT NULL PRIMARY KEY,
  nomor_terakhir INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO urutan_kode_aset (prefix, nomor_terakhir)
SELECT SUBSTRING_INDEX(kode_barang, '-', 1), MAX(CAST(SUBSTRING_INDEX(kode_barang, '-', -1) AS UNSIGNED))
FROM barang
WHERE kode_barang REGEXP '^[A-Z]{2,3}-[0-9]{4}$'
GROUP BY SUBSTRING_INDEX(kode_barang, '-', 1)
ON DUPLICATE KEY UPDATE nomor_terakhir=GREATEST(nomor_terakhir, VALUES(nomor_terakhir));
