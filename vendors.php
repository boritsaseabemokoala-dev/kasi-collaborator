<?php
// ═══════════════════════════════════════════════════════════════════════════
// VENDOR API
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($action) {

        // ───── GET VENDOR PROFILE ─────────────────────────────────────────
        case 'profile':
            $vendor_id = (int)($_GET['id'] ?? 0);
            
            if (!$vendor_id) {
                // Get current user's vendor profile
                requireLogin();
                $user = currentUser();
                $db = getDB();
                $stmt = $db->prepare("SELECT * FROM vendor_profiles WHERE user_id = ?");
                $stmt->execute([$user['id']]);
            } else {
                // Get any public vendor profile
                $db = getDB();
                $stmt = $db->prepare("SELECT * FROM vendor_profiles WHERE id = ? AND is_active = TRUE");
                $stmt->execute([$vendor_id]);
            }
            
            $vendor = $stmt->fetch();
            if (!$vendor) jsonResponse(false, null, 'Vendor not found');

            // Get additional stats
            $statsStmt = $db->prepare("
                SELECT 
                    COUNT(DISTINCT p.id) as total_products,
                    COUNT(DISTINCT o.id) as total_orders,
                    AVG(r.rating) as avg_rating,
                    COUNT(vf.id) as followers
                FROM vendor_profiles v
                LEFT JOIN products p ON v.id = p.vendor_id AND p.status = 'active'
                LEFT JOIN orders o ON v.id = o.vendor_id
                LEFT JOIN reviews r ON v.id = r.vendor_id AND r.status = 'approved'
                LEFT JOIN vendor_followers vf ON v.id = vf.vendor_id
                WHERE v.id = ?
            ");
            $statsStmt->execute([$vendor['id']]);
            $vendor['stats'] = $statsStmt->fetch();

            jsonResponse(true, $vendor);
            break;

        // ───── CREATE VENDOR STORE ───────────────────────────────────────
        case 'create_store':
            requireLogin();
            $user = currentUser();
            
            if ($user['role'] !== 'seller' && $user['role'] !== 'both') {
                jsonResponse(false, null, 'You need seller account to create store');
            }

            $data = json_decode(file_get_contents('php://input'), true);
            
            if (!$data['store_name']) jsonResponse(false, null, 'Store name required');

            $db = getDB();
            
            // Check if already has vendor account
            $check = $db->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
            $check->execute([$user['id']]);
            if ($check->fetch()) jsonResponse(false, null, 'You already have a store');

            $stmt = $db->prepare("
                INSERT INTO vendor_profiles 
                (user_id, store_name, store_description, category)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $user['id'],
                $data['store_name'],
                $data['store_description'] ?? '',
                $data['category'] ?? 'other'
            ]);

            jsonResponse(true, ['vendor_id' => $db->lastInsertId()], 'Store created');
            break;

        // ───── UPDATE VENDOR PROFILE ──────────────────────────────────────
        case 'update':
            requireLogin();
            $user = currentUser();
            
            $db = getDB();
            $vendor = $db->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
            $vendor->execute([$user['id']]);
            $vendor_profile = $vendor->fetch();
            
            if (!$vendor_profile) jsonResponse(false, null, 'No vendor profile found');

            $data = json_decode(file_get_contents('php://input'), true);

            $stmt = $db->prepare("
                UPDATE vendor_profiles SET
                    store_name = ?,
                    store_description = ?,
                    category = ?,
                    phone_business = ?,
                    address = ?,
                    city = ?,
                    country = ?,
                    zip_code = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $data['store_name'] ?? $_POST['store_name'] ?? '',
                $data['store_description'] ?? $_POST['store_description'] ?? '',
                $data['category'] ?? $_POST['category'] ?? '',
                $data['phone_business'] ?? $_POST['phone_business'] ?? '',
                $data['address'] ?? $_POST['address'] ?? '',
                $data['city'] ?? $_POST['city'] ?? '',
                $data['country'] ?? $_POST['country'] ?? '',
                $data['zip_code'] ?? $_POST['zip_code'] ?? '',
                $vendor_profile['id']
            ]);

            jsonResponse(true, null, 'Profile updated');
            break;

        // ───── GET VENDOR PRODUCTS ────────────────────────────────────────
        case 'products':
            $vendor_id = (int)($_GET['vendor_id'] ?? 0);
            
            if (!$vendor_id) {
                requireLogin();
                $user = currentUser();
                $db = getDB();
                $vendor = $db->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
                $vendor->execute([$user['id']]);
                $vendor_profile = $vendor->fetch();
                if (!$vendor_profile) jsonResponse(false, null, 'No vendor profile');
                $vendor_id = $vendor_profile['id'];
            } else {
                $db = getDB();
            }

            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 20);
            $offset = ($page - 1) * $limit;

            $countStmt = $db->prepare("SELECT COUNT(*) FROM products WHERE vendor_id = ?");
            $countStmt->execute([$vendor_id]);
            $total = $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT id, name, slug, price, stock_quantity, rating, total_sold, status
                FROM products
                WHERE vendor_id = ?
                ORDER BY created_at DESC
                LIMIT ? OFFSET ?
            ");

            $stmt->execute([$vendor_id, $limit, $offset]);
            $products = $stmt->fetchAll();

            jsonResponse(true, [
                'products' => $products,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]
            ]);
            break;

        // ───── GET VENDOR ORDERS ──────────────────────────────────────────
        case 'orders':
            requireLogin();
            $user = currentUser();
            
            $db = getDB();
            $vendor = $db->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
            $vendor->execute([$user['id']]);
            $vendor_profile = $vendor->fetch();
            
            if (!$vendor_profile) jsonResponse(false, null, 'No vendor profile');

            $status = $_GET['status'] ?? '';
            $where = 'o.vendor_id = ?';
            $params = [$vendor_profile['id']];

            if ($status) {
                $where .= ' AND o.status = ?';
                $params[] = $status;
            }

            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 20);
            $offset = ($page - 1) * $limit;

            $countStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE $where");
            $countStmt->execute($params);
            $total = $countStmt->fetchColumn();

            $params[] = $limit;
            $params[] = $offset;

            $stmt = $db->prepare("
                SELECT 
                    o.id, o.order_number, o.status, o.payment_status,
                    o.total, o.created_at,
                    u.full_name, u.email
                FROM orders o
                LEFT JOIN users u ON o.buyer_id = u.id
                WHERE $where
                ORDER BY o.created_at DESC
                LIMIT ? OFFSET ?
            ");

            $stmt->execute($params);
            $orders = $stmt->fetchAll();

            jsonResponse(true, [
                'orders' => $orders,
                'pagination' => [
                    'page' => $page,
                    'limit' => $limit,
                    'total' => $total,
                    'pages' => ceil($total / $limit)
                ]
            ]);
            break;

        // ───── FOLLOW/UNFOLLOW VENDOR ─────────────────────────────────────
        case 'follow':
            requireLogin();
            $user = currentUser();
            $vendor_id = (int)($_POST['vendor_id'] ?? 0);

            if (!$vendor_id) jsonResponse(false, null, 'Vendor ID required');

            $db = getDB();

            $checkStmt = $db->prepare("
                SELECT id FROM vendor_followers 
                WHERE user_id = ? AND vendor_id = ?
            ");
            $checkStmt->execute([$user['id'], $vendor_id]);

            if ($checkStmt->fetch()) {
                // Unfollow
                $stmt = $db->prepare("
                    DELETE FROM vendor_followers 
                    WHERE user_id = ? AND vendor_id = ?
                ");
                $stmt->execute([$user['id'], $vendor_id]);
                jsonResponse(true, null, 'Unfollowed vendor');
            } else {
                // Follow
                $stmt = $db->prepare("
                    INSERT INTO vendor_followers (user_id, vendor_id)
                    VALUES (?, ?)
                ");
                $stmt->execute([$user['id'], $vendor_id]);
                jsonResponse(true, null, 'Following vendor');
            }
            break;

        default:
            jsonResponse(false, null, 'Invalid action');
    }

} catch (Exception $e) {
    error_log($e->getMessage());
    jsonResponse(false, null, 'Server error');
}
