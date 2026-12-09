-- Batasi jumlah unit aktif per siswa menjadi maksimal 3.
-- Jalankan pada database db_peminjaman_barang.
DELIMITER $$

DROP PROCEDURE IF EXISTS sp_ajukan_peminjaman$$
DROP FUNCTION IF EXISTS fn_pinjam_aktif$$

CREATE FUNCTION fn_pinjam_aktif (p_id_user INT)
RETURNS INT
READS SQL DATA
BEGIN
  DECLARE v_total INT DEFAULT 0;
  SELECT COALESCE(SUM(jumlah), 0) INTO v_total
  FROM peminjaman
  WHERE id_user = p_id_user
    AND status IN ('menunggu', 'disetujui');
  RETURN v_total;
END$$

CREATE PROCEDURE sp_ajukan_peminjaman (
  IN p_id_user INT,
  IN p_id_barang INT,
  IN p_jumlah INT,
  IN p_tgl_pinjam DATE,
  IN p_tgl_kembali DATE
)
BEGIN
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

DELIMITER ;
