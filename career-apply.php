<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$role       = trim((string)($_POST['role'] ?? ''));
$name       = trim((string)($_POST['name'] ?? ''));
$phone      = trim((string)($_POST['phone'] ?? ''));
$experience = trim((string)($_POST['experience'] ?? ''));
$about      = trim((string)($_POST['about'] ?? ''));

if ($role === '' || $name === '' || $phone === '' || $experience === '' || $about === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please fill in all required fields.']);
    exit;
}

if (!isset($_FILES['resume']) || $_FILES['resume']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Please attach your resume file.']);
    exit;
}

$file = $_FILES['resume'];
$maxBytes = 10 * 1024 * 1024; // 10 MB
if ($file['size'] > $maxBytes) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Resume file size must be under 10 MB.']);
    exit;
}

$originalName = basename((string)$file['name']);
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
$allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png'];
if (!in_array($ext, $allowed, true)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Allowed formats: PDF, DOC, DOCX, JPG, PNG.']);
    exit;
}

$uploadDir = __DIR__ . DIRECTORY_SEPARATOR . 'upload' . DIRECTORY_SEPARATOR . 'resumes';
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Failed to prepare upload directory.']);
    exit;
}

$safeSlug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($name));
$safeSlug = trim((string)$safeSlug, '-') ?: 'applicant';
$storedName = date('Ymd-His') . '-' . $safeSlug . '-' . bin2hex(random_bytes(3)) . '.' . $ext;
$destPath = $uploadDir . DIRECTORY_SEPARATOR . $storedName;

if (!move_uploaded_file($file['tmp_name'], $destPath)) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not save uploaded resume.']);
    exit;
}

// Build public URL to the uploaded resume
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'www.getitmediasolutions.com';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$relativeUrl = ($basePath === '' ? '' : $basePath) . '/upload/resumes/' . rawurlencode($storedName);
$resumeUrl = $scheme . '://' . $host . $relativeUrl;

// Persist submission data in data/career-applications.json
$dataDir = __DIR__ . DIRECTORY_SEPARATOR . 'data';
if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}
$jsonFile = $dataDir . DIRECTORY_SEPARATOR . 'career-applications.json';

$record = [
    'id'              => uniqid('app_', true),
    'role'            => $role,
    'name'            => $name,
    'phone'           => $phone,
    'experience'      => $experience,
    'about'           => $about,
    'resume_original' => $originalName,
    'resume_file'     => 'upload/resumes/' . $storedName,
    'resume_url'      => $resumeUrl,
    'submitted_at'    => date('c'),
];

$existing = [];
if (is_file($jsonFile)) {
    $raw = file_get_contents($jsonFile);
    $decoded = json_decode((string)$raw, true);
    if (is_array($decoded)) {
        $existing = $decoded;
    }
}
array_unshift($existing, $record);

file_put_contents(
    $jsonFile,
    json_encode($existing, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . PHP_EOL,
    LOCK_EX
);

echo json_encode([
    'ok'        => true,
    'resumeUrl' => $resumeUrl,
    'filePath'  => 'upload/resumes/' . $storedName,
    'record'    => $record,
]);
