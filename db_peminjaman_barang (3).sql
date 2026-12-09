-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Waktu pembuatan: 09 Des 2026 pada 06.53
-- Versi server: 10.4.32-MariaDB
-- Versi PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `db_peminjaman_barang`
--

DELIMITER $$
--
-- Prosedur
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_ajukan_peminjaman` (IN `p_id_user` INT, IN `p_id_barang` INT, IN `p_jumlah` INT, IN `p_tgl_pinjam` DATE, IN `p_tgl_kembali` DATE)   BEGIN
  DECLARE v_user_id INT DEFAULT NULL;
  DECLARE v_active_units INT DEFAULT 0;
  DECLARE v_new_id INT DEFAULT 0;
  DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_user_id = NULL;
  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    RESIGNAL;
  END;

  START TRANSACTION;

  SELECT id_user INTO v_user_id
  FROM users
  WHERE id_user = p_id_user AND role = 'peminjam' AND status = 'aktif'
  FOR UPDATE;

  IF v_user_id IS NULL THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Pengajuan gagal: akun siswa tidak aktif';
  END IF;

  IF p_jumlah < 1 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Pengajuan gagal: jumlah unit harus minimal 1';
  END IF;

  SET v_active_units = fn_pinjam_aktif(p_id_user);
  IF v_active_units + p_jumlah > 3 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Pengajuan gagal: maksimal 3 unit aktif';
  END IF;

  INSERT INTO peminjaman
    (id_user, id_barang, jumlah, tgl_pinjam, tgl_kembali_rencana)
  VALUES
    (p_id_user, p_id_barang, p_jumlah, p_tgl_pinjam, p_tgl_kembali);

  SET v_new_id = LAST_INSERT_ID();
  COMMIT;
  SELECT v_new_id AS id_peminjaman;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_proses_pengembalian` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_tgl_kembali` DATE, IN `p_kondisi` VARCHAR(20))   BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_rencana DATE;
  DECLARE v_jumlah INT;
  DECLARE v_hari INT DEFAULT 0;
  DECLARE v_denda DECIMAL(10,2) DEFAULT 0;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    SELECT 'GAGAL: proses pengembalian dibatalkan' AS hasil;
  END;

  START TRANSACTION;

  SELECT status, tgl_kembali_rencana, jumlah
    INTO v_status, v_rencana, v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = p_id_peminjaman
  FOR UPDATE;

  IF v_status IS NULL OR v_status <> 'disetujui' THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Pengembalian hanya dapat dilakukan untuk peminjaman disetujui';
  END IF;

  SET v_hari = GREATEST(DATEDIFF(p_tgl_kembali, v_rencana), 0);
  SET v_denda = fn_hitung_denda(v_rencana, p_tgl_kembali, v_jumlah);

  INSERT INTO pengembalian
    (id_peminjaman, id_petugas, tgl_kembali, kondisi_kembali,
     hari_terlambat, denda)
  VALUES
    (p_id_peminjaman, p_id_petugas, p_tgl_kembali, p_kondisi,
     v_hari, v_denda);

  COMMIT;
  SELECT v_hari AS hari_terlambat, v_denda AS denda;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_setujui_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT)   proc: BEGIN
  DECLARE v_status VARCHAR(20);
  DECLARE v_id_barang INT;
  DECLARE v_jumlah INT;
  DECLARE v_stok INT;

  DECLARE EXIT HANDLER FOR SQLEXCEPTION
  BEGIN
    ROLLBACK;
    SELECT 'GAGAL: terjadi kesalahan saat menyetujui peminjaman' AS hasil;
  END;

  START TRANSACTION;

  SELECT status, id_barang, jumlah
    INTO v_status, v_id_barang, v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = p_id_peminjaman
  FOR UPDATE;

  IF v_status IS NULL OR v_status <> 'menunggu' THEN
    ROLLBACK;
    SELECT 'GAGAL: peminjaman tidak ditemukan atau status bukan menunggu' AS hasil;
    LEAVE proc;
  END IF;

  SELECT stok INTO v_stok
  FROM barang
  WHERE id_barang = v_id_barang
  FOR UPDATE;

  IF v_stok < v_jumlah THEN
    ROLLBACK;
    SELECT 'GAGAL: stok tidak mencukupi' AS hasil;
    LEAVE proc;
  END IF;

  UPDATE barang SET stok = stok - v_jumlah
  WHERE id_barang = v_id_barang;

  UPDATE peminjaman
  SET status = 'disetujui', id_petugas = p_id_petugas
  WHERE id_peminjaman = p_id_peminjaman;

  COMMIT;
  SELECT 'BERHASIL: peminjaman disetujui' AS hasil;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_tolak_peminjaman` (IN `p_id_peminjaman` INT, IN `p_id_petugas` INT, IN `p_catatan` VARCHAR(255))   BEGIN
  UPDATE peminjaman
  SET status = 'ditolak',
      id_petugas = p_id_petugas,
      catatan = p_catatan
  WHERE id_peminjaman = p_id_peminjaman
    AND status = 'menunggu';

  SELECT ROW_COUNT() AS jumlah_baris_diubah;
END$$

--
-- Fungsi
--
CREATE DEFINER=`root`@`localhost` FUNCTION `fn_hitung_denda` (`p_rencana` DATE, `p_kembali` DATE, `p_jumlah` INT) RETURNS DECIMAL(10,2) DETERMINISTIC BEGIN
  DECLARE v_hari INT DEFAULT 0;
  SET v_hari = GREATEST(DATEDIFF(p_kembali, p_rencana), 0);
  RETURN v_hari * p_jumlah * 2000.00;
END$$

CREATE DEFINER=`root`@`localhost` FUNCTION `fn_pinjam_aktif` (`p_id_user` INT) RETURNS INT(11) READS SQL DATA BEGIN
  DECLARE v_total INT DEFAULT 0;
  SELECT COALESCE(SUM(jumlah), 0) INTO v_total
  FROM peminjaman
  WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');
  RETURN v_total;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `barang`
--

CREATE TABLE `barang` (
  `id_barang` int(11) NOT NULL,
  `id_kategori` int(11) NOT NULL,
  `kode_barang` varchar(20) NOT NULL,
  `barcode` varchar(30) DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `lokasi` varchar(100) DEFAULT NULL,
  `tahun_perolehan` year(4) DEFAULT NULL,
  `kode_kelompok` varchar(30) DEFAULT NULL,
  `metode_label` enum('unit','kelompok','bendera') NOT NULL DEFAULT 'kelompok',
  `nama_barang` varchar(100) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `kondisi` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `keterangan` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `barang`
--

INSERT INTO `barang` (`id_barang`, `id_kategori`, `kode_barang`, `barcode`, `gambar`, `lokasi`, `tahun_perolehan`, `kode_kelompok`, `metode_label`, `nama_barang`, `stok`, `kondisi`, `keterangan`) VALUES
(1, 1, 'LPT-0001', 'LPT-0001', 'uploads/barang/7ac72d18fa95532a51610aa7fdb36fb4.jpg', NULL, NULL, NULL, 'kelompok', 'Laptop Praktik', 9, 'baik', NULL),
(2, 1, 'MSE-0001', 'MSE-0001', 'uploads/barang/59f1c1c06d046ce451843f58fa4830d8.jpg', NULL, NULL, NULL, 'kelompok', 'Mouse USB', 12, 'baik', NULL),
(3, 2, 'RTR-0001', 'RTR-0001', 'uploads/barang/f9223222a769eded20f79a0cc2ef9a2d.jpg', NULL, NULL, NULL, 'kelompok', 'Router MikroTik', 5, 'baik', NULL),
(4, 2, 'SWT-0001', 'SWT-0001', 'uploads/barang/e9ed01220cbab759a05aee2bff7b9f04.jpg', NULL, NULL, NULL, 'kelompok', 'Switch 8 Port', 6, 'baik', NULL),
(5, 2, 'TLS-0001', 'TLS-0001', 'uploads/barang/53b9bdc1388fa616f24444f7a14bad8d.jpg', NULL, NULL, NULL, 'kelompok', 'Crimping Tool', 5, 'baik', NULL),
(6, 3, 'MTR-0001', 'MTR-0001', 'uploads/barang/ec56cc376762e275f12eb822d6c9f010.jpg', NULL, NULL, NULL, 'kelompok', 'Multimeter Digital', 7, 'baik', NULL),
(7, 3, 'TLS-0002', 'TLS-0002', 'uploads/barang/006e405ea3c357a62a4706773ad1a069.jpg', NULL, NULL, NULL, 'kelompok', 'Solder Set', 5, 'rusak ringan', NULL),
(8, 4, 'PRJ-0001', 'PRJ-0001', 'uploads/barang/28c24dfa6c7ff962eb08d01214127fcb.jpg', NULL, NULL, NULL, 'kelompok', 'Proyektor', 3, 'baik', NULL),
(9, 1, 'KBD-0001', 'KBD-0001', 'uploads/barang/f51bc3089c46418bc18e943e564fb15a.jpg', NULL, NULL, NULL, 'kelompok', 'Keyboard USB', 12, 'baik', NULL);

--
-- Trigger `barang`
--
DELIMITER $$
CREATE TRIGGER `trg_alat_bu_cek_stok` BEFORE UPDATE ON `barang` FOR EACH ROW BEGIN
  IF NEW.stok < 0 THEN
    SIGNAL SQLSTATE '45000'
      SET MESSAGE_TEXT = 'Stok alat tidak boleh negatif';
  END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_barang_bi_barcode` BEFORE INSERT ON `barang` FOR EACH ROW BEGIN
  IF NEW.barcode IS NULL OR NEW.barcode = '' THEN
    SET NEW.barcode = NEW.kode_barang;
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `barang_unit`
--

CREATE TABLE `barang_unit` (
  `id_unit` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `kode_aset` varchar(20) NOT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `barang_unit`
--

INSERT INTO `barang_unit` (`id_unit`, `id_barang`, `kode_aset`, `status`, `created_at`) VALUES
(1, 1, 'LPT-0001', 'aktif', '2026-12-07 06:06:10'),
(2, 1, 'LPT-0002', 'aktif', '2026-12-07 06:06:10'),
(3, 1, 'LPT-0003', 'aktif', '2026-12-07 06:06:10'),
(4, 1, 'LPT-0004', 'aktif', '2026-12-07 06:06:10'),
(5, 1, 'LPT-0005', 'aktif', '2026-12-07 06:06:10'),
(6, 1, 'LPT-0006', 'aktif', '2026-12-07 06:06:10'),
(7, 1, 'LPT-0007', 'aktif', '2026-12-07 06:06:10'),
(8, 1, 'LPT-0008', 'aktif', '2026-12-07 06:06:10'),
(9, 1, 'LPT-0009', 'aktif', '2026-12-07 06:06:10'),
(10, 1, 'LPT-0010', 'aktif', '2026-12-07 06:06:10'),
(11, 2, 'MSE-0001', 'aktif', '2026-12-07 06:06:10'),
(12, 2, 'MSE-0002', 'aktif', '2026-12-07 06:06:10'),
(13, 2, 'MSE-0003', 'aktif', '2026-12-07 06:06:10'),
(14, 2, 'MSE-0004', 'aktif', '2026-12-07 06:06:10'),
(15, 2, 'MSE-0005', 'aktif', '2026-12-07 06:06:10'),
(16, 2, 'MSE-0006', 'aktif', '2026-12-07 06:06:10'),
(17, 2, 'MSE-0007', 'aktif', '2026-12-07 06:06:10'),
(18, 2, 'MSE-0008', 'aktif', '2026-12-07 06:06:10'),
(19, 2, 'MSE-0009', 'aktif', '2026-12-07 06:06:10'),
(20, 2, 'MSE-0010', 'aktif', '2026-12-07 06:06:10'),
(21, 2, 'MSE-0011', 'aktif', '2026-12-07 06:06:10'),
(22, 2, 'MSE-0012', 'aktif', '2026-12-07 06:06:10'),
(23, 2, 'MSE-0013', 'aktif', '2026-12-07 06:06:10'),
(24, 2, 'MSE-0014', 'aktif', '2026-12-07 06:06:10'),
(25, 2, 'MSE-0015', 'aktif', '2026-12-07 06:06:10'),
(26, 3, 'RTR-0001', 'aktif', '2026-12-07 06:06:10'),
(27, 3, 'RTR-0002', 'aktif', '2026-12-07 06:06:10'),
(28, 3, 'RTR-0003', 'aktif', '2026-12-07 06:06:10'),
(29, 3, 'RTR-0004', 'aktif', '2026-12-07 06:06:10'),
(30, 3, 'RTR-0005', 'aktif', '2026-12-07 06:06:10'),
(31, 4, 'SWT-0001', 'aktif', '2026-12-07 06:06:10'),
(32, 4, 'SWT-0002', 'aktif', '2026-12-07 06:06:10'),
(33, 4, 'SWT-0003', 'aktif', '2026-12-07 06:06:10'),
(34, 4, 'SWT-0004', 'aktif', '2026-12-07 06:06:10'),
(35, 4, 'SWT-0005', 'aktif', '2026-12-07 06:06:10'),
(36, 4, 'SWT-0006', 'aktif', '2026-12-07 06:06:10'),
(37, 5, 'TLS-0001', 'aktif', '2026-12-07 06:06:10'),
(38, 5, 'TLS-0003', 'aktif', '2026-12-07 06:06:10'),
(39, 5, 'TLS-0004', 'aktif', '2026-12-07 06:06:10'),
(40, 5, 'TLS-0005', 'aktif', '2026-12-07 06:06:10'),
(41, 5, 'TLS-0006', 'aktif', '2026-12-07 06:06:10'),
(42, 5, 'TLS-0007', 'aktif', '2026-12-07 06:06:10'),
(43, 5, 'TLS-0008', 'aktif', '2026-12-07 06:06:10'),
(44, 5, 'TLS-0009', 'aktif', '2026-12-07 06:06:10'),
(45, 6, 'MTR-0001', 'aktif', '2026-12-07 06:06:10'),
(46, 6, 'MTR-0002', 'aktif', '2026-12-07 06:06:10'),
(47, 6, 'MTR-0003', 'aktif', '2026-12-07 06:06:10'),
(48, 6, 'MTR-0004', 'aktif', '2026-12-07 06:06:10'),
(49, 6, 'MTR-0005', 'aktif', '2026-12-07 06:06:10'),
(50, 6, 'MTR-0006', 'aktif', '2026-12-07 06:06:10'),
(51, 6, 'MTR-0007', 'aktif', '2026-12-07 06:06:10'),
(52, 7, 'TLS-0002', 'aktif', '2026-12-07 06:06:10'),
(53, 7, 'TLS-0010', 'aktif', '2026-12-07 06:06:10'),
(54, 7, 'TLS-0011', 'aktif', '2026-12-07 06:06:10'),
(55, 7, 'TLS-0012', 'aktif', '2026-12-07 06:06:10'),
(56, 7, 'TLS-0013', 'aktif', '2026-12-07 06:06:10'),
(57, 8, 'PRJ-0001', 'aktif', '2026-12-07 06:06:10'),
(58, 8, 'PRJ-0002', 'aktif', '2026-12-07 06:06:10'),
(59, 8, 'PRJ-0003', 'aktif', '2026-12-07 06:06:10'),
(60, 9, 'KBD-0001', 'aktif', '2026-12-07 06:06:10'),
(61, 9, 'KBD-0002', 'aktif', '2026-12-07 06:06:10'),
(62, 9, 'KBD-0003', 'aktif', '2026-12-07 06:06:10'),
(63, 9, 'KBD-0004', 'aktif', '2026-12-07 06:06:10'),
(64, 9, 'KBD-0005', 'aktif', '2026-12-07 06:06:10'),
(65, 9, 'KBD-0006', 'aktif', '2026-12-07 06:06:10'),
(66, 9, 'KBD-0007', 'aktif', '2026-12-07 06:06:10'),
(67, 9, 'KBD-0008', 'aktif', '2026-12-07 06:06:10'),
(68, 9, 'KBD-0009', 'aktif', '2026-12-07 06:06:10'),
(69, 9, 'KBD-0010', 'aktif', '2026-12-07 06:06:10'),
(70, 9, 'KBD-0011', 'aktif', '2026-12-07 06:06:10'),
(71, 9, 'KBD-0012', 'aktif', '2026-12-07 06:06:10');

-- --------------------------------------------------------

--
-- Struktur dari tabel `kategori`
--

CREATE TABLE `kategori` (
  `id_kategori` int(11) NOT NULL,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `kategori`
--

INSERT INTO `kategori` (`id_kategori`, `nama_kategori`, `deskripsi`) VALUES
(1, 'Komputer', 'Peralatan komputer'),
(2, 'Jaringan', 'Peralatan jaringan'),
(3, 'Elektronika', 'Peralatan elektronika'),
(4, 'Presentasi', 'Peralatan presentasi');

-- --------------------------------------------------------

--
-- Struktur dari tabel `log_aktivitas`
--

CREATE TABLE `log_aktivitas` (
  `id_log` int(11) NOT NULL,
  `id_user` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `waktu` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `log_aktivitas`
--

INSERT INTO `log_aktivitas` (`id_log`, `id_user`, `aktivitas`, `keterangan`, `waktu`) VALUES
(1, 4, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 1, jumlah 2', '2026-12-07 02:45:30'),
(2, 2, 'STATUS DISETUJUI', 'Status peminjaman ID 1 berubah dari menunggu menjadi disetujui', '2026-12-07 02:45:31'),
(3, 2, 'STATUS DIKEMBALIKAN', 'Status peminjaman ID 1 berubah dari disetujui menjadi dikembalikan', '2026-12-07 02:45:44'),
(4, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 2, jumlah 5', '2026-12-07 02:48:29'),
(5, 2, 'STATUS DITOLAK', 'Status peminjaman ID 2 berubah dari menunggu menjadi ditolak', '2026-12-07 02:48:29'),
(6, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 3, jumlah 1', '2026-12-07 02:49:07'),
(7, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 4, jumlah 1', '2026-12-07 02:49:07'),
(8, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 5, jumlah 1', '2026-12-07 02:49:07'),
(9, 4, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 6, jumlah 1', '2026-12-07 02:58:09'),
(10, 5, 'STATUS DITOLAK', 'Status peminjaman ID 4 berubah dari menunggu menjadi ditolak', '2026-12-09 00:30:14'),
(11, 2, 'STATUS DIKEMBALIKAN', 'Status peminjaman ID 6 berubah dari disetujui menjadi dikembalikan', '2026-12-09 00:30:29'),
(12, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 7, jumlah 1', '2026-12-09 02:21:13'),
(13, 1, 'STATUS DISETUJUI', 'Status peminjaman ID 7 berubah dari menunggu menjadi disetujui', '2026-12-09 02:31:19'),
(14, 1, 'STATUS DIKEMBALIKAN', 'Status peminjaman ID 7 berubah dari disetujui menjadi dikembalikan', '2026-12-09 02:31:34'),
(15, 3, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 8, jumlah 1', '2026-12-09 02:35:28'),
(16, 6, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 9, jumlah 1', '2026-12-09 03:20:09'),
(17, 5, 'STATUS DISETUJUI', 'Status peminjaman ID 9 berubah dari menunggu menjadi disetujui', '2026-12-09 03:20:31'),
(18, 6, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 10, jumlah 3', '2026-12-09 03:21:49'),
(19, 6, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 11, jumlah 1', '2026-12-09 03:21:58'),
(20, 5, 'STATUS DISETUJUI', 'Status peminjaman ID 11 berubah dari menunggu menjadi disetujui', '2026-12-09 03:23:08'),
(21, 5, 'STATUS DISETUJUI', 'Status peminjaman ID 10 berubah dari menunggu menjadi disetujui', '2026-12-09 03:27:57'),
(22, 5, 'STATUS DIKEMBALIKAN', 'Status peminjaman ID 9 berubah dari disetujui menjadi dikembalikan', '2026-12-09 03:41:40'),
(23, 7, 'PENGAJUAN PEMINJAMAN', 'Pengajuan peminjaman ID 12, jumlah 3', '2026-12-09 03:48:18'),
(24, 5, 'STATUS DISETUJUI', 'Status peminjaman ID 12 berubah dari menunggu menjadi disetujui', '2026-12-09 03:50:01');

-- --------------------------------------------------------

--
-- Struktur dari tabel `peminjaman`
--

CREATE TABLE `peminjaman` (
  `id_peminjaman` int(11) NOT NULL,
  `id_user` int(11) NOT NULL,
  `id_barang` int(11) NOT NULL,
  `id_petugas` int(11) DEFAULT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `tgl_pengajuan` datetime NOT NULL DEFAULT current_timestamp(),
  `tgl_pinjam` date NOT NULL,
  `tgl_kembali_rencana` date NOT NULL,
  `status` enum('menunggu','disetujui','ditolak','dikembalikan') NOT NULL DEFAULT 'menunggu',
  `catatan` varchar(255) DEFAULT NULL
) ;

--
-- Dumping data untuk tabel `peminjaman`
--

INSERT INTO `peminjaman` (`id_peminjaman`, `id_user`, `id_barang`, `id_petugas`, `jumlah`, `tgl_pengajuan`, `tgl_pinjam`, `tgl_kembali_rencana`, `status`, `catatan`) VALUES
(1, 4, 3, 2, 2, '2026-12-07 09:45:30', '2026-12-07', '2026-12-09', 'dikembalikan', NULL),
(2, 3, 8, 2, 5, '2026-12-07 09:48:29', '2026-12-07', '2026-12-09', 'ditolak', 'Stok tidak mencukupi'),
(3, 3, 1, NULL, 1, '2026-12-07 09:49:07', '2026-12-07', '2026-12-10', 'menunggu', NULL),
(4, 3, 2, 5, 1, '2026-12-07 09:49:07', '2026-12-07', '2026-12-10', 'ditolak', NULL),
(5, 3, 4, NULL, 1, '2026-12-07 09:49:07', '2026-12-07', '2026-12-10', 'menunggu', NULL),
(6, 4, 6, 2, 1, '2026-12-07 09:58:09', '2026-11-27', '2026-12-02', 'dikembalikan', NULL),
(7, 3, 5, 1, 1, '2026-12-09 09:21:13', '2026-12-09', '2026-12-12', 'dikembalikan', NULL),
(8, 3, 9, NULL, 1, '2026-12-09 09:35:28', '2026-12-09', '2026-12-12', 'menunggu', NULL),
(9, 6, 9, 5, 1, '2026-12-09 10:20:09', '2026-12-09', '2026-12-12', 'dikembalikan', NULL),
(10, 6, 2, 5, 3, '2026-12-09 10:21:49', '2026-12-09', '2026-12-12', 'disetujui', NULL),
(11, 6, 1, 5, 1, '2026-12-09 10:21:58', '2026-12-09', '2026-12-12', 'disetujui', NULL),
(12, 7, 5, 5, 3, '2026-12-09 10:48:18', '2026-12-09', '2026-12-12', 'disetujui', NULL);

--
-- Trigger `peminjaman`
--
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_ai_log` AFTER INSERT ON `peminjaman` FOR EACH ROW BEGIN
  INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
  VALUES (
    NEW.id_user,
    'PENGAJUAN PEMINJAMAN',
    CONCAT('Pengajuan peminjaman ID ', NEW.id_peminjaman,
           ', jumlah ', NEW.jumlah)
  );
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_peminjaman_au_log` AFTER UPDATE ON `peminjaman` FOR EACH ROW BEGIN
  IF OLD.status <> NEW.status THEN
    INSERT INTO log_aktivitas (id_user, aktivitas, keterangan)
    VALUES (
      COALESCE(NEW.id_petugas, NEW.id_user),
      CONCAT('STATUS ', UPPER(NEW.status)),
      CONCAT('Status peminjaman ID ', NEW.id_peminjaman,
             ' berubah dari ', OLD.status, ' menjadi ', NEW.status)
    );
  END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id_pengembalian` int(11) NOT NULL,
  `id_peminjaman` int(11) NOT NULL,
  `id_petugas` int(11) NOT NULL,
  `tgl_kembali` date NOT NULL,
  `kondisi_kembali` enum('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
  `hari_terlambat` int(11) NOT NULL DEFAULT 0,
  `denda` decimal(10,2) NOT NULL DEFAULT 0.00,
  `catatan` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_peminjaman`, `id_petugas`, `tgl_kembali`, `kondisi_kembali`, `hari_terlambat`, `denda`, `catatan`) VALUES
(1, 1, 2, '2026-12-13', 'baik', 4, 16000.00, NULL),
(2, 6, 5, '2026-12-09', 'baik', 7, 14000.00, NULL),
(3, 7, 1, '2026-12-09', 'rusak ringan', 0, 0.00, NULL),
(4, 9, 5, '2026-12-09', 'baik', 0, 0.00, NULL);

--
-- Trigger `pengembalian`
--
DELIMITER $$
CREATE TRIGGER `trg_pengembalian_ai` AFTER INSERT ON `pengembalian` FOR EACH ROW BEGIN
  DECLARE v_id_barang INT;
  DECLARE v_jumlah INT;

  SELECT id_barang, jumlah
    INTO v_id_barang, v_jumlah
  FROM peminjaman
  WHERE id_peminjaman = NEW.id_peminjaman;

  UPDATE barang
  SET stok = stok + v_jumlah
  WHERE id_barang = v_id_barang;

  UPDATE peminjaman
  SET status = 'dikembalikan'
  WHERE id_peminjaman = NEW.id_peminjaman;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Struktur dari tabel `urutan_kode_aset`
--

CREATE TABLE `urutan_kode_aset` (
  `prefix` varchar(3) NOT NULL,
  `nomor_terakhir` int(10) UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `urutan_kode_aset`
--

INSERT INTO `urutan_kode_aset` (`prefix`, `nomor_terakhir`) VALUES
('KBD', 12),
('LPT', 10),
('MSE', 15),
('MTR', 7),
('PC', 1),
('PRJ', 3),
('RTR', 5),
('SWT', 6),
('TLS', 13);

-- --------------------------------------------------------

--
-- Struktur dari tabel `users`
--

CREATE TABLE `users` (
  `id_user` int(11) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('admin','petugas','peminjam') NOT NULL DEFAULT 'peminjam',
  `no_telp` varchar(15) DEFAULT NULL,
  `status` enum('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data untuk tabel `users`
--

INSERT INTO `users` (`id_user`, `nama_lengkap`, `username`, `password`, `role`, `no_telp`, `status`, `created_at`) VALUES
(1, 'Administrator', 'admin', '240be518fabd2724ddb6f04eeb1da5967448d7e831c08c8fa822809f74c720a9', 'admin', '081200000001', 'aktif', '2026-12-07 02:29:27'),
(2, 'Budi Petugas', 'petugas1', '2dad904f71aa0dcf6ea1addaa084a5865ffe448e4d3f900668e1cc7e7b6153d7', 'petugas', '081200000002', 'aktif', '2026-12-07 02:29:27'),
(3, 'Siti Aminah', 'siswa1', 'ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9', 'peminjam', '081200000003', 'aktif', '2026-12-07 02:29:27'),
(4, 'Andi Pratama', 'siswa2', 'ca82d8a67832679fdc39c9156f087e31236b833ee7371eb3d6e081aeb90016c9', 'peminjam', '081200000004', 'aktif', '2026-12-07 02:29:27'),
(5, 'Petugas Inventaris', 'petugas', '2dad904f71aa0dcf6ea1addaa084a5865ffe448e4d3f900668e1cc7e7b6153d7', 'petugas', NULL, 'aktif', '2026-12-09 00:29:37'),
(6, 'davin', 'yuhan', '$2y$10$WEAAq5f89UhiNvE.6LgHROASCFv/Ez75f265n/60jXAVJ/sirpCv2', 'peminjam', '111111111111', 'aktif', '2026-12-09 03:19:48'),
(7, 'yuhan', 'davin', '$2y$10$3j6sPlSKH8ju1WeSV9BBLeuGyW.hetKBc85EnqyZIKNDMR.3FM8sq', 'peminjam', '11111111122', 'aktif', '2026-12-09 03:42:50');

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_inventaris_alat`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_inventaris_alat` (
`id_barang` int(11)
,`kode_barang` varchar(20)
,`barcode` varchar(30)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`kondisi` enum('baik','rusak ringan','rusak berat')
,`stok_tersedia` int(11)
,`sedang_dipinjam` decimal(32,0)
,`total_aset` decimal(33,0)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_inventaris_barang`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_inventaris_barang` (
`id_barang` int(11)
,`kode_barang` varchar(20)
,`barcode` varchar(30)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`kondisi` enum('baik','rusak ringan','rusak berat')
,`stok_tersedia` int(11)
,`sedang_dipinjam` decimal(32,0)
,`total_aset` decimal(33,0)
);

-- --------------------------------------------------------

--
-- Stand-in struktur untuk tampilan `v_laporan_peminjaman`
-- (Lihat di bawah untuk tampilan aktual)
--
CREATE TABLE `v_laporan_peminjaman` (
`id_peminjaman` int(11)
,`peminjam` varchar(100)
,`nama_barang` varchar(100)
,`nama_kategori` varchar(50)
,`jumlah` int(11)
,`tgl_pinjam` date
,`tgl_kembali_rencana` date
,`tgl_kembali` date
,`denda` decimal(10,2)
,`status` enum('menunggu','disetujui','ditolak','dikembalikan')
);

-- --------------------------------------------------------

--
-- Struktur untuk view `v_inventaris_alat`
--
DROP TABLE IF EXISTS `v_inventaris_alat`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_alat`  AS SELECT `v_inventaris_barang`.`id_barang` AS `id_barang`, `v_inventaris_barang`.`kode_barang` AS `kode_barang`, `v_inventaris_barang`.`barcode` AS `barcode`, `v_inventaris_barang`.`nama_barang` AS `nama_barang`, `v_inventaris_barang`.`nama_kategori` AS `nama_kategori`, `v_inventaris_barang`.`kondisi` AS `kondisi`, `v_inventaris_barang`.`stok_tersedia` AS `stok_tersedia`, `v_inventaris_barang`.`sedang_dipinjam` AS `sedang_dipinjam`, `v_inventaris_barang`.`total_aset` AS `total_aset` FROM `v_inventaris_barang` ;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_inventaris_barang`
--
DROP TABLE IF EXISTS `v_inventaris_barang`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_inventaris_barang`  AS SELECT `b`.`id_barang` AS `id_barang`, `b`.`kode_barang` AS `kode_barang`, `b`.`barcode` AS `barcode`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, `b`.`kondisi` AS `kondisi`, `b`.`stok` AS `stok_tersedia`, coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `sedang_dipinjam`, `b`.`stok`+ coalesce(sum(case when `p`.`status` = 'disetujui' then `p`.`jumlah` else 0 end),0) AS `total_aset` FROM ((`barang` `b` join `kategori` `k` on(`k`.`id_kategori` = `b`.`id_kategori`)) left join `peminjaman` `p` on(`p`.`id_barang` = `b`.`id_barang`)) GROUP BY `b`.`id_barang`, `b`.`kode_barang`, `b`.`barcode`, `b`.`nama_barang`, `k`.`nama_kategori`, `b`.`kondisi`, `b`.`stok` ;

-- --------------------------------------------------------

--
-- Struktur untuk view `v_laporan_peminjaman`
--
DROP TABLE IF EXISTS `v_laporan_peminjaman`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_laporan_peminjaman`  AS SELECT `p`.`id_peminjaman` AS `id_peminjaman`, `u`.`nama_lengkap` AS `peminjam`, `b`.`nama_barang` AS `nama_barang`, `k`.`nama_kategori` AS `nama_kategori`, `p`.`jumlah` AS `jumlah`, `p`.`tgl_pinjam` AS `tgl_pinjam`, `p`.`tgl_kembali_rencana` AS `tgl_kembali_rencana`, `pg`.`tgl_kembali` AS `tgl_kembali`, coalesce(`pg`.`denda`,0) AS `denda`, `p`.`status` AS `status` FROM ((((`peminjaman` `p` join `users` `u` on(`u`.`id_user` = `p`.`id_user`)) join `barang` `b` on(`b`.`id_barang` = `p`.`id_barang`)) join `kategori` `k` on(`k`.`id_kategori` = `b`.`id_kategori`)) left join `pengembalian` `pg` on(`pg`.`id_peminjaman` = `p`.`id_peminjaman`)) ;

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD PRIMARY KEY (`id_barang`),
  ADD UNIQUE KEY `kode_barang` (`kode_barang`),
  ADD UNIQUE KEY `uq_barang_barcode` (`barcode`),
  ADD KEY `fk_barang_kategori` (`id_kategori`),
  ADD KEY `idx_barang_nama_barang` (`nama_barang`);

--
-- Indeks untuk tabel `barang_unit`
--
ALTER TABLE `barang_unit`
  ADD PRIMARY KEY (`id_unit`),
  ADD UNIQUE KEY `uq_barang_unit_kode` (`kode_aset`),
  ADD KEY `idx_barang_unit_barang` (`id_barang`);

--
-- Indeks untuk tabel `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id_kategori`),
  ADD UNIQUE KEY `nama_kategori` (`nama_kategori`);

--
-- Indeks untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`id_log`),
  ADD KEY `fk_log_user` (`id_user`),
  ADD KEY `idx_log_waktu` (`waktu`);

--
-- Indeks untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`id_peminjaman`),
  ADD KEY `fk_peminjaman_user` (`id_user`),
  ADD KEY `fk_peminjaman_barang` (`id_barang`),
  ADD KEY `fk_peminjaman_petugas` (`id_petugas`),
  ADD KEY `idx_peminjaman_status` (`status`);

--
-- Indeks untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `id_peminjaman` (`id_peminjaman`),
  ADD KEY `fk_pengembalian_petugas` (`id_petugas`);

--
-- Indeks untuk tabel `urutan_kode_aset`
--
ALTER TABLE `urutan_kode_aset`
  ADD PRIMARY KEY (`prefix`);

--
-- Indeks untuk tabel `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id_user`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `barang`
--
ALTER TABLE `barang`
  MODIFY `id_barang` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=12;

--
-- AUTO_INCREMENT untuk tabel `barang_unit`
--
ALTER TABLE `barang_unit`
  MODIFY `id_unit` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=637;

--
-- AUTO_INCREMENT untuk tabel `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id_kategori` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  MODIFY `id_log` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=25;

--
-- AUTO_INCREMENT untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  MODIFY `id_peminjaman` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT untuk tabel `users`
--
ALTER TABLE `users`
  MODIFY `id_user` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `barang`
--
ALTER TABLE `barang`
  ADD CONSTRAINT `fk_barang_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori` (`id_kategori`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `barang_unit`
--
ALTER TABLE `barang_unit`
  ADD CONSTRAINT `fk_barang_unit_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `log_aktivitas`
--
ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `fk_log_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `peminjaman`
--
ALTER TABLE `peminjaman`
  ADD CONSTRAINT `fk_peminjaman_barang` FOREIGN KEY (`id_barang`) REFERENCES `barang` (`id_barang`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON DELETE SET NULL ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_peminjaman_user` FOREIGN KEY (`id_user`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_pengembalian_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman` (`id_peminjaman`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_pengembalian_petugas` FOREIGN KEY (`id_petugas`) REFERENCES `users` (`id_user`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
