<?php
session_start();
require_once 'config.php';

$db = getDB();

if (isset($_SESSION['login'])) {
  header("Location: index.php");
  exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $username = $_POST['username'];
  $password = $_POST['password'];

  $db = getDB();
  $stmt = $db->prepare("SELECT * FROM users WHERE username = ?");
  $stmt->execute([$username]);
  $user = $stmt->fetch();

  if ($user && password_verify($password, $user['password'])) {
    $_SESSION['login'] = true;
    $_SESSION['user'] = $user['username'];
    header("Location: index.php");
    exit;
  } else {
    $error = "Username / Password salah!";
  }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Login - Alumni Tracker</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<style>
* {
  margin: 0;
  padding: 0;
  box-sizing: border-box;
  font-family: 'Segoe UI', sans-serif;
}

body {
  height: 100vh;
  background: linear-gradient(135deg, #0f172a, #1e293b);
  display: flex;
  align-items: center;
  justify-content: center;
  color: #fff;
}

.login-container {
  width: 100%;
  max-width: 380px;
  background: rgba(255,255,255,0.05);
  backdrop-filter: blur(15px);
  border: 1px solid rgba(255,255,255,0.1);
  border-radius: 16px;
  padding: 30px 28px;
  box-shadow: 0 10px 40px rgba(0,0,0,0.4);
}

.login-title {
  text-align: center;
  margin-bottom: 25px;
}

.login-title h2 {
  font-size: 26px;
  font-weight: 600;
}

.login-title p {
  font-size: 13px;
  color: #aaa;
  margin-top: 4px;
}

.form-group {
  margin-bottom: 16px;
}

.form-group label {
  font-size: 12px;
  color: #bbb;
  display: block;
  margin-bottom: 6px;
}

.form-group input {
  width: 100%;
  padding: 10px 12px;
  border-radius: 8px;
  border: 1px solid #333;
  background: #020617;
  color: #fff;
  outline: none;
  transition: 0.2s;
}

.form-group input:focus {
  border-color: #6366f1;
  box-shadow: 0 0 0 2px rgba(99,102,241,0.2);
}

.btn-login {
  width: 100%;
  padding: 11px;
  border: none;
  border-radius: 8px;
  background: linear-gradient(135deg, #6366f1, #8b5cf6);
  color: white;
  font-weight: 600;
  cursor: pointer;
  transition: 0.2s;
}

.btn-login:hover {
  opacity: 0.9;
}

.error-box {
  background: rgba(231, 76, 60, 0.15);
  border: 1px solid rgba(231, 76, 60, 0.5);
  color: #ff6b6b;
  padding: 10px;
  border-radius: 8px;
  margin-bottom: 15px;
  font-size: 13px;
  text-align: center;
}
</style>
</head>

<body>

<div class="login-container">
  <div class="login-title">
    <h2>🎓 Alumni Tracker</h2>
    <p>Silakan login untuk melanjutkan</p>
  </div>

  <?php if ($error): ?>
    <div class="error-box"><?= $error ?></div>
  <?php endif; ?>

  <form method="POST">
    <div class="form-group">
      <label>Username</label>
      <input type="text" name="username" placeholder="Masukkan username" required>
    </div>

    <div class="form-group">
      <label>Password</label>
      <input type="password" name="password" placeholder="Masukkan password" required>
    </div>

    <button type="submit" class="btn-login">Login</button>
  </form>
</div>

</body>
</html>