-- Jalankan sekali di database db_peminjaman_barang untuk menambahkan akun petugas.
-- Jika username sudah ada, data tersebut diperbarui menjadi akun petugas aktif.
INSERT INTO users (nama_lengkap, username, password, role, status)
VALUES ('Petugas Inventaris', 'petugas', SHA2('petugas123', 256), 'petugas', 'aktif')
ON DUPLICATE KEY UPDATE
  nama_lengkap = VALUES(nama_lengkap),
  password = VALUES(password),
  role = 'petugas',
  status = 'aktif';
