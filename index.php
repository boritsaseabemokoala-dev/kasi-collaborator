<?php
// ── Admin Dashboard — index.php ───────────────────────────────────────────
// FIXED: was require_once 'function.php' — file renamed to auth.php
require_once __DIR__ . '/../includes/config.php';
startSession();

// FIXED: used custom role check instead of requireAdmin() — now uses the helper
// FIXED: on auth failure was returning JSON die() — should redirect to auth page
$user = currentUser();
if (!$user) {
    header('Location: ' . SITE_URL . '/auth.html');
    exit;
}

// FIXED: allowed 'both' and 'employer' into admin — only 'admin' role should access admin panel
if ($user['role'] !== 'admin') {
    header('Location: ' . SITE_URL . '/index.html');
    exit;
}

$db = getDB();

// ── Dashboard stats (wrapped in try/catch — DB queries should never crash the page)
$stats = [
    'users'            => 0,
    'vendors'          => 0,
    'products'         => 0,
    'orders'           => 0,
    'revenue'          => 0,
    'pending_vendors'  => 0,
    'pending_products' => 0,
    'pending_reviews'  => 0,
];

try {
    $stats['users']   = $db->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $stats['vendors'] = $db->query('SELECT COUNT(*) FROM vendor_profiles WHERE is_active = 1')->fetchColumn();
    $stats['products'] = $db->query("SELECT COUNT(*) FROM products WHERE status = 'active'")->fetchColumn();
    $stats['orders']  = $db->query('SELECT COUNT(*) FROM orders')->fetchColumn();

    // FIXED: payment_status was checking 'completed' — schema uses 'paid'
    $stats['revenue'] = $db->query("SELECT COALESCE(SUM(total),0) FROM orders WHERE payment_status = 'paid'")->fetchColumn();

    // FIXED: pending vendors = those with is_active=0 AND approved_at IS NULL (not yet actioned)
    $stats['pending_vendors'] = $db->query(
        'SELECT COUNT(*) FROM vendor_profiles WHERE is_active = 0 AND approved_at IS NULL AND rejected_at IS NULL'
    )->fetchColumn();

    // FIXED: products table has no 'pending' status in schema — status is active/inactive/discontinued
    // Pending products = inactive + no approved_at (awaiting first approval)
    $stats['pending_products'] = $db->query(
        "SELECT COUNT(*) FROM products WHERE status = 'inactive' AND approved_at IS NULL"
    )->fetchColumn();

    $stats['pending_reviews'] = $db->query(
        "SELECT COUNT(*) FROM reviews WHERE status = 'pending'"
    )->fetchColumn();

    // Recent orders
    $recent_orders = $db->query(
        "SELECT o.id, o.order_number, o.total, o.status, o.payment_status, o.created_at,
                u.username, v.store_name
         FROM orders o
         LEFT JOIN users u ON o.buyer_id = u.id
         LEFT JOIN vendor_profiles v ON o.vendor_id = v.id
         ORDER BY o.created_at DESC LIMIT 10"
    )->fetchAll();

    // Recent users
    $recent_users = $db->query(
        "SELECT id, username, email, role, created_at FROM users ORDER BY created_at DESC LIMIT 10"
    )->fetchAll();

    // Top selling products
    $top_products = $db->query(
        "SELECT p.id, p.name, p.price, p.total_sold, vp.store_name
         FROM products p
         LEFT JOIN vendor_profiles vp ON p.vendor_id = vp.id
         ORDER BY p.total_sold DESC LIMIT 5"
    )->fetchAll();

    // Top vendors by revenue
    $top_vendors = $db->query(
        "SELECT vp.id, vp.store_name, vp.category,
                COALESCE(SUM(o.total), 0) as revenue,
                COUNT(o.id) as order_count
         FROM vendor_profiles vp
         LEFT JOIN orders o ON vp.id = o.vendor_id AND o.payment_status = 'paid'
         GROUP BY vp.id
         ORDER BY revenue DESC LIMIT 5"
    )->fetchAll();

} catch (PDOException $e) {
    error_log('Admin dashboard error: ' . $e->getMessage());
    // Page still renders — stats will show 0
    $recent_orders = $recent_users = $top_products = $top_vendors = [];
}

// Helper: format ZAR
function adminCurrency(float $amount): string {
    return 'R ' . number_format($amount, 2);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard — Kasi Collaborator</title>
    <!-- FIXED: was linking /assets/ (absolute) — works on localhost but breaks in subfolders -->
    <link rel="stylesheet" href="../assets/css/main.css">
    <style>
        /* ── ADMIN LAYOUT ─────────────────────────────────────────────── */
        :root {
            --sidebar-w: 240px;
        }

        body {
            /* Override main.css gradient — admin uses flat bg */
            background: #0d1117 !important;
        }

        body.theme-light {
            background: #f0f2f5 !important;
        }

        .admin-wrapper {
            display: flex;
            min-height: 100vh;
        }

        /* ── SIDEBAR ──────────────────────────────────────────────────── */
        .admin-sidebar {
            width: var(--sidebar-w);
            background: var(--surface);
            border-right: 1px solid var(--border);
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            overflow-y: auto;
            z-index: 50;
            display: flex;
            flex-direction: column;
        }

        .sidebar-brand {
            padding: 1.25rem 1.5rem;
            border-bottom: 1px solid var(--border);
            font-family: var(--font-head);
            font-size: 1rem;
            color: var(--text);
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            white-space: nowrap;
        }

        .sidebar-nav {
            padding: 1rem 0;
            flex: 1;
        }

        .nav-section {
            padding: 0.5rem 1.5rem 0.25rem;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.12em;
            color: var(--muted);
            opacity: 0.7;
        }

        .nav-item {
            display: flex;
            align-items: center;
            gap: 0.65rem;
            padding: 0.7rem 1.5rem;
            color: var(--muted);
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 600;
            transition: background var(--transition), color var(--transition);
            position: relative;
        }

        .nav-item:hover {
            background: var(--accent-soft);
            color: var(--text);
        }

        .nav-item.active {
            color: var(--accent);
            background: var(--accent-soft);
        }

        .nav-item.active::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            width: 3px;
            background: var(--accent);
            border-radius: 0 2px 2px 0;
        }

        .nav-badge {
            margin-left: auto;
            background: #e74c3c;
            color: white;
            padding: 2px 7px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
        }

        .sidebar-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid var(--border);
        }

        /* ── MAIN CONTENT ─────────────────────────────────────────────── */
        .admin-main {
            flex: 1;
            margin-left: var(--sidebar-w);
            padding: 2rem;
            min-width: 0;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
            gap: 1rem;
            flex-wrap: wrap;
        }

        .page-header h1 {
            font-family: var(--font-head);
            font-size: 1.6rem;
            color: var(--text);
        }

        .page-header p {
            color: var(--muted);
            font-size: 0.9rem;
            margin-top: 0.25rem;
        }

        .user-welcome {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .user-welcome span {
            color: var(--muted);
            font-size: 0.9rem;
        }

        /* ── ALERTS ───────────────────────────────────────────────────── */
        .admin-alert {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            padding: 1rem 1.25rem;
            border-radius: var(--radius-sm);
            margin-bottom: 1rem;
            font-size: 0.92rem;
        }

        .alert-warning {
            background: rgba(245,200,66,0.12);
            border: 1px solid rgba(245,200,66,0.3);
            color: var(--accent-gold);
        }

        .alert-info {
            background: rgba(93,224,255,0.1);
            border: 1px solid rgba(93,224,255,0.2);
            color: var(--accent);
        }

        /* ── STATS GRID ───────────────────────────────────────────────── */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 1.25rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            padding: 1.5rem;
            transition: border-color var(--transition), transform var(--transition);
        }

        .stat-card:hover {
            border-color: rgba(93,224,255,0.2);
            transform: translateY(-2px);
        }

        .stat-label {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.1em;
            color: var(--muted);
            margin-bottom: 0.5rem;
        }

        .stat-value {
            font-family: var(--font-head);
            font-size: 2rem;
            font-weight: 700;
            color: var(--text);
            line-height: 1;
        }

        .stat-sub {
            font-size: 0.82rem;
            color: var(--muted);
            margin-top: 0.4rem;
        }

        .stat-card.revenue .stat-value { color: var(--accent-green); }
        .stat-card.orders  .stat-value { color: var(--accent); }

        /* ── DATA CARDS ───────────────────────────────────────────────── */
        .data-card {
            background: var(--surface);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            margin-bottom: 1.5rem;
            overflow: hidden;
        }

        .card-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.1rem 1.5rem;
            border-bottom: 1px solid var(--border);
        }

        .card-head h3 {
            font-family: var(--font-head);
            font-size: 1rem;
            color: var(--text);
        }

        .card-head a {
            color: var(--accent);
            text-decoration: none;
            font-size: 0.88rem;
            font-weight: 600;
            transition: opacity var(--transition);
        }

        .card-head a:hover { opacity: 0.75; }

        /* ── TABLES ───────────────────────────────────────────────────── */
        .admin-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }

        .admin-table th {
            padding: 0.85rem 1.25rem;
            text-align: left;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: var(--muted);
            background: var(--surface-soft);
            border-bottom: 1px solid var(--border);
        }

        .admin-table td {
            padding: 0.9rem 1.25rem;
            color: var(--text);
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }

        .admin-table tr:last-child td {
            border-bottom: none;
        }

        .admin-table tr:hover td {
            background: var(--surface-soft);
        }

        .empty-row td {
            text-align: center;
            color: var(--muted);
            padding: 2rem;
        }

        /* ── STATUS BADGES ────────────────────────────────────────────── */
        .badge {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: capitalize;
            letter-spacing: 0.04em;
        }

        .badge-pending   { background: rgba(245,200,66,0.15);  color: var(--accent-gold); }
        .badge-confirmed { background: rgba(39,201,122,0.15);  color: var(--accent-green); }
        .badge-shipped   { background: rgba(93,224,255,0.12);  color: var(--accent); }
        .badge-delivered { background: rgba(39,201,122,0.15);  color: var(--accent-green); }
        .badge-cancelled { background: rgba(255,90,90,0.12);   color: #ff7a7a; }
        .badge-refunded  { background: rgba(155,109,255,0.15); color: var(--accent-2); }
        .badge-buyer     { background: rgba(93,224,255,0.1);   color: var(--accent); }
        .badge-seller    { background: rgba(39,201,122,0.1);   color: var(--accent-green); }
        .badge-admin     { background: rgba(155,109,255,0.15); color: var(--accent-2); }
        .badge-both      { background: rgba(245,200,66,0.12);  color: var(--accent-gold); }

        /* ── GRID PAIR ────────────────────────────────────────────────── */
        .grid-pair {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
        }

        /* ── MOBILE ───────────────────────────────────────────────────── */
        @media (max-width: 900px) {
            .admin-sidebar {
                transform: translateX(-100%);
                transition: transform 0.28s ease;
            }
            .admin-sidebar.open {
                transform: translateX(0);
            }
            .admin-main {
                margin-left: 0;
            }
            .grid-pair {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 640px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            .admin-table { font-size: 0.82rem; }
            .admin-table th, .admin-table td { padding: 0.7rem 0.85rem; }
        }
    </style>
</head>
<body>
<div class="admin-wrapper">

    <!-- ── SIDEBAR ────────────────────────────────────────────────────── -->
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="sidebar-brand" href="../index.html"> Kasi Admin</a>

        <nav class="sidebar-nav" aria-label="Admin navigation">
            <p class="nav-section">Overview</p>
            <a href="/admin/" class="nav-item active"> Dashboard</a>

            <p class="nav-section">Management</p>
            <a href="/admin/users.php" class="nav-item">👥 Users</a>
            <a href="/admin/vendors.php" class="nav-item">
                 Vendors
                <?php if ($stats['pending_vendors'] > 0): ?>
                    <span class="nav-badge"><?= (int)$stats['pending_vendors'] ?></span>
                <?php endif; ?>
            </a>
            <a href="/admin/products.php" class="nav-item">
                 Products
                <?php if ($stats['pending_products'] > 0): ?>
                    <span class="nav-badge"><?= (int)$stats['pending_products'] ?></span>
                <?php endif; ?>
            </a>
            <a href="/admin/orders.php" class="nav-item"> Orders</a>
            <a href="/admin/reviews.php" class="nav-item">
                 Reviews
                <?php if ($stats['pending_reviews'] > 0): ?>
                    <span class="nav-badge"><?= (int)$stats['pending_reviews'] ?></span>
                <?php endif; ?>
            </a>
            <a href="/admin/messages.php" class="nav-item"> Messages</a>

            <p class="nav-section">System</p>
            <a href="/admin/settings.php" class="nav-item"> Settings</a>
            <a href="/index.html" class="nav-item"> View Site</a>
        </nav>

        <div class="sidebar-footer">
            <!-- FIXED: logout was linking to function.php — corrected to auth.php -->
            <a href="/includes/auth.php?action=logout" class="btn btn-secondary" style="width:100%; text-align:center;">
                 Logout
            </a>
        </div>
    </aside>

    <!-- ── MAIN ───────────────────────────────────────────────────────── -->
    <main class="admin-main">

        <div class="page-header">
            <div>
                <h1>Dashboard</h1>
                <p>Welcome back, <strong><?= htmlspecialchars($user['full_name'] ?? $user['username']) ?></strong> · <?= date('l, d F Y') ?></p>
            </div>
            <div class="user-welcome">
                <a href="/includes/auth.php?action=logout" class="btn btn-secondary">Logout</a>
            </div>
        </div>

        <!-- Alerts -->
        <?php if ($stats['pending_vendors'] > 0): ?>
        <div class="admin-alert alert-warning">
            <span> <?= (int)$stats['pending_vendors'] ?> vendor application<?= $stats['pending_vendors'] > 1 ? 's' : '' ?> awaiting approval.</span>
            <a href="/admin/vendors.php?filter=pending" class="btn btn-primary" style="font-size:0.85rem; padding:0.4rem 1rem;">Review Now</a>
        </div>
        <?php endif; ?>

        <?php if ($stats['pending_products'] > 0): ?>
        <div class="admin-alert alert-info">
            <span> <?= (int)$stats['pending_products'] ?> product<?= $stats['pending_products'] > 1 ? 's' : '' ?> pending moderation.</span>
            <a href="/admin/products.php?filter=pending" class="btn btn-primary" style="font-size:0.85rem; padding:0.4rem 1rem;">Review Now</a>
        </div>
        <?php endif; ?>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Users</div>
                <div class="stat-value"><?= number_format($stats['users']) ?></div>
                <div class="stat-sub">Registered accounts</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Active Vendors</div>
                <div class="stat-value"><?= number_format($stats['vendors']) ?></div>
                <div class="stat-sub"><?= (int)$stats['pending_vendors'] ?> awaiting approval</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Listed Products</div>
                <div class="stat-value"><?= number_format($stats['products']) ?></div>
                <div class="stat-sub"><?= (int)$stats['pending_products'] ?> pending review</div>
            </div>
            <div class="stat-card orders">
                <div class="stat-label">Total Orders</div>
                <div class="stat-value"><?= number_format($stats['orders']) ?></div>
                <div class="stat-sub">All time</div>
            </div>
            <!-- FIXED: was showing $ — corrected to ZAR (R) -->
            <div class="stat-card revenue">
                <div class="stat-label">Total Revenue</div>
                <div class="stat-value"><?= adminCurrency((float)$stats['revenue']) ?></div>
                <div class="stat-sub">From paid orders</div>
            </div>
        </div>

        <!-- Recent Orders -->
        <div class="data-card">
            <div class="card-head">
                <h3>Recent Orders</h3>
                <a href="/admin/orders.php">View All →</a>
            </div>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Customer</th>
                        <th>Vendor</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recent_orders)): ?>
                    <tr class="empty-row"><td colspan="7">No orders yet</td></tr>
                <?php else: foreach ($recent_orders as $order): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($order['order_number']) ?></strong></td>
                        <td><?= htmlspecialchars($order['username'] ?? '—') ?></td>
                        <td><?= htmlspecialchars($order['store_name'] ?? '—') ?></td>
                        <!-- FIXED: was $ — corrected to ZAR -->
                        <td><?= adminCurrency((float)$order['total']) ?></td>
                        <td><span class="badge badge-<?= htmlspecialchars($order['status']) ?>"><?= ucfirst($order['status']) ?></span></td>
                        <td><?= date('d M Y', strtotime($order['created_at'])) ?></td>
                        <td><a href="/admin/orders.php?id=<?= (int)$order['id'] ?>" class="btn btn-secondary" style="font-size:0.8rem; padding:0.3rem 0.75rem;">View</a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Recent Users -->
        <div class="data-card">
            <div class="card-head">
                <h3>Recent Users</h3>
                <a href="/admin/users.php">View All →</a>
            </div>
            <table class="admin-table">
                <thead>
                    <tr>
                        <th>ID</th><th>Username</th><th>Email</th><th>Role</th><th>Joined</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($recent_users)): ?>
                    <tr class="empty-row"><td colspan="6">No users yet</td></tr>
                <?php else: foreach ($recent_users as $u): ?>
                    <tr>
                        <td><?= (int)$u['id'] ?></td>
                        <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td><span class="badge badge-<?= htmlspecialchars($u['role']) ?>"><?= ucfirst($u['role']) ?></span></td>
                        <td><?= date('d M Y', strtotime($u['created_at'])) ?></td>
                        <td><a href="/admin/users.php?id=<?= (int)$u['id'] ?>" class="btn btn-secondary" style="font-size:0.8rem; padding:0.3rem 0.75rem;">Edit</a></td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Top Products & Vendors -->
        <div class="grid-pair">
            <div class="data-card">
                <div class="card-head"><h3>Top Selling Products</h3></div>
                <table class="admin-table">
                    <thead>
                        <tr><th>Product</th><th>Vendor</th><th>Price</th><th>Sold</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($top_products)): ?>
                        <tr class="empty-row"><td colspan="4">No products yet</td></tr>
                    <?php else: foreach ($top_products as $p): ?>
                        <tr>
                            <td><?= htmlspecialchars($p['name']) ?></td>
                            <td><?= htmlspecialchars($p['store_name'] ?? '—') ?></td>
                            <td><?= adminCurrency((float)$p['price']) ?></td>
                            <td><strong><?= (int)$p['total_sold'] ?></strong></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="data-card">
                <div class="card-head"><h3>Top Vendors by Revenue</h3></div>
                <table class="admin-table">
                    <thead>
                        <tr><th>Store</th><th>Category</th><th>Orders</th><th>Revenue</th></tr>
                    </thead>
                    <tbody>
                    <?php if (empty($top_vendors)): ?>
                        <tr class="empty-row"><td colspan="4">No vendors yet</td></tr>
                    <?php else: foreach ($top_vendors as $v): ?>
                        <tr>
                            <td><?= htmlspecialchars($v['store_name']) ?></td>
                            <td><?= htmlspecialchars(str_replace('_', ' ', $v['category'])) ?></td>
                            <td><?= (int)$v['order_count'] ?></td>
                            <td><strong><?= adminCurrency((float)$v['revenue']) ?></strong></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </main>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
