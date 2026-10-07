<?php
function siswa_face_init(mysqli $db): void {
    mysqli_query($db,"CREATE TABLE IF NOT EXISTS siswa_wajah (
      id_siswa INT UNSIGNED NOT NULL,
      descriptor_enc MEDIUMTEXT NOT NULL,
      enabled TINYINT(1) NOT NULL DEFAULT 1,
      created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
      updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
      PRIMARY KEY(id_siswa)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function siswa_face_key(): string {
    $p=__DIR__.'/siswa_face.key';
    if(!is_file($p)) file_put_contents($p,bin2hex(random_bytes(32)),LOCK_EX);
    return hex2bin(trim((string)file_get_contents($p)));
}
function siswa_face_encrypt(array $d): string {
    $plain=json_encode(array_values($d),JSON_THROW_ON_ERROR);
    $key=siswa_face_key(); $n=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($n.sodium_crypto_secretbox($plain,$n,$key));
}
function siswa_face_decrypt(string $x): array {
    $raw=base64_decode($x,true); $n=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
    $plain=sodium_crypto_secretbox_open(substr($raw,$n),substr($raw,0,$n),siswa_face_key());
    $d=json_decode((string)$plain,true);
    if(!is_array($d)||count($d)!==128) throw new RuntimeException('Descriptor wajah tidak valid.');
    return array_map('floatval',$d);
}
