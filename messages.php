<?php
// ═══════════════════════════════════════════════════════════════════════════
// MESSAGES API
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($action) {

        // ───── SEND MESSAGE ───────────────────────────────────────────────
        case 'send':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            
            $recipient_id = (int)($data['recipient_id'] ?? 0);
            $body = trim($data['body'] ?? '');
            $product_id = (int)($data['product_id'] ?? 0) ?: null;
            $order_id = (int)($data['order_id'] ?? 0) ?: null;
            $subject = trim($data['subject'] ?? '');

            if (!$recipient_id || !$body) {
                jsonResponse(false, null, 'Recipient and message required');
            }

            if (strlen($body) > 5000) {
                jsonResponse(false, null, 'Message too long (max 5000 chars)');
            }

            $db = getDB();
            
            $stmt = $db->prepare("
                INSERT INTO messages 
                (sender_id, recipient_id, product_id, order_id, subject, body)
                VALUES (?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $user['id'],
                $recipient_id,
                $product_id,
                $order_id,
                $subject,
                $body
            ]);

            jsonResponse(true, ['id' => $db->lastInsertId()], 'Message sent');
            break;

        // ───── GET INBOX ──────────────────────────────────────────────────
        case 'inbox':
            requireLogin();
            $user = currentUser();
            
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 20);
            $offset = ($page - 1) * $limit;

            $db = getDB();
            
            $countStmt = $db->prepare("
                SELECT COUNT(*) FROM messages WHERE recipient_id = ?
            ");
            $countStmt->execute([$user['id']]);
            $total = $countStmt->fetchColumn();

            // FIXED: Added parameterized query to prevent SQL injection
            $unreadStmt = $db->prepare("SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND is_read = FALSE");
            $unreadStmt->execute([$user['id']]);
            $unread = $unreadStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT
                    m.id, m.sender_id, m.subject, m.body, m.is_read,
                    m.created_at, u.full_name, u.profile_picture
                FROM messages m
                LEFT JOIN users u ON m.sender_id = u.id
                WHERE m.recipient_id = ?
                ORDER BY m.is_read ASC, m.created_at DESC
                LIMIT ? OFFSET ?
            ");

            $stmt->execute([$user['id'], $limit, $offset]);
            $messages = $stmt->fetchAll();

            jsonResponse(true, [
                'messages' => $messages,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'unread' => $unread
                ]
            ]);
            break;

        // ───── GET CONVERSATION ───────────────────────────────────────────
        case 'conversation':
            requireLogin();
            $user = currentUser();
            $sender_id = (int)($_GET['sender_id'] ?? 0);

            if (!$sender_id) jsonResponse(false, null, 'Sender ID required');

            $db = getDB();
            
            // Mark as read
            $readStmt = $db->prepare("
                UPDATE messages SET is_read = TRUE, read_at = NOW()
                WHERE recipient_id = ? AND sender_id = ?
            ");
            $readStmt->execute([$user['id'], $sender_id]);

            // Get messages
            $stmt = $db->prepare("
                SELECT m.*, u.full_name
                FROM messages m
                LEFT JOIN users u ON m.sender_id = u.id
                WHERE (m.sender_id = ? AND m.recipient_id = ?)
                   OR (m.sender_id = ? AND m.recipient_id = ?)
                ORDER BY m.created_at ASC
                LIMIT 100
            ");

            $stmt->execute([$user['id'], $sender_id, $sender_id, $user['id']]);
            $messages = $stmt->fetchAll();

            // Get sender info
            $senderStmt = $db->prepare("
                SELECT id, full_name, profile_picture FROM users WHERE id = ?
            ");
            $senderStmt->execute([$sender_id]);
            $sender = $senderStmt->fetch();

            jsonResponse(true, [
                'sender' => $sender,
                'messages' => $messages
            ]);
            break;

        // ───── SEARCH CONVERSATIONS ───────────────────────────────────────
        case 'search_users':
            requireLogin();
            $user = currentUser();
            $query = trim($_GET['q'] ?? '');

            if (strlen($query) < 2) jsonResponse(false, null, 'Minimum 2 characters');

            $db = getDB();
            $stmt = $db->prepare("
                SELECT id, full_name, profile_picture FROM users
                WHERE (full_name LIKE ? OR email LIKE ?)
                AND id != ?
                LIMIT 10
            ");

            $stmt->execute(['%' . $query . '%', '%' . $query . '%', $user['id']]);
            $users = $stmt->fetchAll();

            jsonResponse(true, $users);
            break;

        default:
            jsonResponse(false, null, 'Invalid action');
    }

} catch (Exception $e) {
    error_log('Messages API Error: ' . $e->getMessage());
    // FIXED: Don't expose internal error messages to clients
    jsonResponse(false, null, 'An error occurred. Please try again later.');
}
