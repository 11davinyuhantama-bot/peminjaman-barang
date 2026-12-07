-- Jalankan satu kali setelah upgrade_asset_labels.sql.
-- Satu baris pada tabel ini mewakili satu unit fisik dan satu kode label unik.
CREATE TABLE IF NOT EXISTS barang_unit (
  id_unit INT(11) NOT NULL AUTO_INCREMENT,
  id_barang INT(11) NOT NULL,
  kode_aset VARCHAR(20) NOT NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id_unit),
  UNIQUE KEY uq_barang_unit_kode (kode_aset),
  KEY idx_barang_unit_barang (id_barang),
  CONSTRAINT fk_barang_unit_barang FOREIGN KEY (id_barang)
    REFERENCES barang (id_barang) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
