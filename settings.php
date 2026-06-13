<?php
// ── Admin Settings ────────────────────────────────────────────────────────────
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
$message = '';

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_settings') {
    // Site settings
    if (isset($_POST['site_name'])) {
        $stmt = $db->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
        $stmt->execute([$_POST['site_name'], 'site_name']);
    }
    if (isset($_POST['site_email'])) {
        $stmt = $db->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
        $stmt->execute([$_POST['site_email'], 'site_email']);
    }
    if (isset($_POST['commission_rate'])) {
        $stmt = $db->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
        $stmt->execute([$_POST['commission_rate'], 'commission_rate']);
    }
    if (isset($_POST['maintenance_mode'])) {
        $stmt = $db->prepare('UPDATE settings SET value = ? WHERE key_name = ?');
        $stmt->execute([$_POST['maintenance_mode'], 'maintenance_mode']);
    }
    $message = 'Settings updated successfully.';
}

// Get current settings
$stmt = $db->query("SELECT key_name, value FROM settings");
$settingsRows = $stmt->fetchAll();
$settings = [];
foreach ($settingsRows as $row) {
    $settings[$row['key_name']] = $row['value'];
}

// Default settings if not in DB
$defaultSettings = [
    'site_name' => 'Kasi Collaborator',
    'site_email' => 'admin@kasicollaborator.com',
    'commission_rate' => '5',
    'maintenance_mode' => '0',
    'allow_vendor_registration' => '1',
    'require_vendor_approval' => '1',
    'default_currency' => 'USD',
    'shipping_cost' => '5.00'
];

foreach ($defaultSettings as $key => $value) {
    if (!isset($settings[$key])) {
        $settings[$key] = $value;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings - Admin</title>
    <link rel="stylesheet" href="/assets/css/main.css">
    <link rel="stylesheet" href="/assets/css/marketplace.css">
    <style>
        :root { --primary: #2c3e50; --secondary: #3498db; --success: #27ae60; --warning: #f39c12; --danger: #e74c3c; }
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

        .settings-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); gap: 30px; }
        .settings-card { background: white; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); padding: 30px; }
        .settings-card h3 { margin-bottom: 20px; padding-bottom: 15px; border-bottom: 1px solid #eee; color: var(--primary); }

        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; color: #555; }
        .form-group input, .form-group select, .form-group textarea { width: 100%; padding: 10px 15px; border: 1px solid #ddd; border-radius: 5px; font-size: 0.95rem; }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus { outline: none; border-color: var(--secondary); }
        .form-group textarea { min-height: 100px; resize: vertical; }
        .form-group .hint { font-size: 0.85rem; color: #999; margin-top: 5px; }

        .toggle-group { display: flex; align-items: center; gap: 15px; }
        .toggle { position: relative; width: 50px; height: 26px; }
        .toggle input { opacity: 0; width: 0; height: 0; }
        .toggle-slider { position: absolute; cursor: pointer; top: 0; left: 0; right: 0; bottom: 0; background: #ccc; border-radius: 26px; transition: 0.3s; }
        .toggle-slider:before { position: absolute; content: ""; height: 20px; width: 20px; left: 3px; bottom: 3px; background: white; border-radius: 50%; transition: 0.3s; }
        .toggle input:checked + .toggle-slider { background: var(--success); }
        .toggle input:checked + .toggle-slider:before { transform: translateX(24px); }

        .btn { padding: 12px 24px; border: none; border-radius: 5px; cursor: pointer; font-size: 1rem; }
        .btn-primary { background: var(--secondary); color: white; }
        .btn-primary:hover { background: #2980b9; }

        .info-box { background: #e8f4f8; border: 1px solid #bee5eb; border-radius: 5px; padding: 15px; margin-bottom: 20px; }
        .info-box h4 { color: #0c5460; margin-bottom: 10px; }
        .info-box p { color: #0c5460; font-size: 0.9rem; }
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
                <a href="/admin/users.php" class="nav-item">👥 Users</a>
                <a href="/admin/vendors.php" class="nav-item">🏪 Vendors</a>
                <a href="/admin/products.php" class="nav-item">📦 Products</a>
                <a href="/admin/orders.php" class="nav-item">📋 Orders</a>
                <a href="/admin/reviews.php" class="nav-item">⭐ Reviews</a>
                <a href="/admin/messages.php" class="nav-item">💬 Messages</a>
                <a href="/admin/settings.php" class="nav-item active">⚙️ Settings</a>
                <a href="/index.html" class="nav-item">🌐 View Site</a>
                <a href="/includes/function.php?action=logout" class="nav-item">🚪 Logout</a>
            </nav>
        </aside>

        <main class="admin-main">
            <div class="page-header">
                <h2>Settings</h2>
                <a href="/admin/" class="btn btn-primary">← Back to Dashboard</a>
            </div>

            <?php if($message): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <div class="info-box">
                <h4>ℹ️ About Settings</h4>
                <p>Configure your marketplace platform. These settings control various aspects of your Kasi Collaborator site.</p>
            </div>

            <form method="POST">
                <input type="hidden" name="action" value="update_settings">

                <div class="settings-grid">
                    <!-- General Settings -->
                    <div class="settings-card">
                        <h3>General Settings</h3>

                        <div class="form-group">
                            <label>Site Name</label>
                            <input type="text" name="site_name" value="<?= htmlspecialchars($settings['site_name'] ?? '') ?>" placeholder="Your marketplace name">
                        </div>

                        <div class="form-group">
                            <label>Site Email</label>
                            <input type="email" name="site_email" value="<?= htmlspecialchars($settings['site_email'] ?? '') ?>" placeholder="admin@example.com">
                        </div>

                        <div class="form-group">
                            <label>Default Currency</label>
                            <select name="default_currency">
                                <option value="USD" <?= ($settings['default_currency'] ?? '') === 'USD' ? 'selected' : '' ?>>USD - US Dollar</option>
                                <option value="EUR" <?= ($settings['default_currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>EUR - Euro</option>
                                <option value="GBP" <?= ($settings['default_currency'] ?? '') === 'GBP' ? 'selected' : '' ?>>GBP - British Pound</option>
                                <option value="ZAR" <?= ($settings['default_currency'] ?? '') === 'ZAR' ? 'selected' : '' ?>>ZAR - South African Rand</option>
                            </select>
                        </div>
                    </div>

                    <!-- Vendor Settings -->
                    <div class="settings-card">
                        <h3>Vendor Settings</h3>

                        <div class="form-group">
                            <label>Allow Vendor Registration</label>
                            <div class="toggle-group">
                                <label class="toggle">
                                    <input type="checkbox" name="allow_vendor_registration" value="1" <?= ($settings['allow_vendor_registration'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                                <span>Users can register as vendors</span>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Require Vendor Approval</label>
                            <div class="toggle-group">
                                <label class="toggle">
                                    <input type="checkbox" name="require_vendor_approval" value="1" <?= ($settings['require_vendor_approval'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                                <span>New vendors need admin approval</span>
                            </div>
                        </div>

                        <div class="form-group">
                            <label>Platform Commission Rate (%)</label>
                            <input type="number" name="commission_rate" value="<?= htmlspecialchars($settings['commission_rate'] ?? '5') ?>" min="0" max="100" step="0.1">
                            <p class="hint">Percentage deducted from each sale</p>
                        </div>
                    </div>

                    <!-- Order Settings -->
                    <div class="settings-card">
                        <h3>Order Settings</h3>

                        <div class="form-group">
                            <label>Default Shipping Cost ($)</label>
                            <input type="number" name="shipping_cost" value="<?= htmlspecialchars($settings['shipping_cost'] ?? '5.00') ?>" min="0" step="0.01">
                        </div>
                    </div>

                    <!-- System Settings -->
                    <div class="settings-card">
                        <h3>System Settings</h3>

                        <div class="form-group">
                            <label>Maintenance Mode</label>
                            <div class="toggle-group">
                                <label class="toggle">
                                    <input type="checkbox" name="maintenance_mode" value="1" <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'checked' : '' ?>>
                                    <span class="toggle-slider"></span>
                                </label>
                                <span>Put site in maintenance mode</span>
                            </div>
                            <p class="hint">When enabled, only admins can access the site</p>
                        </div>
                    </div>
                </div>

                <div style="margin-top: 30px;">
                    <button type="submit" class="btn btn-primary">Save Settings</button>
                </div>
            </form>
        </main>
    </div>
</body>
</html>