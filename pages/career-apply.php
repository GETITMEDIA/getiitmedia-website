<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=UTF-8');

function json_exit(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_exit(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

if (!isset($_FILES['resume']) || !is_array($_FILES['resume'])) {
    json_exit(400, ['ok' => false, 'error' => 'Please attach your resume (PDF or Image).']);
}

$file = $_FILES['resume'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    json_exit(400, ['ok' => false, 'error' => 'Resume upload failed (code ' . (int)($file['error'] ?? -1) . ').']);
}

$maxSize = 10 * 1024 * 1024; // 10 MB
if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxSize) {
    json_exit(400, ['ok' => false, 'error' => 'Resume file must be under 10 MB.']);
}

$allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];
$allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

$origName = (string)($file['name'] ?? 'resume');
$ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
if (!in_array($ext, $allowedExt, true)) {
    json_exit(400, ['ok' => false, 'error' => 'Only PDF or Image files (JPG, JPEG, PNG, WEBP) are allowed.']);
}

if (function_exists('finfo_open')) {
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo) {
        $detectedMime = (string)finfo_file($finfo, (string)$file['tmp_name']);
        finfo_close($finfo);
        if ($detectedMime !== '' && !in_array($detectedMime, $allowedMimes, true)) {
            json_exit(400, ['ok' => false, 'error' => 'Invalid file content. Only valid PDF or Image files are accepted.']);
        }
    }
}

$uploadDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'resumes';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
    json_exit(500, ['ok' => false, 'error' => 'Server could not create upload folder.']);
}

$htaccessPath = $uploadDir . DIRECTORY_SEPARATOR . '.htaccess';
if (!file_exists($htaccessPath)) {
    @file_put_contents($htaccessPath, "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|cgi|pl|py|sh)$\">\n  Require all denied\n</FilesMatch>\n");
}

$safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($origName, PATHINFO_FILENAME));
$safeBase = trim((string)$safeBase, '-') ?: 'resume';
$safeBase = substr($safeBase, 0, 40);
$finalName = date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '-' . $safeBase . '.' . $ext;
$destPath = $uploadDir . DIRECTORY_SEPARATOR . $finalName;

if (!move_uploaded_file((string)$file['tmp_name'], $destPath)) {
    json_exit(500, ['ok' => false, 'error' => 'Failed to save uploaded resume on server.']);
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

$role = trim((string)($_POST['role'] ?? ''));
$name = trim((string)($_POST['name'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$experience = trim((string)($_POST['experience'] ?? ''));
$about = trim((string)($_POST['about'] ?? ''));

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

$scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/pages/career-apply.php'));
$rootPath = preg_replace('#/pages$#', '', rtrim($scriptDir, '/'));
$resumeUrl = $scheme . '://' . $host . $rootPath . '/uploads/resumes/' . rawurlencode($finalName);

$leadId = null;
try {
    $pdo = get_leads_pdo();
    $stmt = $pdo->prepare('
        INSERT INTO career_applications
            (role, name, phone, experience, about, resume_filename, resume_url, status, ip_address)
        VALUES
            (:role, :name, :phone, :experience, :about, :resume_filename, :resume_url, :status, :ip_address)
    ');
    $stmt->execute([
        ':role' => substr($role ?: 'General / Open Role', 0, 120),
        ':name' => substr($name ?: 'Applicant', 0, 150),
        ':phone' => substr($phone, 0, 50),
        ':experience' => substr($experience, 0, 100),
        ':about' => substr($about, 0, 5000),
        ':resume_filename' => $finalName,
        ':resume_url' => $resumeUrl,
        ':status' => 'New',
        ':ip_address' => get_client_ip(),
    ]);
    $leadId = (int)$pdo->lastInsertId();
} catch (Throwable $e) {
    // Resume upload already succeeded; avoid breaking WhatsApp handoff if DB write fails
}

json_exit(200, [
    'ok' => true,
    'leadId' => $leadId,
    'resumeUrl' => $resumeUrl,
]);
