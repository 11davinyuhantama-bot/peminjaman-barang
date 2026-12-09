<?php
require dirname(__DIR__).'/config.php';
require_student();
$userId=(int)$_SESSION['admin']['id'];
$activeStmt=db()->prepare("SELECT COALESCE(SUM(jumlah),0) FROM peminjaman WHERE id_user=? AND status IN ('menunggu','disetujui')");
$activeStmt->execute([$userId]);
$activeUnits=(int)$activeStmt->fetchColumn();
$remainingUnits=max(0,3-$activeUnits);
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();
    $requestedQty=(int)($_POST['jumlah']??0);
    if($activeUnits+$requestedQty>3){
        $error='Maksimal 3 unit boleh dipinjam sekaligus. Saat ini Anda memiliki '.$activeUnits.' unit aktif.';
    }else try{
        $qty=(int)($_POST['jumlah']??0);
        $start=(string)($_POST['tgl_pinjam']??'');
        $end=(string)($_POST['tgl_kembali_rencana']??'');
        if($qty<1||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$start)||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$end)||$end<$start) throw new RuntimeException('Tanggal atau jumlah peminjaman tidak valid.');
        $availability=db()->prepare('SELECT stok FROM barang WHERE id_barang=?');
        $availability->execute([(int)($_POST['id_barang']??0)]);
        $stock=$availability->fetchColumn();
        if($stock===false||(int)$stock<$qty) throw new RuntimeException('Stok barang tidak mencukupi. Pilih barang lain atau kurangi jumlah.');
        $stmt=db()->prepare('CALL sp_ajukan_peminjaman(?,?,?,?,?)');
        $stmt->execute([$userId,(int)($_POST['id_barang']??0),$qty,$start,$end]);
        $result=$stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        $loanId=(int)($result['id_peminjaman']??0);
        if(!$loanId) throw new RuntimeException('Pengajuan tersimpan tetapi nomor struk tidak tersedia. Buka riwayat untuk mencetak ulang.');
        flash('Pengajuan berhasil dikirim dan menunggu persetujuan petugas.');
        header('Location: struk.php?id='.$loanId); exit;
    }catch(Throwable $e){
        $error=$e instanceof RuntimeException?$e->getMessage():'Pengajuan gagal dikirim. Pastikan barang tersedia dan jumlah peminjaman aktif belum mencapai batas.';
    }
}
feature_start('Ajukan Peminjaman','ajukan');
$goods=db()->query('SELECT id_barang,nama_barang,stok FROM barang WHERE stok>0 ORDER BY nama_barang')->fetchAll();
$options=[];foreach($goods as $g)$options[$g['id_barang']]=$g['nama_barang'].' (stok '.$g['stok'].')';
$selectedItem=(int)($_GET['id_barang']??0);
echo '<div class="panel form-panel"><h2>Formulir peminjaman</h2><p>Unit aktif: '.(int)$activeUnits.' dari 3. Sisa batas: '.(int)$remainingUnits.' unit. Pengajuan menunggu juga ikut dihitung.</p>'.(isset($error)?'<div class="alert">'.e($error).'</div>':'');
if($activeUnits>=3) echo '<div class="alert">Batas maksimal 3 unit aktif sudah tercapai. Tunggu sampai barang dikembalikan sebelum mengajukan lagi.</div><a class="button button-export" href="riwayat.php">Lihat riwayat</a>';
elseif(!$goods) echo '<div class="alert">Belum ada barang dengan stok tersedia.</div>';
else {echo '<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'">';form_field('Barang','id_barang',$selectedItem,'select',$options);form_field('Jumlah','jumlah',1,'number');form_field('Tanggal pinjam','tgl_pinjam',date('Y-m-d'),'date');form_field('Rencana kembali','tgl_kembali_rencana',date('Y-m-d',strtotime('+3 days')),'date');echo '<div class="form-actions"><a class="button button-plain" href="katalog.php">Kembali ke katalog</a><button class="button button-primary">Kirim pengajuan</button></div></form>';}
echo '</div>';
feature_end();
