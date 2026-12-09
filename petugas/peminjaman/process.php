<?php
require dirname(__DIR__,2).'/config.php';
require_staff();
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Metode tidak diizinkan.');}
check_csrf();
$id=(int)($_POST['id']??0);
$action=(string)($_POST['aksi']??'');
try{
    if($action==='ubah'){
        $qty=(int)($_POST['jumlah']??0);
        $start=(string)($_POST['tgl_pinjam']??'');
        $end=(string)($_POST['tgl_kembali_rencana']??'');
        if($qty<1||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end)||$end<$start) throw new RuntimeException();
        $stmt=db()->prepare("UPDATE peminjaman p JOIN users u ON u.id_user=? AND u.role='peminjam' AND u.status='aktif' JOIN barang b ON b.id_barang=? SET p.id_user=u.id_user,p.id_barang=b.id_barang,p.jumlah=?,p.tgl_pinjam=?,p.tgl_kembali_rencana=? WHERE p.id_peminjaman=? AND p.status='menunggu'");
        $stmt->execute([(int)$_POST['id_user'],(int)$_POST['id_barang'],$qty,$start,$end,$id]);
        if(!$stmt->rowCount()) throw new RuntimeException();
        flash('Pengajuan peminjaman diperbarui.');
    }elseif($action==='setujui'){
        $stmt=db()->prepare('CALL sp_setujui_peminjaman(?,?)');
        $stmt->execute([$id,(int)$_SESSION['admin']['id']]);
        $result=$stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $message=$result['hasil']??'';
        if(str_starts_with($message,'GAGAL')) throw new RuntimeException();
        flash($message?:'Peminjaman berhasil disetujui.');
        header('Location: struk.php?id='.$id);exit;
    }elseif($action==='tolak'){
        $stmt=db()->prepare('CALL sp_tolak_peminjaman(?,?,?)');
        $stmt->execute([$id,(int)$_SESSION['admin']['id'],trim($_POST['catatan']??'')?:null]);
        $result=$stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if(!$result||(int)($result['jumlah_baris_diubah']??0)<1) throw new RuntimeException();
        flash('Pengajuan berhasil ditolak.');
    }else flash('Aksi tidak dikenal.');
}catch(Throwable $e){
    flash('Peminjaman gagal diproses. Periksa status, data akun, jumlah, dan tanggalnya.');
}
header('Location: edit.php?id='.$id);exit;
