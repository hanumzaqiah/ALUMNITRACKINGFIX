<?php
// Pastikan session aktif (aman walau dipanggil berkali-kali)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Ambil nama file sekarang (lebih aman)
$currentPage = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Ambil user
$username = $_SESSION['user'] ?? 'Admin';
$isLogin  = !empty($_SESSION['login']);
?>

<nav class="navbar">

  <!-- LEFT -->
  <div class="nav-brand">
    <div class="nav-logo">🎓</div>
    <div>
      <div class="nav-title">Alumni Tracker</div>
      <div class="nav-sub">SISTEM PELACAKAN ALUMNI</div>
    </div>
  </div>

  <!-- MENU -->
  <div class="nav-links">
    <a href="index.php" class="nav-link <?= ($currentPage === 'index.php') ? 'active' : '' ?>">Data Alumni</a>
    <a href="verifikasi.php" class="nav-link <?= ($currentPage === 'verifikasi.php') ? 'active' : '' ?>">Verifikasi</a>
    <a href="kelengkapan.php" class="nav-link <?= ($currentPage === 'kelengkapan.php') ? 'active' : '' ?>">Kelengkapan</a>
    <a href="laporan.php" class="nav-link <?= ($currentPage === 'laporan.php') ? 'active' : '' ?>">Laporan</a>
  </div>

  <!-- RIGHT -->
  <div class="nav-user">
    <?php if ($isLogin): ?>
      
      <div class="nav-user-box">
        <span class="nav-username">
          👤 <?= htmlspecialchars($username) ?>
        </span>

        <a href="logout.php" class="btn btn-danger">
          Logout
        </a>
      </div>

    <?php else: ?>
      
      <a href="login.php" class="btn btn-primary">
        Login
      </a>

    <?php endif; ?>
  </div>

</nav>