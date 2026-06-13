<?php
// ── Admin Users Management ─────────────────────────────────────────────────
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/function.php';
startSession();

// Check admin access
$user = currentUser();
if (!$user) {
    header('Location: /auth.html?redirect=admin');
    exit;
}

$allowedRoles = ['admin', 'both', 'employer'];
if (!in_array($user['role'], $allowedRoles)) {
    die(json_encode(['success' => false, 'message' => 'Access denied.']));
}

$db = getDB();

// Handle actions
$action = $_POST['action'] ?? $_GET['action'] ?? '';
$message = '';

// Delete user
if ($action === 'delete' && isset($_POST['user_id'])) {
    $userId = (int)$_POST['user_id'];
    if ($userId === $user['id']) {
        $message = 'You cannot delete your own account.';
    } else {
        $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $message = 'User deleted successfully.';
    }
}

// Update user role
if ($action === 'update_role' && isset($_POST['user_id'], $_POST['new_role'])) {
    $userId = (int)$_POST['user_id'];
    $newRole = in_array($_POST['new_role'], ['buyer', 'seller', 'both', 'employer', 'admin'])
        ? $_POST['new_role'] : 'buyer';

    $stmt = $db->prepare('UPDATE users SET role = ? WHERE id = ?');
    $stmt->execute([$newRole, $userId]);
    $message = 'User role updated.';
}

// Search & Filter
$search = $_GET['search'] ?? '';
$roleFilter = $_GET['role'] ?? '';
$statusFilter = $_GET['status'] ?? '';

// Build query
$where = [];
$params = [];

if ($search) {
    $where[] = '(username LIKE ? OR email LIKE ? OR full_name LIKE ?)';
    $params[] = "%$search%";
    $params[] = "%$search%";
    $params[] = "%$search%";
}

if ($roleFilter) {
    $where[] = 'role = ?';
    $params[] = $roleFilter;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

// Get users with pagination
$page = (int)($_GET['page'] ?? 1);
$limit = 20;
$offset = ($page - 1) * $limit;

$countStmt = $db->prepare("SELECT COUNT(*) FROM users $whereClause");
$countStmt->execute($params);
$totalUsers = $countStmt->fetch()['total'] ?? 0;
$totalPages = ceil($totalUsers / $limit);

$stmt = $db->prepare("SELECT * FROM users $whereClause ORDER BY created_at DESC LIMIT $limit OFFSET $offset");
$stmt->execute($params);
$users = $stmt->fetchAll();

// Get user stats
$stmt = $db->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
$roleStats = $stmt->fetchAll();
$roleCounts = [];
foreach ($roleStats as $r) {
    $roleCounts[$r['role']] = $r['count'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Management - Admin</title>
    <link rel="stylesheet" href="/assets/css/main.css">
    <link rel="stylesheet" href="/assets/css/marketplace.css">
    <style>
        :root { --primary: #2c3e50; --secondary: #3498db; --success: #27ae60; --warning: #f39c12; --danger: #e74c3c; --light: #ecf0f1; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background: #f5f6fa; }

        .admin-wrapper { display: flex; min-height: 100vh; }
        .admin-sidebar { width: 260px; background: var(--primary); color: white; position: fixed; height: 100vh; overflow-y: auto; }
        .sidebar-header { padding: 20px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header h1 { font-size: 1.2rem; display: flex; align-items: center; gap: 10px; }
        .sidebar-nav { padding: 15px 0; }
        .nav-item { display: flex; align-items: center; padding: 12px 20px; color: rgba(255,255,255,0.8); text-decoration: none; transition: 0.2s; gap: 10px; }
        .nav-item:hover, .nav-item.active { background: rgba(255,255,255,0.1); color: white; }
        .nav-item.active { border-left: 3px solid var(--secondary); }

        .admin-main { flex: 1; margin-left: 260px; padding: 30px; }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; }
        .page-header h2 { color: var(--primary); }

        .alert { padding: 15px 20px; border-radius: 5px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .alert-error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }

        .filters { background: white; padding: 20px; border-radius: 10px; margin-bottom: 20px; display: flex; gap: 15px; flex-wrap: wrap; align-items: end; }
        .filter-group { display: flex; flex-direction: column; gap: 5px; }
        .filter-group label { font-size: 0.85rem; color: #666; }
        .filter-group input, .filter-group select { padding: 8px 12px; border: 1px solid #ddd; border-radius: 5px; font-size: 0.9rem; }
        .btn { padding: 8px 16px; border: none; border-radius: 5px; cursor: pointer; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-primary { background: var(--secondary); color: white; }
        .btn-primary:hover { background: #2980b9; }
        .btn-danger { background: var(--danger); color: white; }
        .btn-sm { padding: 5px 10px; font-size: 0.8rem; }

        .stats-row { display: flex; gap: 15px; margin-bottom: 20px; flex-wrap: wrap; }
        .stat-pill { background: white; padding: 8px 16px; border-radius: 20px; font-size: 0.85rem; }
        .stat-pill strong { color: var(--secondary); }

        .data-card { background: white; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); overflow: hidden; margin-bottom: 30px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 15px 20px; text-align: left; }
        th { background: #f8f9fa; font-weight: 600; color: #555; font-size: 0.85rem; text-transform: uppercase; }
        tr:not(:last-child) td { border-bottom: 1px solid #eee; }

        .role-badge { display: inline-block; padding: 4px 12px; border-radius: 20px; font-size: 0.75rem; font-weight: 500; }
        .role-badge.admin { background: #e74c3c; color: white; }
        .role-badge.employer { background: #8e44ad; color: white; }
        .role-badge.seller { background: #3498db; color: white; }
        .role-badge.buyer { background: #27ae60; color: white; }
        .role-badge.both { background: #f39c12; color: white; }

        .action-buttons { display: flex; gap: 8px; }

        .pagination { display: flex; justify-content: center; gap: 8px; margin-top: 20px; }
        .pagination a { padding: 8px 12px; background: white; border: 1px solid #ddd; border-radius: 5px; text-decoration: none; color: var(--secondary); }
        .pagination a.active { background: var(--secondary); color: white; border-color: var(--secondary); }

        .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 1000; align-items: center; justify-content: center; }
        .modal.active { display: flex; }
        .modal-content { background: white; padding: 30px; border-radius: 10px; max-width: 400px; width: 90%; }
        .modal-content h3 { margin-bottom: 20px; }
        .modal-actions { display: flex; gap: 10px; justify-content: flex-end; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="admin-wrapper">
        <aside class="admin-sidebar">
            <div class="sidebar-header">
                <h1>⚙️ Admin Panel</h1>
            </div>
            <nav class="sidebar-nav">
                <a href="/admin/" class="nav-item">📊 Dashboard</a>
                <a href="/admin/users.php" class="nav-item active">👥 Users</a>
                <a href="/admin/vendors.php" class="nav-item">🏪 Vendors</a>
                <a href="/admin/products.php" class="nav-item">📦 Products</a>
                <a href="/admin/orders.php" class="nav-item">📋 Orders</a>
                <a href="/admin/reviews.php" class="nav-item">⭐ Reviews</a>
                <a href="/admin/messages.php" class="nav-item">💬 Messages</a>
                <a href="/admin/settings.php" class="nav-item">⚙️ Settings</a>
                <a href="/index.html" class="nav-item">🌐 View Site</a>
                <a href="/includes/function.php?action=logout" class="nav-item">🚪 Logout</a>
            </nav>
        </aside>

        <main class="admin-main">
            <div class="page-header">
                <h2>User Management</h2>
                <a href="/admin/" class="btn btn-primary">← Back to Dashboard</a>
            </div>

            <?php if($message): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="stats-row">
                <div class="stat-pill">Total: <strong><?= $totalUsers ?></strong></div>
                <div class="stat-pill">Admins: <strong><?= $roleCounts['admin'] ?? 0 ?></strong></div>
                <div class="stat-pill">Employers: <strong><?= $roleCounts['employer'] ?? 0 ?></strong></div>
                <div class="stat-pill">Sellers: <strong><?= $roleCounts['seller'] ?? 0 ?></strong></div>
                <div class="stat-pill">Buyers: <strong><?= $roleCounts['buyer'] ?? 0 ?></strong></div>
                <div class="stat-pill">Both: <strong><?= $roleCounts['both'] ?? 0 ?></strong></div>
            </div>

            <div class="filters">
                <form method="GET" style="display: flex; gap: 15px; flex-wrap: wrap; align-items: end; width: 100%;">
                    <div class="filter-group">
                        <label>Search</label>
                        <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Username, email, name...">
                    </div>
                    <div class="filter-group">
                        <label>Role</label>
                        <select name="role">
                            <option value="">All Roles</option>
                            <option value="admin" <?= $roleFilter === 'admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="employer" <?= $roleFilter === 'employer' ? 'selected' : '' ?>>Employer</option>
                            <option value="seller" <?= $roleFilter === 'seller' ? 'selected' : '' ?>>Seller</option>
                            <option value="buyer" <?= $roleFilter === 'buyer' ? 'selected' : '' ?>>Buyer</option>
                            <option value="both" <?= $roleFilter === 'both' ? 'selected' : '' ?>>Both</option>
                        </select>
                    </div>
                    <div class="filter-group">
                        <button type="submit" class="btn btn-primary">Filter</button>
                    </div>
                </form>
            </div>

            <div class="data-card">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Username</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($users)): ?>
                            <tr><td colspan="7" style="text-align: center; color: #999; padding: 40px;">No users found</td></tr>
                        <?php else: foreach($users as $u): ?>
                        <tr>
                            <td><?= $u['id'] ?></td>
                            <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                            <td><?= htmlspecialchars($u['full_name'] ?? '-') ?></td>
                            <td><?= htmlspecialchars($u['email']) ?></td>
                            <td><span class="role-badge <?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                            <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <button class="btn btn-sm btn-primary" onclick="openRoleModal(<?= $u['id'] ?>, '<?= $u['role'] ?>')">Change Role</button>
                                    <button class="btn btn-sm btn-danger" onclick="confirmDelete(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username']) ?>')">Delete</button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if($totalPages > 1): ?>
            <div class="pagination">
                <?php for($i = 1; $i <= $totalPages; $i++): ?>
                    <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>&role=<?= urlencode($roleFilter) ?>" class="<?= $page === $i ? 'active' : '' ?>"><?= $i ?></a>
                <?php endfor; ?>
            </div>
            <?php endif; ?>
        </main>
    </div>

    <!-- Role Change Modal -->
    <div id="roleModal" class="modal">
        <div class="modal-content">
            <h3>Change User Role</h3>
            <form method="POST" id="roleForm">
                <input type="hidden" name="action" value="update_role">
                <input type="hidden" name="user_id" id="modalUserId">
                <div class="filter-group">
                    <label>New Role</label>
                    <select name="new_role" id="modalRoleSelect" style="width: 100%;">
                        <option value="buyer">Buyer</option>
                        <option value="seller">Seller</option>
                        <option value="both">Both</option>
                        <option value="employer">Employer</option>
                        <option value="admin">Admin</option>
                    </select>
                </div>
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-primary">Update Role</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="modal">
        <div class="modal-content">
            <h3>Delete User</h3>
            <p>Are you sure you want to delete user <strong id="deleteUsername"></strong>?</p>
            <p style="color: #e74c3c; margin-top: 10px;">This action cannot be undone.</p>
            <form method="POST" id="deleteForm">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="user_id" id="deleteUserId">
                <div class="modal-actions">
                    <button type="button" class="btn" onclick="closeModal()">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete User</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openRoleModal(userId, currentRole) {
            document.getElementById('modalUserId').value = userId;
            document.getElementById('modalRoleSelect').value = currentRole;
            document.getElementById('roleModal').classList.add('active');
        }

        function confirmDelete(userId, username) {
            document.getElementById('deleteUserId').value = userId;
            document.getElementById('deleteUsername').textContent = username;
            document.getElementById('deleteModal').classList.add('active');
        }

        function closeModal() {
            document.querySelectorAll('.modal').forEach(m => m.classList.remove('active'));
        }

        document.querySelectorAll('.modal').forEach(modal => {
            modal.addEventListener('click', function(e) {
                if (e.target === this) closeModal();
            });
        });
    </script>
</body>
</html>