<?php
if (!function_exists('face_init')) {
function face_init(mysqli $db): void {
    static $done=false; if($done)return;
    $sql="CREATE TABLE IF NOT EXISTS face_profiles (
      id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
      entity_type ENUM('guru','siswa') NOT NULL,
      entity_id INT NOT NULL,
      descriptor LONGTEXT NOT NULL,
      samples TINYINT UNSIGNED NOT NULL DEFAULT 1,
      aktif TINYINT(1) NOT NULL DEFAULT 1,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(id), UNIQUE KEY uq_face_entity(entity_type,entity_id),
      KEY idx_face_type_active(entity_type,aktif)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    if(!mysqli_query($db,$sql)) throw new RuntimeException('Tabel face_profiles gagal dibuat: '.mysqli_error($db));
    $done=true;
}}
