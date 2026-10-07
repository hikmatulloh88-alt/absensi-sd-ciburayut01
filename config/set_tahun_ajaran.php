<?php
require_once __DIR__ . '/auth.php';
wajib_login();
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/tahun_ajaran.php';

$id=(int)($_POST['id_tahun_ajaran'] ?? 0);
if($id>0) ta_pilih($koneksi,$id);
$back=$_POST['redirect'] ?? '/absensi_sd/index.php';
if(!is_string($back) || !str_starts_with($back,'/absensi_sd/')) $back='/absensi_sd/index.php';
header('Location: '.$back);
exit;
