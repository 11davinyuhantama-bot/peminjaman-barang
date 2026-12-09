<?php
require dirname(__DIR__,2).'/config.php';
require_staff();
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();
    try{
        $date=(string)($_POST['tgl_kembali']??'');
        if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)) throw new RuntimeException('Tanggal tidak valid.');
        $loanId=(int)($_POST['id_peminjaman']??0);
        $stmt=db()->prepare('CALL sp_proses_pengembalian(?,?,?,?)');
        $stmt->execute([$loanId,(int)$_SESSION['admin']['id'],$date,$_POST['kondisi_kembali']??'']);
        $result=$stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        if(isset($result['hasil'])&&str_starts_with($result['hasil'],'GAGAL')) throw new RuntimeException('Prosedur database menolak pengembalian.');
        $find=db()->prepare('SELECT id_pengembalian FROM pengembalian WHERE id_peminjaman=? ORDER BY id_pengembalian DESC LIMIT 1');
        $find->execute([$loanId]);
        $returnId=(int)$find->fetchColumn();
        if(!$returnId) throw new RuntimeException('Struk pengembalian tidak ditemukan.');
        flash('Pengembalian diproses. Denda telah dihitung.');
        header('Location: struk.php?id='.$returnId);exit;
    }catch(Throwable $e){
        $error=$e instanceof RuntimeException?$e->getMessage():'Pengembalian gagal diproses. Pastikan peminjaman disetujui dan belum dikembalikan.';
    }
}
feature_start('Proses Pengembalian','pengembalian');
$active=db()->query("SELECT p.id_peminjaman,u.nama_lengkap,b.nama_barang,p.jumlah,p.tgl_kembali_rencana FROM peminjaman p JOIN users u ON u.id_user=p.id_user JOIN barang b ON b.id_barang=p.id_barang WHERE p.status='disetujui' ORDER BY p.tgl_kembali_rencana")->fetchAll();
$options=[];
foreach($active as $loan) $options[$loan['id_peminjaman']]='#PJM-'.str_pad((string)$loan['id_peminjaman'],3,'0',STR_PAD_LEFT).' · '.$loan['nama_lengkap'].' · '.$loan['nama_barang'].' ('.$loan['jumlah'].' unit)';
$selected=(int)($_GET['id']??0);
echo '<div class="panel form-panel"><h2>Formulir pengembalian</h2><p>Denda keterlambatan dihitung otomatis oleh database.</p>'.(isset($error)?'<div class="alert">'.e($error).'</div>':'').'<form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'">';
form_field('Peminjaman','id_peminjaman',$selected,'select',$options);
form_field('Tanggal kembali','tgl_kembali',date('Y-m-d'),'date');
form_field('Kondisi barang','kondisi_kembali','baik','select',['baik'=>'Baik','rusak ringan'=>'Rusak ringan','rusak berat'=>'Rusak berat']);
echo '<div class="form-actions"><a class="button button-plain" href="index.php">Batal</a><button class="button button-primary">Simpan dan cetak struk</button></div></form></div>';
feature_end();
