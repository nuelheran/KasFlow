<?php
/**
 * KasFlow — Konfigurasi Database
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'kasflow');

// Base URL aplikasi — sesuaikan jika nama folder berbeda
define('BASE_URL', '/kasflow/');

// Koneksi mysqli (singleton)
function getConnection() {
    static $conn = null;
    if ($conn === null) {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        if ($conn->connect_error) {
            die('Koneksi database gagal: ' . $conn->connect_error);
        }
        $conn->set_charset('utf8mb4');
    }
    return $conn;
}
