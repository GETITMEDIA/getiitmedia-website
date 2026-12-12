<?php
declare(strict_types=1);

/**
 * Shared database connection, schema bootstrap, and admin auth helpers.
 * Default driver: SQLite (Website/data/leads.sqlite) — zero config needed.
 * Optional MySQL: define DB_DRIVER='mysql', DB_HOST, DB_NAME, DB_USER, DB_PASS
 * via environment variables or create Website/pages/db-config.php.
 */

if (file_exists(__DIR__ . DIRECTORY_SEPARATOR . 'db-config.php')) {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'db-config.php';
}

function get_leads_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $driver = defined('GETIT_DB_DRIVER') ? GETIT_DB_DRIVER : (getenv('GETIT_DB_DRIVER') ?: 'sqlite');

    if ($driver === 'mysql') {
        $host = defined('GETIT_DB_HOST') ? GETIT_DB_HOST : (getenv('GETIT_DB_HOST') ?: '127.0.0.1');
        $name = defined('GETIT_DB_NAME') ? GETIT_DB_NAME : (getenv('GETIT_DB_NAME') ?: 'getitmedia_leads');
        $user = defined('GETIT_DB_USER') ? GETIT_DB_USER : (getenv('GETIT_DB_USER') ?: 'root');
        $pass = defined('GETIT_DB_PASS') ? GETIT_DB_PASS : (getenv('GETIT_DB_PASS') ?: '');
        $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        init_mysql_schema($pdo);
        return $pdo;
    }

    $dataDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dataDir) && !mkdir($dataDir, 0755, true) && !is_dir($dataDir)) {
        throw new RuntimeException('Could not create data directory for leads database.');
    }

    $htaccessPath = $dataDir . DIRECTORY_SEPARATOR . '.htaccess';
    if (!file_exists($htaccessPath)) {
        @file_put_contents($htaccessPath, "Require all denied\n");
    }

    $dbPath = $dataDir . DIRECTORY_SEPARATOR . 'leads.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA foreign_keys = ON;');
    init_sqlite_schema($pdo);
    seed_default_admin($pdo);

    return $pdo;
}

function init_sqlite_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS career_applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            role TEXT NOT NULL,
            name TEXT NOT NULL,
            phone TEXT NOT NULL,
            experience TEXT NOT NULL,
            about TEXT NOT NULL,
            resume_filename TEXT DEFAULT '',
            resume_url TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'New',
            notes TEXT DEFAULT '',
            ip_address TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );

        CREATE TABLE IF NOT EXISTS contact_enquiries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL,
            phone TEXT NOT NULL,
            company TEXT DEFAULT '',
            service TEXT NOT NULL,
            message TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'New',
            notes TEXT DEFAULT '',
            ip_address TEXT DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
    ");
}

function init_mysql_schema(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS admin_users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            username VARCHAR(60) NOT NULL UNIQUE,
            password_hash VARCHAR(255) NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS career_applications (
            id INT AUTO_INCREMENT PRIMARY KEY,
            role VARCHAR(120) NOT NULL,
            name VARCHAR(150) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            experience VARCHAR(100) NOT NULL,
            about TEXT NOT NULL,
            resume_filename VARCHAR(255) DEFAULT '',
            resume_url TEXT,
            status VARCHAR(30) NOT NULL DEFAULT 'New',
            notes TEXT,
            ip_address VARCHAR(64) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

        CREATE TABLE IF NOT EXISTS contact_enquiries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(150) NOT NULL,
            email VARCHAR(160) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            company VARCHAR(150) DEFAULT '',
            service VARCHAR(120) NOT NULL,
            message TEXT NOT NULL,
            status VARCHAR(30) NOT NULL DEFAULT 'New',
            notes TEXT,
            ip_address VARCHAR(64) DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
    seed_default_admin($pdo);
}

function seed_default_admin(PDO $pdo): void {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    if ($count === 0) {
        $stmt = $pdo->prepare('INSERT INTO admin_users (username, password_hash) VALUES (:u, :p)');
        $stmt->execute([
            ':u' => 'admin',
            ':p' => password_hash('admin', PASSWORD_DEFAULT),
        ]);
    }
}

function get_client_ip(): string {
    $keys = ['HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'];
    foreach ($keys as $k) {
        if (!empty($_SERVER[$k])) {
            $parts = explode(',', (string)$_SERVER[$k]);
            return substr(trim($parts[0]), 0, 64);
        }
    }
    return '';
}

function admin_start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 80) === 443)
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function admin_csrf_token(): string {
    admin_start_session();
    if (empty($_SESSION['admin_csrf'])) {
        $_SESSION['admin_csrf'] = bin2hex(random_bytes(24));
    }
    return (string)$_SESSION['admin_csrf'];
}

function admin_verify_csrf(?string $token): bool {
    admin_start_session();
    $expected = (string)($_SESSION['admin_csrf'] ?? '');
    return $expected !== '' && is_string($token) && hash_equals($expected, $token);
}

function admin_is_logged_in(): bool {
    admin_start_session();
    return !empty($_SESSION['admin_logged_in']) && !empty($_SESSION['admin_username']);
}

function admin_require_login(): void {
    if (!admin_is_logged_in()) {
        header('Location: admin-login.php');
        exit;
    }
}

function esc(?string $val): string {
    return htmlspecialchars((string)$val, ENT_QUOTES, 'UTF-8');
}
