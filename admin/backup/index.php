<?php
require dirname(__DIR__,2).'/config.php';
require_admin();

function admin_backup_bin(string $name): ?string
{
    $documentRoot=(string)($_SERVER['DOCUMENT_ROOT']??'');
    $roots=[];
    if($documentRoot!=='') $roots[]=dirname(rtrim($documentRoot,'/\\'));
    $phpRoot=dirname(PHP_BINARY);
    $roots[]=dirname($phpRoot);
    $roots[]='C:/xampp';
    foreach(array_unique($roots) as $root){
        $candidate=rtrim($root,'/\\').DIRECTORY_SEPARATOR.'mysql'.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.$name;
        if(is_file($candidate)) return $candidate;
    }
    return null;
}

function admin_backup_client_config(): string
{
    $path=tempnam(sys_get_temp_dir(),'inventara_db_');
    if($path===false) throw new RuntimeException('Tidak dapat membuat file konfigurasi sementara.');
    $escape=static fn(string $value): string=>str_replace(["\\",'"',"\n","\r"],["\\\\",'\\"','\\n','\\r'],$value);
    $content="[client]\nuser=\"".$escape(DB_USER)."\"\nhost=\"".$escape(DB_HOST)."\"\npassword=\"".$escape(DB_PASS)."\"\n";
    if(file_put_contents($path,$content)===false){@unlink($path);throw new RuntimeException('Tidak dapat menyiapkan koneksi database.');}
    return $path;
}

function admin_backup_run_dump(string $outputPath): array
{
    $binary=admin_backup_bin('mysqldump.exe');
    if(!$binary) throw new RuntimeException('Program mysqldump.exe tidak ditemukan di instalasi XAMPP.');
    $clientConfig=admin_backup_client_config();
    $stderrPath=tempnam(sys_get_temp_dir(),'inventara_err_');
    if($stderrPath===false){@unlink($clientConfig);throw new RuntimeException('Tidak dapat menyiapkan proses backup.');}
    try{
        $descriptors=[0=>['pipe','r'],1=>['file',$outputPath,'w'],2=>['file',$stderrPath,'w']];
        $process=proc_open([$binary,'--defaults-extra-file='.$clientConfig,'--single-transaction','--routines','--triggers','--events','--default-character-set=utf8mb4',DB_NAME],$descriptors,$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process)) throw new RuntimeException('Proses backup tidak dapat dijalankan.');
        fclose($pipes[0]);
        $status=proc_close($process);
        $detail=(string)file_get_contents($stderrPath);
        return [$status,$detail];
    }finally{@unlink($clientConfig);@unlink($stderrPath);}
}

function admin_backup_validate_sql(string $path): void
{
    $handle=fopen($path,'rb');
    if(!$handle) throw new RuntimeException('File SQL tidak dapat dibaca.');
    try{
        while(($line=fgets($handle))!==false){
            if(preg_match('/^\s*DROP\s+DATABASE\b/i',$line)) throw new RuntimeException('File restore tidak boleh menghapus database.');
            if(preg_match('/^\s*(?:SOURCE\b|SYSTEM\b|GRANT\b|REVOKE\b|CREATE\s+USER\b|ALTER\s+USER\b|DROP\s+USER\b|INSTALL\s+PLUGIN\b|LOAD\s+DATA\b|SELECT\b.*\bINTO\s+OUTFILE\b|\\\\[.!])/i',$line)) throw new RuntimeException('File SQL memuat perintah di luar pemulihan data aplikasi.');
            if(preg_match('/^\s*USE\s+[`"]?([A-Za-z0-9_$-]+)[`"]?\s*;/i',$line,$match)&&strcasecmp($match[1],DB_NAME)!==0) throw new RuntimeException('File SQL mengarah ke database lain.');
            if(preg_match('/^\s*CREATE\s+DATABASE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?\s+[`"]?([A-Za-z0-9_$-]+)[`"]?/i',$line,$match)&&strcasecmp($match[1],DB_NAME)!==0) throw new RuntimeException('File SQL mengarah ke database lain.');
        }
    }finally{fclose($handle);}
}

function admin_backup_run_restore(string $inputPath): array
{
    $binary=admin_backup_bin('mysql.exe');
    if(!$binary) throw new RuntimeException('Program mysql.exe tidak ditemukan di instalasi XAMPP.');
    $clientConfig=admin_backup_client_config();
    $stdoutPath=tempnam(sys_get_temp_dir(),'inventara_out_');
    $stderrPath=tempnam(sys_get_temp_dir(),'inventara_err_');
    if($stdoutPath===false||$stderrPath===false){@unlink($clientConfig);if($stdoutPath)@unlink($stdoutPath);if($stderrPath)@unlink($stderrPath);throw new RuntimeException('Tidak dapat menyiapkan proses restore.');}
    try{
        $descriptors=[0=>['file',$inputPath,'r'],1=>['file',$stdoutPath,'w'],2=>['file',$stderrPath,'w']];
        $process=proc_open([$binary,'--defaults-extra-file='.$clientConfig,'--default-character-set=utf8mb4','--binary-mode=1',DB_NAME],$descriptors,$pipes,null,null,['bypass_shell'=>true]);
        if(!is_resource($process)) throw new RuntimeException('Proses restore tidak dapat dijalankan.');
        $status=proc_close($process);
        $detail=(string)file_get_contents($stderrPath);
        return [$status,$detail];
    }finally{@unlink($clientConfig);@unlink($stdoutPath);@unlink($stderrPath);}
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf();
    if(($_POST['aksi']??'')==='backup'){
        $dumpPath=tempnam(sys_get_temp_dir(),'inventara_dump_');
        try{
            if($dumpPath===false) throw new RuntimeException('Tidak dapat menyiapkan file backup.');
            [$status,$detail]=admin_backup_run_dump($dumpPath);
            if($status!==0) throw new RuntimeException('Backup gagal dibuat. Periksa konfigurasi MySQL dan izin akun database.');
            header('Content-Type: application/sql; charset=utf-8');
            header('Content-Disposition: attachment; filename="'.DB_NAME.'_'.date('Ymd_His').'.sql"');
            header('Content-Length: '.(string)filesize($dumpPath));
            readfile($dumpPath);
            @unlink($dumpPath);
            exit;
        }catch(Throwable $e){if($dumpPath)@unlink($dumpPath);$error=$e instanceof RuntimeException?$e->getMessage():'Backup gagal dibuat.';}
    }elseif(($_POST['aksi']??'')==='restore'){
        $file=$_FILES['sql_file']??null;
        if(($_POST['confirm_database']??'')!==DB_NAME) $error='Ketik nama database dengan tepat untuk mengonfirmasi restore.';
        elseif(!$file||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) $error='Pilih file .sql yang berhasil diunggah.';
        elseif(strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION))!=='sql') $error='File harus berekstensi .sql.';
        elseif((int)$file['size']<1||(int)$file['size']>100*1024*1024) $error='Ukuran file SQL harus di bawah 100 MB.';
        else{
            try{
                admin_backup_validate_sql((string)$file['tmp_name']);
                [$status,$detail]=admin_backup_run_restore((string)$file['tmp_name']);
                if($status!==0) throw new RuntimeException('Restore gagal. Database mungkin sudah berubah sebagian; cek file SQL dan buat backup sebelum mencoba lagi.');
                flash('Restore database selesai.');
                header('Location: index.php');exit;
            }catch(Throwable $e){$error=$e instanceof RuntimeException?$e->getMessage():'Restore gagal dijalankan.';}
        }
    }
}

feature_start('Backup / Restore','backup');
if(isset($error)) echo '<div class="alert">'.e($error).'</div>';
echo '<div class="panel form-panel"><h2>Backup database</h2><p>Unduh database <strong>'.e(DB_NAME).'</strong> sebagai file SQL, termasuk tabel, data, view, trigger, function, dan stored procedure.</p><form method="post"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="aksi" value="backup"><button class="button button-primary">Unduh backup .sql</button></form></div>';
echo '<div class="panel form-panel"><h2>Restore database</h2><p>Restore menjalankan isi file SQL pada database yang dikonfigurasi. Unduh backup terbaru sebelum memulihkan database.</p><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="'.e(csrf_token()).'"><input type="hidden" name="aksi" value="restore"><label class="form-field"><span>File backup (.sql, maks. 100 MB)</span><input type="file" name="sql_file" accept=".sql,application/sql" required></label><label class="form-field"><span>Ketik '.e(DB_NAME).' untuk konfirmasi</span><input name="confirm_database" autocomplete="off" required></label><div class="form-actions"><button class="button button-primary">Pulihkan database</button></div></form></div>';
feature_end();
