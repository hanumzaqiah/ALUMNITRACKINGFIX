<?php
function getDB() {
    $host = 'localhost';
    $db   = 'u980404008_db_alumni';
    $user = 'u980404008_alumni';
    $pass = 'Alumni2812';

    try {
        $pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $pdo;
    } catch (PDOException $e) {
        die("DB Error: " . $e->getMessage());
    }
}