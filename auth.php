<?php
// ── auth.php — Register / Login / Logout ─────────────────────────────────
// FIXED: This file was named function.php but is actually the auth handler.
// Correct path: /includes/auth.php
// Called via fetch() POST from auth.html
require_once __DIR__ . '/config.php';
startSession();

// Only accept POST requests for state-changing actions
$action = $_POST['action'] ?? $_GET['action'] ?? '';

// Prevent caching on auth endpoints
header('Cache-Control: no-store, no-cache, must-revalidate');

switch ($action) {

    // ── REGISTER ─────────────────────────────────────────────────────────
    case 'register':
        $username  = clean($_POST['username']  ?? '');
        $email     = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
        $password  = $_POST['password']  ?? '';
        $full_name = clean($_POST['full_name'] ?? '');
        $role      = in_array($_POST['role'] ?? '', ['buyer','seller','both','employer','employee'], true)
                        ? $_POST['role'] : 'buyer';

        // Validate
        if (!$username || strlen($username) < 3) {
            jsonResponse(false, null, 'Username must be at least 3 characters.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            jsonResponse(false, null, 'Please enter a valid email address.');
        }
        if (strlen($password) < 8) {
            jsonResponse(false, null, 'Password must be at least 8 characters.');
        }
        if (!preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            jsonResponse(false, null, 'Password must contain at least one uppercase letter and one number.');
        }
        if (!$full_name) {
            jsonResponse(false, null, 'Full name is required.');
        }

        $db   = getDB();
        $stmt = $db->prepare('SELECT id FROM users WHERE email = ? OR username = ?');
        $stmt->execute([$email, $username]);
        if ($stmt->fetch()) {
            jsonResponse(false, null, 'That email or username is already registered.');
        }

        $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
        $ins  = $db->prepare(
            'INSERT INTO users (username, email, password_hash, full_name, role)
             VALUES (?, ?, ?, ?, ?)'
        );
        $ins->execute([$username, $email, $hash, $full_name, $role]);
        $userId = (int) $db->lastInsertId();

        $userData = [
            'id'        => $userId,
            'username'  => $username,
            'email'     => $email,
            'full_name' => $full_name,
            'role'      => $role,
            'avatar_url' => null
        ];
        $_SESSION['user'] = $userData;

        // Regenerate session ID after login to prevent fixation
        session_regenerate_id(true);

        jsonResponse(true, $userData, 'Registration successful! Welcome to Kasi Collaborator.');
        break;

    // ── LOGIN ─────────────────────────────────────────────────────────────
    case 'login':
        $email    = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            jsonResponse(false, null, 'Email and password are required.');
        }

        $db   = getDB();
        $stmt = $db->prepare(
            'SELECT id, username, email, full_name, password_hash, role, avatar_url, status
             FROM users WHERE email = ?'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            // Generic message prevents user enumeration
            jsonResponse(false, null, 'Invalid email or password.');
        }

        if ($user['status'] !== 'active') {
            jsonResponse(false, null, 'This account has been suspended. Contact support.');
        }

        unset($user['password_hash'], $user['status']);
        $_SESSION['user'] = $user;

        session_regenerate_id(true);

        jsonResponse(true, $user, 'Welcome back, ' . $user['full_name'] . '!');
        break;

    // ── LOGOUT ────────────────────────────────────────────────────────────
    case 'logout':
        $_SESSION = [];
        session_destroy();
        jsonResponse(true, null, 'You have been logged out.');
        break;

    // ── STATUS CHECK ──────────────────────────────────────────────────────
    case 'status':
        $user = currentUser();
        jsonResponse(true, $user, $user ? 'Authenticated' : 'Guest');
        break;

    default:
        http_response_code(400);
        jsonResponse(false, null, 'Unknown action.');
}
