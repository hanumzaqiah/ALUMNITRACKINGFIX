<?php
require_once __DIR__ . '/config.php';
$db = getDB();

$username = 'admin';
$password = password_hash('admin123', PASSWORD_DEFAULT);

$stmt = $db->prepare("INSERT INTO users (username, password) VALUES (?, ?)");
$stmt->execute([$username, $password]);

echo "User berhasil dibuat!";