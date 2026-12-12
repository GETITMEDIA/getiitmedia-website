<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

admin_start_session();

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: admin-login.php');
    exit;
}

admin_require_login();

$pdo = get_leads_pdo();

$tab = (($_GET['tab'] ?? 'career') === 'enquiry') ? 'enquiry' : 'career';
$flashSuccess = '';
$flashError = '';

$careerStatuses = ['New', 'Reviewed', 'Shortlisted', 'Hired', 'Rejected'];
$enquiryStatuses = ['New', 'Contacted', 'Converted', 'Closed'];

// Handle CSV Export
if (isset($_GET['export'])) {
    $exportType = $_GET['export'] === 'enquiry' ? 'enquiry' : 'career';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="getitmedia-' . $exportType . '-leads-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");

    if ($exportType === 'career') {
        fputcsv($out, ['ID', 'Applied At', 'Role', 'Name', 'Phone', 'Experience', 'About Me', 'Resume URL', 'Status', 'Notes']);
        $rows = $pdo->query('SELECT id, created_at, role, name, phone, experience, about, resume_url, status, notes FROM career_applications ORDER BY id DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['created_at'], $r['role'], $r['name'], $r['phone'], $r['experience'], $r['about'], $r['resume_url'], $r['status'], $r['notes']]);
        }
    } else {
        fputcsv($out, ['ID', 'Submitted At', 'Service', 'Name', 'Email', 'Phone', 'Company', 'Project Details', 'Status', 'Notes']);
        $rows = $pdo->query('SELECT id, created_at, service, name, email, phone, company, message, status, notes FROM contact_enquiries ORDER BY id DESC')->fetchAll();
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['created_at'], $r['service'], $r['name'], $r['email'], $r['phone'], $r['company'], $r['message'], $r['status'], $r['notes']]);
        }
    }
    fclose($out);
    exit;
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = (string)($_POST['csrf_token'] ?? '');
    $action = (string)($_POST['action'] ?? '');

    if (!admin_verify_csrf($token)) {
        $flashError = 'Invalid security token. Please refresh and try again.';
    } elseif ($action === 'update_career') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'New');
        $notes = trim((string)($_POST['notes'] ?? ''));
        if (!in_array($status, $careerStatuses, true)) {
            $status = 'New';
        }
        $stmt = $pdo->prepare('UPDATE career_applications SET status = :s, notes = :n WHERE id = :id');
        $stmt->execute([':s' => $status, ':n' => $notes, ':id' => $id]);
        $flashSuccess = 'Application #' . $id . ' updated.';
        $tab = 'career';
    } elseif ($action === 'delete_career') {
        $id = (int)($_POST['id'] ?? 0);
        $rowStmt = $pdo->prepare('SELECT resume_filename FROM career_applications WHERE id = :id');
        $rowStmt->execute([':id' => $id]);
        $row = $rowStmt->fetch();
        if ($row && !empty($row['resume_filename'])) {
            $filePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'resumes' . DIRECTORY_SEPARATOR . basename((string)$row['resume_filename']);
            if (is_file($filePath)) {
                @unlink($filePath);
            }
        }
        $del = $pdo->prepare('DELETE FROM career_applications WHERE id = :id');
        $del->execute([':id' => $id]);
        $flashSuccess = 'Application #' . $id . ' deleted.';
        $tab = 'career';
    } elseif ($action === 'update_enquiry') {
        $id = (int)($_POST['id'] ?? 0);
        $status = (string)($_POST['status'] ?? 'New');
        $notes = trim((string)($_POST['notes'] ?? ''));
        if (!in_array($status, $enquiryStatuses, true)) {
            $status = 'New';
        }
        $stmt = $pdo->prepare('UPDATE contact_enquiries SET status = :s, notes = :n WHERE id = :id');
        $stmt->execute([':s' => $status, ':n' => $notes, ':id' => $id]);
        $flashSuccess = 'Enquiry #' . $id . ' updated.';
        $tab = 'enquiry';
    } elseif ($action === 'delete_enquiry') {
        $id = (int)($_POST['id'] ?? 0);
        $del = $pdo->prepare('DELETE FROM contact_enquiries WHERE id = :id');
        $del->execute([':id' => $id]);
        $flashSuccess = 'Enquiry #' . $id . ' deleted.';
        $tab = 'enquiry';
    } elseif ($action === 'change_password') {
        $curPass = (string)($_POST['current_password'] ?? '');
        $newPass = (string)($_POST['new_password'] ?? '');
        $confPass = (string)($_POST['confirm_password'] ?? '');
        $userId = (int)($_SESSION['admin_user_id'] ?? 0);

        $uStmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = :id LIMIT 1');
        $uStmt->execute([':id' => $userId]);
        $uRow = $uStmt->fetch();

        if (!$uRow || !password_verify($curPass, (string)$uRow['password_hash'])) {
            $flashError = 'Current password is incorrect.';
        } elseif (strlen($newPass) < 4) {
            $flashError = 'New password must be at least 4 characters.';
        } elseif ($newPass !== $confPass) {
            $flashError = 'New password and confirmation do not match.';
        } else {
            $up = $pdo->prepare('UPDATE admin_users SET password_hash = :h WHERE id = :id');
            $up->execute([
                ':h' => password_hash($newPass, PASSWORD_DEFAULT),
                ':id' => $userId,
            ]);
            $flashSuccess = 'Admin password updated successfully.';
        }
    }
}

$search = trim((string)($_GET['q'] ?? ''));
$filterStatus = trim((string)($_GET['status'] ?? ''));
$filterRole = trim((string)($_GET['role'] ?? ''));

$careerTotal = (int)$pdo->query('SELECT COUNT(*) FROM career_applications')->fetchColumn();
$careerNew = (int)$pdo->query("SELECT COUNT(*) FROM career_applications WHERE status = 'New'")->fetchColumn();
$careerShortlisted = (int)$pdo->query("SELECT COUNT(*) FROM career_applications WHERE status IN ('Shortlisted', 'Hired')")->fetchColumn();
$enquiryTotal = (int)$pdo->query('SELECT COUNT(*) FROM contact_enquiries')->fetchColumn();

$roleOptions = $pdo->query('SELECT DISTINCT role FROM career_applications ORDER BY role ASC')->fetchAll(PDO::FETCH_COLUMN);
$serviceOptions = $pdo->query('SELECT DISTINCT service FROM contact_enquiries ORDER BY service ASC')->fetchAll(PDO::FETCH_COLUMN);

// Query active list
if ($tab === 'career') {
    $sql = 'SELECT * FROM career_applications WHERE 1=1';
    $params = [];
    if ($search !== '') {
        $sql .= ' AND (name LIKE :q OR phone LIKE :q OR role LIKE :q OR about LIKE :q)';
        $params[':q'] = '%' . $search . '%';
    }
    if ($filterStatus !== '') {
        $sql .= ' AND status = :st';
        $params[':st'] = $filterStatus;
    }
    if ($filterRole !== '') {
        $sql .= ' AND role = :rl';
        $params[':rl'] = $filterRole;
    }
    $sql .= ' ORDER BY id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
} else {
    $sql = 'SELECT * FROM contact_enquiries WHERE 1=1';
    $params = [];
    if ($search !== '') {
        $sql .= ' AND (name LIKE :q OR email LIKE :q OR phone LIKE :q OR company LIKE :q OR service LIKE :q OR message LIKE :q)';
        $params[':q'] = '%' . $search . '%';
    }
    if ($filterStatus !== '') {
        $sql .= ' AND status = :st';
        $params[':st'] = $filterStatus;
    }
    if ($filterRole !== '') {
        $sql .= ' AND service = :rl';
        $params[':rl'] = $filterRole;
    }
    $sql .= ' ORDER BY id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $items = $stmt->fetchAll();
}

$csrf = admin_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <title>Leads Dashboard | GetIt Media Solutions</title>
  <link rel="shortcut icon" href="../images/favicon.png" type="image/png">
  <link href="../css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="../css/leads-admin.css" rel="stylesheet">
</head>
<body class="la-body">

  <!-- Top Bar -->
  <header class="la-topbar">
    <div class="container">
      <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
          <a href="../index.html" class="la-topbar__logo" aria-label="GetIt Media Home">
            <img src="../images/logo/getit_logo_dark_trimmed.png" alt="GetIt Media Solutions">
          </a>
          <span class="la-eyebrow mb-0">Leads Admin</span>
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2">
          <span class="la-user-pill">
            <i class="fa-solid fa-user-shield"></i> <?= esc((string)$_SESSION['admin_username']) ?>
          </span>
          <button type="button" class="la-btn-ghost" data-bs-toggle="modal" data-bs-target="#passwordModal">
            <i class="fa-solid fa-key"></i> Password
          </button>
          <a href="team.html" class="la-btn-ghost">
            <i class="fa-solid fa-arrow-up-right-from-square"></i> Website
          </a>
          <a href="leads.php?logout=1" class="la-btn-ghost">
            <i class="fa-solid fa-right-from-bracket"></i> Logout
          </a>
        </div>
      </div>
    </div>
  </header>

  <main class="container py-4 py-md-5">

    <?php if ($flashSuccess !== ''): ?>
      <div class="la-alert la-alert--success" role="status">
        <i class="fa-solid fa-circle-check me-1"></i> <?= esc($flashSuccess) ?>
      </div>
    <?php endif; ?>
    <?php if ($flashError !== ''): ?>
      <div class="la-alert la-alert--error" role="alert">
        <i class="fa-solid fa-circle-exclamation me-1"></i> <?= esc($flashError) ?>
      </div>
    <?php endif; ?>

    <!-- KPI Row -->
    <div class="row g-3 mb-4">
      <div class="col-6 col-lg-3">
        <div class="la-kpi">
          <div class="la-kpi__label">Career Applications</div>
          <div class="la-kpi__val la-kpi__val--accent"><?= $careerTotal ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="la-kpi">
          <div class="la-kpi__label">New / Unreviewed</div>
          <div class="la-kpi__val"><?= $careerNew ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="la-kpi">
          <div class="la-kpi__label">Shortlisted &amp; Hired</div>
          <div class="la-kpi__val"><?= $careerShortlisted ?></div>
        </div>
      </div>
      <div class="col-6 col-lg-3">
        <div class="la-kpi">
          <div class="la-kpi__label">Project Enquiries</div>
          <div class="la-kpi__val"><?= $enquiryTotal ?></div>
        </div>
      </div>
    </div>

    <!-- Tabs + Export -->
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
      <nav class="la-tabs" aria-label="Lead categories">
        <a href="leads.php?tab=career" class="la-tab <?= $tab === 'career' ? 'is-active' : '' ?>">
          <i class="fa-solid fa-briefcase"></i> Career Applications
          <span class="la-tab__count"><?= $careerTotal ?></span>
        </a>
        <a href="leads.php?tab=enquiry" class="la-tab <?= $tab === 'enquiry' ? 'is-active' : '' ?>">
          <i class="fa-solid fa-envelope-open-text"></i> Project Enquiries
          <span class="la-tab__count"><?= $enquiryTotal ?></span>
        </a>
      </nav>

      <a href="leads.php?export=<?= esc($tab) ?>" class="la-btn-ghost">
        <i class="fa-solid fa-file-csv"></i> Export CSV
      </a>
    </div>

    <!-- Search & Filter Bar -->
    <section class="la-panel mb-4">
      <form method="get" action="leads.php" class="row g-3 align-items-end">
        <input type="hidden" name="tab" value="<?= esc($tab) ?>">
        <div class="col-md-5">
          <label class="la-label" for="searchQ">Search</label>
          <input class="la-input" type="text" id="searchQ" name="q" value="<?= esc($search) ?>"
            placeholder="<?= $tab === 'career' ? 'Search by name, phone, role, skills...' : 'Search by name, email, phone, company...' ?>">
        </div>
        <div class="col-sm-6 col-md-3">
          <label class="la-label" for="filterRole"><?= $tab === 'career' ? 'Role' : 'Service' ?></label>
          <select class="la-select" id="filterRole" name="role">
            <option value="">All</option>
            <?php foreach (($tab === 'career' ? $roleOptions : $serviceOptions) as $opt): ?>
              <option value="<?= esc((string)$opt) ?>" <?= $filterRole === (string)$opt ? 'selected' : '' ?>>
                <?= esc((string)$opt) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-sm-6 col-md-2">
          <label class="la-label" for="filterStatus">Status</label>
          <select class="la-select" id="filterStatus" name="status">
            <option value="">All</option>
            <?php foreach (($tab === 'career' ? $careerStatuses : $enquiryStatuses) as $st): ?>
              <option value="<?= esc($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
          <button type="submit" class="la-btn-primary w-100">Filter</button>
          <?php if ($search !== '' || $filterStatus !== '' || $filterRole !== ''): ?>
            <a href="leads.php?tab=<?= esc($tab) ?>" class="la-btn-ghost" title="Clear filters">Reset</a>
          <?php endif; ?>
        </div>
      </form>
    </section>

    <!-- Leads List -->
    <?php if (empty($items)): ?>
      <div class="la-panel la-empty">
        <i class="fa-regular fa-folder-open"></i>
        <h2 class="h5 text-white mb-2">No leads found yet</h2>
        <p class="mb-0">
          <?= $tab === 'career'
              ? 'Submitted applications from the Team Careers modal will appear here automatically.'
              : 'Submitted project enquiries from the Contact Us page will appear here automatically.' ?>
        </p>
      </div>
    <?php else: ?>
      <div class="d-flex flex-column gap-3">
        <?php foreach ($items as $item): ?>
          <?php
            $statusVal = (string)($item['status'] ?? 'New');
            $cleanDigits = preg_replace('/\D+/', '', (string)($item['phone'] ?? ''));
            if (strlen($cleanDigits) === 10) {
                $cleanDigits = '91' . $cleanDigits;
            }
          ?>
          <article class="la-lead-card">
            <div class="row g-3 align-items-start">
              <div class="col-lg-8">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                  <span class="la-badge la-badge--role">
                    <?= esc($tab === 'career' ? (string)$item['role'] : (string)$item['service']) ?>
                  </span>
                  <span class="la-badge la-badge--status-<?= esc($statusVal) ?>">
                    <?= esc($statusVal) ?>
                  </span>
                  <span class="text-muted small">
                    #<?= (int)$item['id'] ?> &middot; <?= esc((string)$item['created_at']) ?>
                  </span>
                </div>

                <h2 class="la-lead-name"><?= esc((string)$item['name']) ?></h2>

                <div class="la-lead-meta">
                  <?php if (!empty($item['phone'])): ?>
                    <span>
                      <i class="fa-solid fa-phone me-1"></i>
                      <a href="tel:<?= esc((string)$item['phone']) ?>"><?= esc((string)$item['phone']) ?></a>
                    </span>
                  <?php endif; ?>
                  <?php if ($cleanDigits !== ''): ?>
                    <span>
                      <i class="fa-brands fa-whatsapp me-1 text-success"></i>
                      <a href="https://wa.me/<?= esc($cleanDigits) ?>" target="_blank" rel="noopener">Chat on WhatsApp</a>
                    </span>
                  <?php endif; ?>
                  <?php if ($tab === 'career'): ?>
                    <span>
                      <i class="fa-solid fa-clock me-1"></i> Exp: <?= esc((string)$item['experience']) ?>
                    </span>
                  <?php else: ?>
                    <?php if (!empty($item['email'])): ?>
                      <span>
                        <i class="fa-solid fa-envelope me-1"></i>
                        <a href="mailto:<?= esc((string)$item['email']) ?>"><?= esc((string)$item['email']) ?></a>
                      </span>
                    <?php endif; ?>
                    <?php if (!empty($item['company'])): ?>
                      <span>
                        <i class="fa-solid fa-building me-1"></i> <?= esc((string)$item['company']) ?>
                      </span>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>

                <div class="la-lead-about">
                  <?= esc($tab === 'career' ? (string)$item['about'] : (string)$item['message']) ?>
                </div>

                <?php if ($tab === 'career' && !empty($item['resume_url'])): ?>
                  <div class="mt-3 d-flex flex-wrap gap-2">
                    <a href="<?= esc((string)$item['resume_url']) ?>" target="_blank" rel="noopener" class="la-btn-ghost">
                      <i class="fa-solid fa-file-pdf"></i> View / Download Resume
                    </a>
                  </div>
                <?php endif; ?>
              </div>

              <!-- Status & Notes Update Form -->
              <div class="col-lg-4">
                <form method="post" action="leads.php?tab=<?= esc($tab) ?>" class="d-flex flex-column gap-2">
                  <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                  <input type="hidden" name="action" value="<?= $tab === 'career' ? 'update_career' : 'update_enquiry' ?>">
                  <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">

                  <div>
                    <label class="la-label">Lead Status</label>
                    <select class="la-select" name="status">
                      <?php foreach (($tab === 'career' ? $careerStatuses : $enquiryStatuses) as $st): ?>
                        <option value="<?= esc($st) ?>" <?= $statusVal === $st ? 'selected' : '' ?>><?= esc($st) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <div>
                    <label class="la-label">HR / Admin Notes</label>
                    <textarea class="la-textarea" name="notes" rows="2" placeholder="Interview date, feedback, follow-up..."><?= esc((string)($item['notes'] ?? '')) ?></textarea>
                  </div>

                  <div class="d-flex align-items-center justify-content-between gap-2 pt-1">
                    <button type="submit" class="la-btn-primary flex-grow-1">
                      <i class="fa-solid fa-floppy-disk"></i> Save Update
                    </button>
                  </div>
                </form>

                <form method="post" action="leads.php?tab=<?= esc($tab) ?>" class="mt-2"
                  onsubmit="return confirm('Delete lead #<?= (int)$item['id'] ?> permanently?');">
                  <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
                  <input type="hidden" name="action" value="<?= $tab === 'career' ? 'delete_career' : 'delete_enquiry' ?>">
                  <input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
                  <button type="submit" class="la-btn-danger w-100">
                    <i class="fa-solid fa-trash"></i> Delete
                  </button>
                </form>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  </main>

  <!-- Change Password Modal -->
  <div class="modal fade" id="passwordModal" tabindex="-1" aria-labelledby="passwordModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
      <div class="modal-content la-modal-card">
        <div class="modal-header border-secondary border-opacity-25">
          <h5 class="modal-title fw-bold" id="passwordModalLabel">Change Admin Password</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <form method="post" action="leads.php?tab=<?= esc($tab) ?>">
          <div class="modal-body">
            <input type="hidden" name="csrf_token" value="<?= esc($csrf) ?>">
            <input type="hidden" name="action" value="change_password">
            <div class="mb-3">
              <label class="la-label" for="curPass">Current Password</label>
              <input class="la-input" type="password" id="curPass" name="current_password" required>
            </div>
            <div class="mb-3">
              <label class="la-label" for="newPass">New Password (min 4 chars)</label>
              <input class="la-input" type="password" id="newPass" name="new_password" minlength="4" required>
            </div>
            <div class="mb-2">
              <label class="la-label" for="confPass">Confirm New Password</label>
              <input class="la-input" type="password" id="confPass" name="confirm_password" minlength="4" required>
            </div>
          </div>
          <div class="modal-footer border-secondary border-opacity-25">
            <button type="button" class="la-btn-ghost" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" class="la-btn-primary">Update Password</button>
          </div>
        </form>
      </div>
    </div>
  </div>

  <script src="../js/bootstrap.min.js"></script>
</body>
</html>
