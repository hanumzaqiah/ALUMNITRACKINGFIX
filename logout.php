<?php
session_start();
session_unset();
session_destroy();
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta http-equiv="refresh" content="2;url=login.php">
  <title>Logout</title>

  <style>
    body {
      margin: 0;
      height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      background: #0d1117;
      color: white;
      font-family: Arial;
    }
    .box {
      text-align: center;
      padding: 30px;
      border-radius: 10px;
      background: #161b22;
      box-shadow: 0 0 20px rgba(0,0,0,0.5);
    }
  </style>
</head>
<body>
  <div class="box">
    <h2>Logout berhasil</h2>
    <p>Mengalihkan ke login...</p>
  </div>
</body>
</html>