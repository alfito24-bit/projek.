<?php
// Konfigurasi koneksi database MySQL untuk Laragon.
// Pengaturan default Laragon biasanya: user root, password kosong.
$DB_HOST = '127.0.0.1';
$DB_NAME = 'db_perpustakaan';
$DB_USER = 'root';
$DB_PASS = '';

try {
    $pdo = new PDO(
        "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
        $DB_USER,
        $DB_PASS,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $e) {
    // Pesan dibuat umum agar detail kredensial database tidak bocor ke halaman.
    throw new RuntimeException(
        'Koneksi database gagal. Pastikan MySQL aktif di Laragon dan file database.sql sudah diimpor.',
        0,
        $e
    );
}
