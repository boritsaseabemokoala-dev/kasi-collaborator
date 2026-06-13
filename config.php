<?php
// ── config.php — Database connection & shared helpers ────────────────────
// Place: /includes/config.php

// ── Database credentials ──────────────────────────────────────────────────
define('DB_HOST',    'localhost');
define('DB_NAME',    'kasi_collaborator');
define('DB_USER',    'root');       // change in production
define('DB_PASS',    '');           // change in production
define('DB_CHARSET', 'utf8mb4');

// ── Site constants ────────────────────────────────────────────────────────
define('SITE_NAME',  'Kasi Collaborator');
define('SITE_URL',   'http://localhost/kasi_collaborator');
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', SITE_URL . '/uploads/');

// ── South African currency ────────────────────────────────────────────────
define('CURRENCY',      'ZAR');
define('CURRENCY_SYMBOL', 'R');
define('VAT_RATE',      0.15);   // 15% SA VAT

// ── PDO connection (singleton) ────────────────────────────────────────────
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn  = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST, DB_NAME, DB_CHARSET
        );
        $opts = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $opts);
        } catch (PDOException $e) {
            // Never expose DB errors to the browser
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Database unavailable. Please try again later.']));
        }
    }
    return $pdo;
}

// ── Session helpers ───────────────────────────────────────────────────────
function startSession(): void {
    if (session_status() === PHP_SESSION_NONE) {
        // Session expires after 30 minutes of inactivity
        $session_timeout = 1800; // 30 minutes
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => isset($_SERVER['HTTPS']),   // Auto-detect HTTPS
            'httponly' => true,    // prevents JS from reading session cookie
            'samesite' => 'Strict'
        ]);
        session_start();

        // Check for session timeout
        if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $session_timeout)) {
            session_unset();
            session_destroy();
            session_start();
        }
        $_SESSION['last_activity'] = time();

        // Regenerate session ID periodically to prevent fixation
        if (!isset($_SESSION['created'])) {
            $_SESSION['created'] = time();
        } else if (time() - $_SESSION['created'] > 300) {
            session_regenerate_id(true);
            $_SESSION['created'] = time();
        }
    }
}

function currentUser(): ?array {
    startSession();
    return $_SESSION['user'] ?? null;
}

function requireLogin(): void {
    if (!currentUser()) {
        header('Location: ' . SITE_URL . '/auth.html');
        exit;
    }
}

function requireAdmin(): void {
    $user = currentUser();
    if (!$user || $user['role'] !== 'admin') {
        header('Location: ' . SITE_URL . '/auth.html');
        exit;
    }
}

// ── JSON response helper ──────────────────────────────────────────────────
function jsonResponse(bool $success, mixed $data = null, string $message = ''): void {
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode([
        'success' => $success,
        'data'    => $data,
        'message' => $message
    ]);
    exit;
}

// ── Input sanitisation ────────────────────────────────────────────────────
function clean(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)), ENT_QUOTES, 'UTF-8');
}

// ── Currency formatter (ZAR) ──────────────────────────────────────────────
// FIXED: original had 'RSA' as currency code — correct ISO code is 'ZAR'
function formatCurrency(float $amount, string $currency = 'ZAR'): string {
    return 'R ' . number_format($amount, 2);
}

// ── Generate unique SA-style order number ─────────────────────────────────
function generateOrderNumber(): string {
    return 'KC-' . date('Ymd') . '-' . strtoupper(substr(uniqid(), -6));
}

// ── File upload helper ────────────────────────────────────────────────────
function uploadFile(array $file, array $allowed_types = ['jpg','jpeg','png','gif','webp']): ?string {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    // Validate MIME type — not just extension (security fix)
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file['tmp_name']);
    $allowedMimes = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'gif'  => 'image/gif',
        'webp' => 'image/webp',
    ];

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_types, true)) return null;
    if (!in_array($mimeType, $allowedMimes, true)) return null;

    // Reject files > 5MB
    if ($file['size'] > 5 * 1024 * 1024) return null;

    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0755, true);
    }

    $filename    = bin2hex(random_bytes(8)) . '.' . $ext;
    $destination = UPLOAD_DIR . $filename;

    if (move_uploaded_file($file['tmp_name'], $destination)) {
        return $filename;
    }
    return null;
}

// ── Pagination helper ─────────────────────────────────────────────────────
function paginate(int $total, int $limit, int $page): array {
    $page  = max(1, $page);
    $limit = max(1, $limit);
    return [
        'page'   => $page,
        'limit'  => $limit,
        'total'  => $total,
        'pages'  => (int) ceil($total / $limit),
        'offset' => ($page - 1) * $limit
    ];
}

// ── Slug generator (for product/vendor URLs) ──────────────────────────────
function makeSlug(string $text): string {
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9\s-]/', '', $text);
    $text = preg_replace('/[\s-]+/', '-', $text);
    return trim($text, '-');
}
