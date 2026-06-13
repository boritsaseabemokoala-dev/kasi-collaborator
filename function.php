<?php
// ── function.php — Shared helper functions for all PHP files ─────────────
// This file contains commonly used functions across the application

require_once __DIR__ . '/config.php';

// ── CSRF Token Generation & Validation ────────────────────────────────
function csrf_token(): string {
    startSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

function verify_csrf(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ── Rate Limiting (simple file-based) ──────────────────────────────────
function check_rate_limit(string $identifier, int $max_attempts = 10, int $window_seconds = 300): bool {
    $file = sys_get_temp_dir() . '/rate_limit_' . md5($identifier);
    $now = time();

    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if ($data && $data['expires'] > $now) {
            if ($data['attempts'] >= $max_attempts) {
                return false; // Rate limited
            }
            $data['attempts']++;
        } else {
            $data = ['attempts' => 1, 'expires' => $now + $window_seconds];
        }
    } else {
        $data = ['attempts' => 1, 'expires' => $now + $window_seconds];
    }

    file_put_contents($file, json_encode($data));
    return true;
}

// ── Input Validation Helpers ───────────────────────────────────────────
function validate_int($value, int $min = 0, int $max = PHP_INT_MAX): ?int {
    $val = filter_var($value, FILTER_VALIDATE_INT);
    if ($val === false || $val < $min || $val > $max) return null;
    return $val;
}

function validate_email(string $email): ?string {
    $email = filter_var(trim($email), FILTER_SANITIZE_EMAIL);
    return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
}

function sanitize_string(string $str, int $max_length = 255): string {
    $str = trim($str);
    $str = substr($str, 0, $max_length);
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// ── XSS-Safe Output (for use in HTML attributes) ──────────────────────
function xss_attr(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

// ── Error Logging ────────────────────────────────────────────────────────
function log_error(string $message, array $context = []): void {
    $log_entry = date('Y-m-d H:i:s') . ' | ' . $message;
    if (!empty($context)) {
        $log_entry .= ' | ' . json_encode($context);
    }
    error_log($log_entry);
}

// ── Redirect Helper ───────────────────────────────────────────────────
function redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

// ── API-Only Require Login (returns JSON) ──────────────────────────────
function require_api_login(): void {
    $user = currentUser();
    if (!$user) {
        jsonResponse(false, null, 'Authentication required');
    }
}

// ── Admin-Only Access (returns JSON) ───────────────────────────────────
function require_admin_api(): void {
    $user = currentUser();
    if (!$user || $user['role'] !== 'admin') {
        jsonResponse(false, null, 'Admin access required');
    }
}

// ── Paginate Array ──────────────────────────────────────────────────────
function paginate_array(array $items, int $page = 1, int $per_page = 20): array {
    $total = count($items);
    $total_pages = (int) ceil($total / $per_page);
    $page = max(1, min($page, $total_pages));
    $offset = ($page - 1) * $per_page;

    return [
        'items' => array_slice($items, $offset, $per_page),
        'page' => $page,
        'per_page' => $per_page,
        'total' => $total,
        'total_pages' => $total_pages
    ];
}

// ── File Upload with Security ─────────────────────────────────────────
function upload_image(array $file, string $prefix = 'img'): ?string {
    if (empty($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK) {
        return null;
    }

    $allowed_mimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);

    if (!in_array($mime, $allowed_mimes, true)) {
        return null;
    }

    $ext = match($mime) {
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/gif' => 'gif',
        'image/webp' => 'webp',
        default => null
    };

    if (!$ext) return null;
    if ($file['size'] > 5 * 1024 * 1024) return null; // 5MB max

    $dir = __DIR__ . '/../uploads/';
    if (!is_dir($dir)) {
        mkdir($dir, 0750, true); // More secure permissions
    }

    $filename = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $path = $dir . $filename;

    if (move_uploaded_file($file['tmp_name'], $path)) {
        return $filename;
    }

    return null;
}

// ── ZAR Currency Formatter ─────────────────────────────────────────────
function format_zar(float $amount): string {
    return 'R ' . number_format($amount, 2, '.', ',');
}

// ── Generate Slug from String ──────────────────────────────────────────
function generate_slug(string $str): string {
    $str = strtolower(trim($str));
    $str = preg_replace('/[^a-z0-9\s-]/', '', $str);
    $str = preg_replace('/[\s-]+/', '-', $str);
    return trim($str, '-');
}