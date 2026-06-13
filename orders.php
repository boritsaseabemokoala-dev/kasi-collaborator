<?php
// ═══════════════════════════════════════════════════════════════════════════
// ORDERS API
// ═══════════════════════════════════════════════════════════════════════════

require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';

header('Content-Type: application/json');
$action = $_GET['action'] ?? $_POST['action'] ?? '';

try {
    switch ($action) {

        // ───── GET CART ───────────────────────────────────────────────────
        case 'cart':
            requireLogin();
            $user = currentUser();
            
            $db = getDB();
            $stmt = $db->prepare("
                SELECT 
                    ci.id, ci.quantity,
                    p.id as product_id, p.name, p.price, p.thumbnail,
                    v.store_name, v.id as vendor_id,
                    pv.name as variant_name, pv.price as variant_price
                FROM cart_items ci
                LEFT JOIN products p ON ci.product_id = p.id
                LEFT JOIN vendor_profiles v ON p.vendor_id = v.id
                LEFT JOIN product_variants pv ON ci.variant_id = pv.id
                WHERE ci.user_id = ?
                ORDER BY ci.added_at DESC
            ");
            $stmt->execute([$user['id']]);
            $items = $stmt->fetchAll();

            // Group by vendor
            $cart = [];
            foreach ($items as $item) {
                $vendor_id = $item['vendor_id'];
                if (!isset($cart[$vendor_id])) {
                    $cart[$vendor_id] = [
                        'vendor_id' => $vendor_id,
                        'store_name' => $item['store_name'],
                        'items' => [],
                        'subtotal' => 0
                    ];
                }
                $price = $item['variant_price'] ?? $item['price'];
                $item['subtotal'] = $price * $item['quantity'];
                $cart[$vendor_id]['items'][] = $item;
                $cart[$vendor_id]['subtotal'] += $item['subtotal'];
            }

            jsonResponse(true, array_values($cart));
            break;

        // ───── ADD TO CART ────────────────────────────────────────────────
        case 'add_to_cart':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            $product_id = (int)($data['product_id'] ?? 0);
            $quantity = max(1, (int)($data['quantity'] ?? 1));
            $variant_id = (int)($data['variant_id'] ?? 0) ?: null;

            if (!$product_id) jsonResponse(false, null, 'Product ID required');

            $db = getDB();
            
            // Check product exists
            $productStmt = $db->prepare("SELECT id, stock_quantity FROM products WHERE id = ?");
            $productStmt->execute([$product_id]);
            $product = $productStmt->fetch();
            
            if (!$product) jsonResponse(false, null, 'Product not found');
            if ($product['stock_quantity'] < $quantity) jsonResponse(false, null, 'Insufficient stock');

            // Add or update cart
            $stmt = $db->prepare("
                INSERT INTO cart_items (user_id, product_id, variant_id, quantity)
                VALUES (?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE quantity = quantity + ?
            ");
            $stmt->execute([$user['id'], $product_id, $variant_id, $quantity, $quantity]);

            jsonResponse(true, null, 'Added to cart');
            break;

        // ───── REMOVE FROM CART ───────────────────────────────────────────
        case 'remove_from_cart':
            requireLogin();
            $user = currentUser();
            $cart_item_id = (int)($_POST['id'] ?? 0);

            if (!$cart_item_id) jsonResponse(false, null, 'Cart item ID required');

            $db = getDB();
            $stmt = $db->prepare("DELETE FROM cart_items WHERE id = ? AND user_id = ?");
            $stmt->execute([$cart_item_id, $user['id']]);

            jsonResponse(true, null, 'Removed from cart');
            break;

        // ───── UPDATE CART QUANTITY ───────────────────────────────────────
        case 'update_cart':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            $cart_item_id = (int)($data['id'] ?? 0);
            $quantity = max(1, (int)($data['quantity'] ?? 1));

            if (!$cart_item_id) jsonResponse(false, null, 'Cart item ID required');

            $db = getDB();
            $stmt = $db->prepare("UPDATE cart_items SET quantity = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$quantity, $cart_item_id, $user['id']]);

            jsonResponse(true, null, 'Cart updated');
            break;

        // ───── CHECKOUT ───────────────────────────────────────────────────
        case 'checkout':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);

            $db = getDB();
            
            // Get cart items
            $stmt = $db->prepare("
                SELECT 
                    ci.product_id, ci.variant_id, ci.quantity,
                    p.price, p.vendor_id,
                    pv.price as variant_price
                FROM cart_items ci
                LEFT JOIN products p ON ci.product_id = p.id
                LEFT JOIN product_variants pv ON ci.variant_id = pv.id
                WHERE ci.user_id = ?
            ");
            $stmt->execute([$user['id']]);
            $cartItems = $stmt->fetchAll();

            if (empty($cartItems)) jsonResponse(false, null, 'Cart is empty');

            // Group by vendor
            $orders_to_create = [];
            foreach ($cartItems as $item) {
                $vendor_id = $item['vendor_id'];
                $price = $item['variant_price'] ?? $item['price'];
                $itemTotal = $price * $item['quantity'];

                if (!isset($orders_to_create[$vendor_id])) {
                    $orders_to_create[$vendor_id] = [
                        'items' => [],
                        'subtotal' => 0
                    ];
                }
                
                $orders_to_create[$vendor_id]['items'][] = [
                    'product_id' => $item['product_id'],
                    'variant_id' => $item['variant_id'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $price,
                    'total' => $itemTotal
                ];
                $orders_to_create[$vendor_id]['subtotal'] += $itemTotal;
            }

            // Create orders for each vendor
            $created_orders = [];
            $db->beginTransaction();

            try {
                foreach ($orders_to_create as $vendor_id => $order_data) {
                    $order_number = generateOrderNumber();
                    $subtotal = $order_data['subtotal'];
                    $tax = $subtotal * 0.1; // 10% tax
                    $shipping = 5; // Fixed shipping
                    $total = $subtotal + $tax + $shipping;

                    // Create order
                    $orderStmt = $db->prepare("
                        INSERT INTO orders 
                        (order_number, buyer_id, vendor_id, subtotal, tax, shipping_cost, total,
                         shipping_address, shipping_city, shipping_country, shipping_zip)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");

                    $orderStmt->execute([
                        $order_number,
                        $user['id'],
                        $vendor_id,
                        $subtotal,
                        $tax,
                        $shipping,
                        $total,
                        $data['address'] ?? '',
                        $data['city'] ?? '',
                        $data['country'] ?? '',
                        $data['zip'] ?? ''
                    ]);

                    $order_id = $db->lastInsertId();

                    // Create order items
                    $itemStmt = $db->prepare("
                        INSERT INTO order_items 
                        (order_id, product_id, variant_id, quantity, unit_price, total)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    foreach ($order_data['items'] as $item) {
                        $itemStmt->execute([
                            $order_id,
                            $item['product_id'],
                            $item['variant_id'],
                            $item['quantity'],
                            $item['unit_price'],
                            $item['total']
                        ]);

                        // Update product stock
                        $updateStock = $db->prepare("
                            UPDATE products 
                            SET stock_quantity = stock_quantity - ?, total_sold = total_sold + ?
                            WHERE id = ?
                        ");
                        $updateStock->execute([$item['quantity'], $item['quantity'], $item['product_id']]);
                    }

                    $created_orders[] = [
                        'order_id' => $order_id,
                        'order_number' => $order_number,
                        'vendor_id' => $vendor_id,
                        'total' => $total
                    ];
                }

                // Clear cart
                $clearStmt = $db->prepare("DELETE FROM cart_items WHERE user_id = ?");
                $clearStmt->execute([$user['id']]);

                $db->commit();
                jsonResponse(true, $created_orders, 'Orders created. Proceed to payment.');

            } catch (Exception $e) {
                $db->rollBack();
                throw $e;
            }
            break;

        // ───── GET BUYER ORDERS ───────────────────────────────────────────
        case 'my_orders':
            requireLogin();
            $user = currentUser();
            
            $db = getDB();
            $page = max(1, (int)($_GET['page'] ?? 1));
            $limit = (int)($_GET['limit'] ?? 10);
            $offset = ($page - 1) * $limit;

            $countStmt = $db->prepare("SELECT COUNT(*) FROM orders WHERE buyer_id = ?");
            $countStmt->execute([$user['id']]);
            $total = $countStmt->fetchColumn();

            $stmt = $db->prepare("
                SELECT 
                    o.id, o.order_number, o.status, o.payment_status,
                    o.total, o.created_at,
                    v.store_name
                FROM orders o
                LEFT JOIN vendor_profiles v ON o.vendor_id = v.id
                WHERE o.buyer_id = ?
                ORDER BY o.created_at DESC
                LIMIT ? OFFSET ?
            ");
            $stmt->execute([$user['id'], $limit, $offset]);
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

        // ───── GET ORDER DETAILS ──────────────────────────────────────────
        case 'order_details':
            requireLogin();
            $user = currentUser();
            $order_id = (int)($_GET['id'] ?? 0);

            if (!$order_id) jsonResponse(false, null, 'Order ID required');

            $db = getDB();
            
            // Verify access
            $accessStmt = $db->prepare("
                SELECT id FROM orders 
                WHERE id = ? AND (buyer_id = ? OR vendor_id IN (
                    SELECT id FROM vendor_profiles WHERE user_id = ?
                ))
            ");
            $accessStmt->execute([$order_id, $user['id'], $user['id']]);
            if (!$accessStmt->fetch()) jsonResponse(false, null, 'Unauthorized');

            // Get order details
            $stmt = $db->prepare("
                SELECT o.*, v.store_name FROM orders o
                LEFT JOIN vendor_profiles v ON o.vendor_id = v.id
                WHERE o.id = ?
            ");
            $stmt->execute([$order_id]);
            $order = $stmt->fetch();

            // Get order items
            $itemsStmt = $db->prepare("
                SELECT oi.*, p.name, p.thumbnail FROM order_items oi
                LEFT JOIN products p ON oi.product_id = p.id
                WHERE oi.order_id = ?
            ");
            $itemsStmt->execute([$order_id]);
            $order['items'] = $itemsStmt->fetchAll();

            jsonResponse(true, $order);
            break;

        // ───── UPDATE ORDER STATUS ────────────────────────────────────────
        case 'update_status':
            requireLogin();
            $user = currentUser();
            
            $data = json_decode(file_get_contents('php://input'), true);
            $order_id = (int)($data['id'] ?? 0);
            $status = $data['status'] ?? '';

            if (!$order_id || !$status) jsonResponse(false, null, 'Order ID and status required');

            $db = getDB();
            
            // Verify vendor owns order
            $orderStmt = $db->prepare("
                SELECT o.id FROM orders o
                LEFT JOIN vendor_profiles v ON o.vendor_id = v.id
                WHERE o.id = ? AND v.user_id = ?
            ");
            $orderStmt->execute([$order_id, $user['id']]);
            if (!$orderStmt->fetch()) jsonResponse(false, null, 'Unauthorized');

            $stmt = $db->prepare("UPDATE orders SET status = ? WHERE id = ?");
            $stmt->execute([$status, $order_id]);

            jsonResponse(true, null, 'Order status updated');
            break;

        default:
            jsonResponse(false, null, 'Invalid action');
    }

} catch (Exception $e) {
    error_log('Orders API Error: ' . $e->getMessage());
    // FIXED: Don't expose internal error messages to clients
    jsonResponse(false, null, 'An error occurred. Please try again later.');
}
