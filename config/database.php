<?php

$host = "localhost";
$user = "YOUR_DB_USER";
$password = "YOUR_DB_PASSWORD";
$database = "YOUR_DB_NAME";

$koneksi = mysqli_connect($host, $user, $password, $database);

if (!$koneksi) {
    die("Koneksi database gagal.");
}

mysqli_set_charset($koneksi, "utf8mb4");

$schema_bootstrap = __DIR__ . "/schema_bootstrap.php";
if (is_file($schema_bootstrap)) { require_once $schema_bootstrap; }
