<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(0);
header('Content-Type: application/json; charset=UTF-8');

require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

function enquiry_exit(int $status, array $payload): void {
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    enquiry_exit(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$name = trim((string)($_POST['name'] ?? ''));
$email = trim((string)($_POST['email'] ?? ''));
$phone = trim((string)($_POST['phone'] ?? ''));
$company = trim((string)($_POST['company'] ?? ''));
$service = trim((string)($_POST['service'] ?? ''));
$message = trim((string)($_POST['message'] ?? ''));

if ($name === '' || $phone === '' || $service === '' || $message === '') {
    enquiry_exit(400, ['ok' => false, 'error' => 'Required fields are missing.']);
}

try {
    $pdo = get_leads_pdo();
    $stmt = $pdo->prepare('
        INSERT INTO contact_enquiries
            (name, email, phone, company, service, message, status, ip_address)
        VALUES
            (:name, :email, :phone, :company, :service, :message, :status, :ip_address)
    ');
    $stmt->execute([
        ':name' => substr($name, 0, 150),
        ':email' => substr($email, 0, 160),
        ':phone' => substr($phone, 0, 50),
        ':company' => substr($company, 0, 150),
        ':service' => substr($service, 0, 120),
        ':message' => substr($message, 0, 5000),
        ':status' => 'New',
        ':ip_address' => get_client_ip(),
    ]);

    enquiry_exit(200, [
        'ok' => true,
        'leadId' => (int)$pdo->lastInsertId(),
    ]);
} catch (Throwable $e) {
    enquiry_exit(500, ['ok' => false, 'error' => 'Failed to save enquiry.']);
}
