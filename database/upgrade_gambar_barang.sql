-- Jalankan satu kali setelah mengimpor db_peminjaman_barang.sql.
ALTER TABLE barang
  ADD COLUMN gambar VARCHAR(255) NULL AFTER barcode;
