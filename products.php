<?php
// ═══════════════════════════════════════════════════════════════════════════
// PRODUCTS API
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$method = $_SERVER['REQUEST_METHOD'];

try {
    switch ($action) {

        // ───── GET ALL PRODUCTS (Catalog) ─────────────────────────────────
        case 'list':
            $page = max(1, (int)($_GET['page'] ?? 1));
            // FIXED: Limit capped at 100 to prevent performance issues
            $limit = min(100, max(1, (int)($_GET['limit'] ?? 12)));
            $offset = ($page - 1) * $limit;
            $search = $_GET['search'] ?? '';
            $category = $_GET['category'] ?? '';
            $vendor_id = $_GET['vendor_id'] ?? '';
            $sort = $_GET['sort'] ?? 'newest';

            $db = getDB();
            $where = ['p.status = ?'];
            $params = ['active'];

            if ($search) {
                $where[] = "MATCH(p.name, p.description) AGAINST(? IN BOOLEAN MODE)";
                $params[] = $search;
            }
            if ($category) {
                $where[] = "p.category = ?";
                $params[] = $category;
            }
            if ($vendor_id) {
                $where[] = "p.vendor_id = ?";
                $params[] = $vendor_id;
            }

            $orderBy = match($sort) {
                'price_low' => 'p.price ASC',
                'price_high' => 'p.price DESC',
                'popular' => 'p.total_sold DESC',
                'rating' => 'p.rating DESC',
                default => 'p.created_at DESC'
            };

            $whereClause = implode(' AND ', $where);
            
            // Get total count
            $countStmt = $db->prepare("SELECT COUNT(*) FROM products p WHERE $whereClause");
            $countStmt->execute($params);
            $total = $countStmt->fetchColumn();

            // Get paginated results with vendor info
            $sql = "SELECT 
                        p.id, p.name, p.slug, p.price, p.compare_price, p.thumbnail,
                        p.rating, p.total_reviews, p.total_sold, p.created_at,
                        v.store_name, v.id as vendor_id, v.rating as vendor_rating
                    FROM products p
                    LEFT JOIN vendor_profiles v ON p.vendor_id = v.id
                    WHERE $whereClause
                    ORDER BY $orderBy
                    LIMIT ? OFFSET ?";
            
            $params[] = $limit;
            $params[] = $offset;
            
            $stmt = $db->prepare($sql);
            $stmt->execute($params);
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

        // ───── GET SINGLE PRODUCT ─────────────────────────────────────────
        case 'get':
            $product_id = (int)($_GET['id'] ?? 0);
            if (!$product_id) jsonResponse(false, null, 'Product ID required');

            $db = getDB();
            $stmt = $db->prepare("
                SELECT 
                    p.*, 
                    v.id as vendor_id, v.store_name, v.store_logo, v.rating as vendor_rating,
                    v.total_reviews as vendor_reviews
                FROM products p
                LEFT JOIN vendor_profiles v ON p.vendor_id = v.id
                WHERE p.id = ? AND p.status = 'active'
            ");
            $stmt->execute([$product_id]);
            $product = $stmt->fetch();

            if (!$product) jsonResponse(false, null, 'Product not found');

            // Get variants
            $variantStmt = $db->prepare("SELECT * FROM product_variants WHERE product_id = ?");
            $variantStmt->execute([$product_id]);
            $product['variants'] = $variantStmt->fetchAll();

            // Get reviews
            $reviewStmt = $db->prepare("
                SELECT r.*, u.full_name, u.profile_picture
                FROM reviews r
                LEFT JOIN users u ON r.reviewer_id = u.id
                WHERE r.product_id = ? AND r.status = 'approved'
                ORDER BY r.created_at DESC
                LIMIT 10
            ");
            $reviewStmt->execute([$product_id]);
            $product['reviews'] = $reviewStmt->fetchAll();

            jsonResponse(true, $product);
            break;

        // ───── CREATE PRODUCT (Seller) ────────────────────────────────────
        case 'create':
            requireLogin();
            $user = currentUser();
            
            $db = getDB();
            $vendor = $db->prepare("SELECT id FROM vendor_profiles WHERE user_id = ?");
            $vendor->execute([$user['id']]);
            $vendor_profile = $vendor->fetch();
            
            if (!$vendor_profile) jsonResponse(false, null, 'You must have a seller account');

            $data = json_decode(file_get_contents('php://input'), true);
            
            if (!$data['name'] || !$data['price']) {
                jsonResponse(false, null, 'Name and price required');
            }

            // Generate slug
            $slug = strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', '-', $data['name']), '-'));
            
            $stmt = $db->prepare("
                INSERT INTO products 
                (vendor_id, name, slug, description, category, price, compare_price, 
                 cost_price, stock_quantity, sku, thumbnail, tags)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $vendor_profile['id'],
                $data['name'],
                $slug,
                $data['description'] ?? '',
                $data['category'] ?? 'other',
                $data['price'],
                $data['compare_price'] ?? null,
                $data['cost_price'] ?? null,
                $data['stock_quantity'] ?? 0,
                $data['sku'] ?? null,
                $data['thumbnail'] ?? null,
                json_encode($data['tags'] ?? [])
            ]);

            $product_id = $db->lastInsertId();
            jsonResponse(true, ['id' => $product_id], 'Product created');
            break;

        // ───── UPDATE PRODUCT ─────────────────────────────────────────────
        case 'update':
            requireLogin();
            $user = currentUser();
            $product_id = (int)($_POST['id'] ?? 0);

            $db = getDB();
            
            // Verify ownership
            $productCheck = $db->prepare("
                SELECT p.id FROM products p
                LEFT JOIN vendor_profiles v ON p.vendor_id = v.id
                WHERE p.id = ? AND v.user_id = ?
            ");
            $productCheck->execute([$product_id, $user['id']]);
            if (!$productCheck->fetch()) jsonResponse(false, null, 'Unauthorized');

            $data = json_decode(file_get_contents('php://input'), true);

            $stmt = $db->prepare("
                UPDATE products SET
                    name = ?,
                    description = ?,
                    category = ?,
                    price = ?,
                    stock_quantity = ?,
                    status = ?,
                    featured = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $data['name'] ?? $_POST['name'] ?? '',
                $data['description'] ?? $_POST['description'] ?? '',
                $data['category'] ?? $_POST['category'] ?? '',
                $data['price'] ?? $_POST['price'] ?? 0,
                $data['stock_quantity'] ?? $_POST['stock_quantity'] ?? 0,
                $data['status'] ?? $_POST['status'] ?? 'active',
                $data['featured'] ?? $_POST['featured'] ?? false,
                $product_id
            ]);

            jsonResponse(true, null, 'Product updated');
            break;

        // ───── DELETE PRODUCT ─────────────────────────────────────────────
        case 'delete':
            requireLogin();
            $user = currentUser();
            $product_id = (int)($_POST['id'] ?? 0);

            $db = getDB();
            
            $productCheck = $db->prepare("
                SELECT p.id FROM products p
                LEFT JOIN vendor_profiles v ON p.vendor_id = v.id
                WHERE p.id = ? AND v.user_id = ?
            ");
            $productCheck->execute([$product_id, $user['id']]);
            if (!$productCheck->fetch()) jsonResponse(false, null, 'Unauthorized');

            $stmt = $db->prepare("DELETE FROM products WHERE id = ?");
            $stmt->execute([$product_id]);

            jsonResponse(true, null, 'Product deleted');
            break;

        default:
            jsonResponse(false, null, 'Invalid action');
    }

} catch (Exception $e) {
    error_log('API Error: ' . $e->getMessage());
    // FIXED: Don't expose internal error messages to clients
    jsonResponse(false, null, 'An error occurred. Please try again later.');
}
