<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

admin_start_session();
if (admin_is_logged_in()) {
    header('Location: leads.php');
    exit;
}

$error = '';
$usernameVal = 'admin';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $usernameVal = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');

    if (!admin_verify_csrf($token)) {
        $error = 'Security check failed. Please refresh the page and try again.';
    } elseif ($usernameVal === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        try {
            $pdo = get_leads_pdo();
            $stmt = $pdo->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = :u LIMIT 1');
            $stmt->execute([':u' => $usernameVal]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, (string)$user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['admin_logged_in'] = true;
                $_SESSION['admin_user_id'] = (int)$user['id'];
                $_SESSION['admin_username'] = (string)$user['username'];
                $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
                header('Location: leads.php');
                exit;
            }
            $error = 'Invalid username or password.';
        } catch (Throwable $e) {
            $error = 'Database error: ' . $e->getMessage();
        }
    }
}

$csrf = admin_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Admin Login — Leads Portal | GetIt Media</title>
  <link rel="shortcut icon" href="../images/favicon.png" type="image/png">
  <link href="../css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="../css/leads-admin.css" rel="stylesheet">
</head>
<body class="la-body">
  <main class="la-login-wrap">
    <div class="la-login-card">
      <a href="../index.html" class="la-login-logo" aria-label="GetIt Media Home">
        <img src="../images/logo/getit_logo_dark_trimmed.png" alt="GetIt Media Solutions">
      </a>
      <div><span class="la-eyebrow">Leads Portal</span></div>
      <h1 class="la-login-title">Admin Sign In</h1>
      <p class="la-login-sub">Sign in to review career applications, download resumes, and manage website leads.</p>

      <?php if ($error !== ''): ?>
        <div class="la-alert la-alert--error" role="alert">
          <i class="fa-solid fa-circle-exclamation me-1"></i> <?= esc($error) ?>
        </div>
      <?php endif; ?>

      <form method="post" action="admin-login.php" autocomplete="on">
        <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">

        <div class="mb-3">
          <label class="la-label" for="loginUser">Username</label>
          <input class="la-input" type="text" id="loginUser" name="username" value="<?= esc($usernameVal) ?>" required autofocus>
        </div>

        <div class="mb-4">
          <label class="la-label" for="loginPass">Password</label>
          <div class="la-input-wrap">
            <input class="la-input pe-5" type="password" id="loginPass" name="password" placeholder="Enter password" required>
            <button type="button" class="la-eye-btn" id="togglePass" aria-label="Show password">
              <i class="fa-regular fa-eye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="la-btn-primary w-100">
          <i class="fa-solid fa-right-to-bracket"></i> Sign In to Leads
        </button>
      </form>

      <div class="text-center mt-4">
        <a href="team.html" class="la-btn-ghost w-100">
          <i class="fa-solid fa-arrow-left"></i> Back to Team Page
        </a>
      </div>
    </div>
  </main>

  <script>
    (function () {
      var pass = document.getElementById('loginPass');
      var btn = document.getElementById('togglePass');
      if (!pass || !btn) return;
      btn.addEventListener('click', function () {
        var isHidden = pass.type === 'password';
        pass.type = isHidden ? 'text' : 'password';
        btn.innerHTML = isHidden
          ? '<i class="fa-regular fa-eye-slash"></i>'
          : '<i class="fa-regular fa-eye"></i>';
      });
    })();
  </script>
</body>
</html>
