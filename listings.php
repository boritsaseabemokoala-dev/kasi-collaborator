<?php
// ── listings.php — CRUD for services & products ──────────────
require_once 'config.php';
startSession();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? 'list';

switch ($action) {

    // ── LIST / SEARCH ────────────────────────────────────────
    case 'list':
        $db = getDB();
        $sector = intval($_GET['sector'] ?? 0);
        $type   = in_array($_GET['type'] ?? '', ['service','product']) ? $_GET['type'] : '';
        $q      = clean($_GET['q'] ?? '');
        $page   = max(1, intval($_GET['page'] ?? 1));
        $limit  = 12;
        $offset = ($page - 1) * $limit;

        $where  = ['l.status = "active"'];
        $params = [];

        if ($sector) { $where[] = 'l.sector_id = ?'; $params[] = $sector; }
        if ($type)   { $where[] = 'l.type = ?';       $params[] = $type;   }
        if ($q)      { $where[] = '(l.title LIKE ? OR l.description LIKE ?)';
                       $params[] = "%$q%"; $params[] = "%$q%"; }

        $sql = 'SELECT l.*, u.username, u.avatar_url, u.full_name, s.name AS sector_name, s.icon AS sector_icon
                FROM listings l
                JOIN users u   ON l.user_id   = u.id
                JOIN sectors s ON l.sector_id = s.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY l.created_at DESC
                LIMIT ? OFFSET ?';
        $params[] = $limit; $params[] = $offset;

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $listings = $stmt->fetchAll();

        // count
        $countSql = 'SELECT COUNT(*) FROM listings l WHERE ' . implode(' AND ', $where);
        array_pop($params); array_pop($params);
        $countStmt = $db->prepare($countSql);
        $countStmt->execute($params);
        $total = $countStmt->fetchColumn();

        jsonResponse(true, ['listings' => $listings, 'total' => $total, 'pages' => ceil($total/$limit)]);
        break;

    // ── GET SINGLE ───────────────────────────────────────────
    case 'get':
        $id = intval($_GET['id'] ?? 0);
        $db = getDB();
        $stmt = $db->prepare(
            'SELECT l.*, u.username, u.avatar_url, u.full_name, u.location AS seller_location,
                    s.name AS sector_name, s.icon AS sector_icon
             FROM listings l
             JOIN users u   ON l.user_id   = u.id
             JOIN sectors s ON l.sector_id = s.id
             WHERE l.id = ?'
        );
        $stmt->execute([$id]);
        $listing = $stmt->fetch();
        if (!$listing) jsonResponse(false, null, 'Listing not found.');

        // increment views
        $db->prepare('UPDATE listings SET views = views+1 WHERE id=?')->execute([$id]);

        // fetch reviews
        $revStmt = $db->prepare(
            'SELECT r.*, u.username, u.avatar_url FROM reviews r
             JOIN orders o ON r.order_id = o.id
             JOIN users  u ON r.reviewer_id = u.id
             WHERE o.listing_id = ? ORDER BY r.created_at DESC LIMIT 10'
        );
        $revStmt->execute([$id]);
        $listing['reviews'] = $revStmt->fetchAll();

        jsonResponse(true, $listing);
        break;

    // ── CREATE ───────────────────────────────────────────────
    case 'create':
        requireLogin();
        $user     = currentUser();
        $db       = getDB();
        $sector   = intval($_POST['sector_id'] ?? 0);
        $type     = in_array($_POST['type'] ?? '', ['service','product']) ? $_POST['type'] : null;
        $title    = clean($_POST['title'] ?? '');
        $desc     = clean($_POST['description'] ?? '');
        $price    = floatval($_POST['price'] ?? 0);
        $ptype    = in_array($_POST['price_type'] ?? '', ['fixed','hourly','negotiable']) ? $_POST['price_type'] : 'fixed';
        $location = clean($_POST['location'] ?? '');

        if (!$sector || !$type || !$title) jsonResponse(false, null, 'Sector, type and title are required.');

        $stmt = $db->prepare(
            'INSERT INTO listings (user_id,sector_id,type,title,description,price,price_type,location)
             VALUES (?,?,?,?,?,?,?,?)'
        );
        $stmt->execute([$user['id'], $sector, $type, $title, $desc, $price, $ptype, $location]);
        jsonResponse(true, ['id' => $db->lastInsertId()], 'Listing created successfully!');
        break;

    // ── UPDATE STATUS ────────────────────────────────────────
    case 'update_status':
        requireLogin();
        $user   = currentUser();
        $db     = getDB();
        $id     = intval($_POST['id'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['active','paused','sold','closed']) ? $_POST['status'] : null;
        if (!$id || !$status) jsonResponse(false, null, 'ID and status required.');

        $stmt = $db->prepare('UPDATE listings SET status=? WHERE id=? AND user_id=?');
        $stmt->execute([$status, $id, $user['id']]);
        jsonResponse(true, null, 'Status updated.');
        break;

    // ── SECTORS ──────────────────────────────────────────────
    case 'sectors':
        $db   = getDB();
        $stmt = $db->query('SELECT * FROM sectors ORDER BY name');
        jsonResponse(true, $stmt->fetchAll());
        break;

    default:
        jsonResponse(false, null, 'Unknown action.');
}
