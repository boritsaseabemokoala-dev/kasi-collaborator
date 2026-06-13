<?php
// ═══════════════════════════════════════════════════════════════════════════
// REVIEWS API
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($action) {

        // ───── GET PRODUCT REVIEWS ────────────────────────────────────────
        case 'product':
            $product_id = (int)($_GET['id'] ?? 0);
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 10);
            $offset = ($page - 1) * $limit;

            if (!$product_id) jsonResponse(false, null, 'Product ID required');

            $db = getDB();
            
            $countStmt = $db->prepare("
                SELECT COUNT(*) FROM reviews 
                WHERE product_id = ? AND status = 'approved'
            ");
            $countStmt->execute([$product_id]);
            $total = $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT 
                    r.id, r.rating, r.title, r.comment, r.helpful_count,
                    r.created_at, u.full_name, u.profile_picture,
                    r.verified_purchase
                FROM reviews r
                LEFT JOIN users u ON r.reviewer_id = u.id
                WHERE r.product_id = ? AND r.status = 'approved'
                ORDER BY r.created_at DESC
                LIMIT ? OFFSET ?
            ");

            $stmt->execute([$product_id, $limit, $offset]);
            $reviews = $stmt->fetchAll();

            jsonResponse(true, [
                'reviews' => $reviews,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]
            ]);
            break;

        // ───── CREATE REVIEW ──────────────────────────────────────────────
        case 'create':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            
            $product_id = (int)($data['product_id'] ?? 0);
            $order_id = (int)($data['order_id'] ?? 0);
            $rating = (int)($data['rating'] ?? 0);
            $title = trim($data['title'] ?? '');
            $comment = trim($data['comment'] ?? '');

            if (!$product_id || $rating < 1 || $rating > 5) {
                jsonResponse(false, null, 'Product ID and rating (1-5) required');
            }

            $db = getDB();

            // Verify user purchased the product
            if ($order_id) {
                $checkStmt = $db->prepare("
                    SELECT COUNT(*) FROM order_items oi
                    JOIN orders o ON oi.order_id = o.id
                    WHERE oi.product_id = ? AND o.id = ? AND o.buyer_id = ?
                ");
                $checkStmt->execute([$product_id, $order_id, $user['id']]);
                if ($checkStmt->fetchColumn() == 0) {
                    jsonResponse(false, null, 'You must purchase this product to review');
                }
            }

            // Check if already reviewed
            $existingStmt = $db->prepare("
                SELECT id FROM reviews 
                WHERE product_id = ? AND reviewer_id = ?
            ");
            $existingStmt->execute([$product_id, $user['id']]);
            if ($existingStmt->fetch()) {
                jsonResponse(false, null, 'You already reviewed this product');
            }

            // Get vendor ID
            $vendorStmt = $db->prepare("SELECT vendor_id FROM products WHERE id = ?");
            $vendorStmt->execute([$product_id]);
            $product = $vendorStmt->fetch();
            
            if (!$product) jsonResponse(false, null, 'Product not found');

            // Create review
            $stmt = $db->prepare("
                INSERT INTO reviews 
                (product_id, order_id, reviewer_id, vendor_id, rating, title, comment,
                 verified_purchase, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
            ");

            $stmt->execute([
                $product_id,
                $order_id ?: null,
                $user['id'],
                $product['vendor_id'],
                $rating,
                $title,
                $comment,
                $order_id ? 1 : 0
            ]);

            // Update product rating
            updateProductRating($db, $product_id);

            jsonResponse(true, ['id' => $db->lastInsertId()], 'Review submitted (pending approval)');
            break;

        // ───── UPDATE REVIEW ──────────────────────────────────────────────
        case 'update':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            $review_id = (int)($data['id'] ?? 0);

            if (!$review_id) jsonResponse(false, null, 'Review ID required');

            $db = getDB();

            // Verify ownership
            $reviewStmt = $db->prepare("SELECT reviewer_id FROM reviews WHERE id = ?");
            $reviewStmt->execute([$review_id]);
            $review = $reviewStmt->fetch();
            
            if (!$review || $review['reviewer_id'] != $user['id']) {
                jsonResponse(false, null, 'Unauthorized');
            }

            $stmt = $db->prepare("
                UPDATE reviews SET
                    rating = ?,
                    title = ?,
                    comment = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $data['rating'],
                $data['title'] ?? '',
                $data['comment'] ?? '',
                $review_id
            ]);

            jsonResponse(true, null, 'Review updated');
            break;

        // ───── DELETE REVIEW ──────────────────────────────────────────────
        case 'delete':
            requireLogin();
            $user = currentUser();
            $review_id = (int)($_POST['id'] ?? 0);

            if (!$review_id) jsonResponse(false, null, 'Review ID required');

            $db = getDB();

            $reviewStmt = $db->prepare("SELECT reviewer_id, product_id FROM reviews WHERE id = ?");
            $reviewStmt->execute([$review_id]);
            $review = $reviewStmt->fetch();
            
            if (!$review || $review['reviewer_id'] != $user['id']) {
                jsonResponse(false, null, 'Unauthorized');
            }

            $stmt = $db->prepare("DELETE FROM reviews WHERE id = ?");
            $stmt->execute([$review_id]);

            // Update product rating
            updateProductRating($db, $review['product_id']);

            jsonResponse(true, null, 'Review deleted');
            break;

        // ───── HELPFUL REVIEW ─────────────────────────────────────────────
        case 'helpful':
            requireLogin();
            $review_id = (int)($_POST['id'] ?? 0);
            $helpful = (int)($_POST['helpful'] ?? 1);

            if (!$review_id) jsonResponse(false, null, 'Review ID required');

            $db = getDB();

            if ($helpful) {
                $stmt = $db->prepare("UPDATE reviews SET helpful_count = helpful_count + 1 WHERE id = ?");
            } else {
                $stmt = $db->prepare("UPDATE reviews SET unhelpful_count = unhelpful_count + 1 WHERE id = ?");
            }

            $stmt->execute([$review_id]);

            jsonResponse(true, null, 'Vote recorded');
            break;

        // ───── VENDOR REVIEWS ─────────────────────────────────────────────
        case 'vendor':
            $vendor_id = (int)($_GET['id'] ?? 0);
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 10);
            $offset = ($page - 1) * $limit;

            if (!$vendor_id) jsonResponse(false, null, 'Vendor ID required');

            $db = getDB();
            
            $countStmt = $db->prepare("
                SELECT COUNT(*) FROM reviews 
                WHERE vendor_id = ? AND status = 'approved'
            ");
            $countStmt->execute([$vendor_id]);
            $total = $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT 
                    r.id, r.rating, r.title, r.comment,
                    r.created_at, u.full_name, p.name as product_name
                FROM reviews r
                LEFT JOIN users u ON r.reviewer_id = u.id
                LEFT JOIN products p ON r.product_id = p.id
                WHERE r.vendor_id = ? AND r.status = 'approved'
                ORDER BY r.created_at DESC
                LIMIT ? OFFSET ?
            ");

            $stmt->execute([$vendor_id, $limit, $offset]);
            $reviews = $stmt->fetchAll();

            // Get average rating
            $ratingStmt = $db->prepare("
                SELECT AVG(rating) as avg_rating, COUNT(*) as total
                FROM reviews
                WHERE vendor_id = ? AND status = 'approved'
            ");
            $ratingStmt->execute([$vendor_id]);
            $stats = $ratingStmt->fetch();

            jsonResponse(true, [
                'reviews' => $reviews,
                'stats' => $stats,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]
            ]);
            break;

        default:
            jsonResponse(false, null, 'Invalid action');
    }

} catch (Exception $e) {
    error_log($e->getMessage());
    jsonResponse(false, null, 'Server error');
}

// ─────────────────────────────────────────────────────────────────────────
// Helper function to update product rating
function updateProductRating($db, $product_id) {
    $stmt = $db->prepare("
        SELECT AVG(rating) as avg_rating, COUNT(*) as count
        FROM reviews
        WHERE product_id = ? AND status = 'approved'
    ");
    $stmt->execute([$product_id]);
    $result = $stmt->fetch();

    $updateStmt = $db->prepare("
        UPDATE products SET
            rating = ?,
            total_reviews = ?
        WHERE id = ?
    ");

    $updateStmt->execute([
        $result['avg_rating'] ?? 0,
        $result['count'] ?? 0,
        $product_id
    ]);
}
