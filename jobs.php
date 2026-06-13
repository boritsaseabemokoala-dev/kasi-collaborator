<?php
// ── jobs.php — Job posts, applications, talent profiles ──────
require_once 'config.php';
startSession();

$action = $_GET['action'] ?? 'list_jobs';

switch ($action) {

    // ── LIST JOB POSTS ───────────────────────────────────────
    case 'list_jobs':
        $db     = getDB();
        $sector = intval($_GET['sector'] ?? 0);
        $jtype  = clean($_GET['job_type'] ?? '');
        $q      = clean($_GET['q'] ?? '');
        $page   = max(1, intval($_GET['page'] ?? 1));
        $limit  = 10; $offset = ($page - 1) * $limit;

        $where  = ['j.status = "open"'];
        $params = [];
        if ($sector) { $where[] = 'j.sector_id = ?'; $params[] = $sector; }
        if ($jtype)  { $where[] = 'j.job_type = ?';  $params[] = $jtype;  }
        if ($q)      { $where[] = '(j.title LIKE ? OR j.description LIKE ?)';
                       $params[] = "%$q%"; $params[] = "%$q%"; }

        $sql = 'SELECT j.*, u.username, u.full_name, u.avatar_url, s.name AS sector_name, s.icon AS sector_icon
                FROM job_posts j
                JOIN users   u ON j.employer_id = u.id
                JOIN sectors s ON j.sector_id   = s.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY j.created_at DESC LIMIT ? OFFSET ?';
        $params[] = $limit; $params[] = $offset;
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        jsonResponse(true, $stmt->fetchAll());
        break;

    // ── POST A JOB ───────────────────────────────────────────
    case 'post_job':
        requireLogin();
        $user = currentUser();
        $db   = getDB();
        $data = [
            intval($_POST['sector_id'] ?? 0),
            clean($_POST['title'] ?? ''),
            clean($_POST['description'] ?? ''),
            clean($_POST['requirements'] ?? ''),
            clean($_POST['location'] ?? ''),
            in_array($_POST['job_type'] ?? '', ['full-time','part-time','contract','freelance','internship'])
                ? $_POST['job_type'] : 'full-time',
            floatval($_POST['salary_min'] ?? 0),
            floatval($_POST['salary_max'] ?? 0),
            clean($_POST['salary_currency'] ?? 'ZAR'),
            clean($_POST['deadline'] ?? ''),
            $user['id']
        ];
        if (!$data[0] || !$data[1]) jsonResponse(false, null, 'Sector and title required.');

        $stmt = $db->prepare(
            'INSERT INTO job_posts (sector_id,title,description,requirements,location,job_type,
             salary_min,salary_max,salary_currency,deadline,employer_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?)'
        );
        $stmt->execute($data);
        jsonResponse(true, ['id' => $db->lastInsertId()], 'Job posted!');
        break;

    // ── APPLY TO JOB ────────────────────────────────────────
    case 'apply':
        requireLogin();
        $user        = currentUser();
        $db          = getDB();
        $job_id      = intval($_POST['job_id'] ?? 0);
        $cover       = clean($_POST['cover_letter'] ?? '');

        // check not own job
        $j = $db->prepare('SELECT employer_id FROM job_posts WHERE id=?');
        $j->execute([$job_id]);
        $job = $j->fetch();
        if (!$job) jsonResponse(false, null, 'Job not found.');
        if ($job['employer_id'] == $user['id']) jsonResponse(false, null, 'Cannot apply to own job.');

        try {
            $stmt = $db->prepare('INSERT INTO applications (job_id,applicant_id,cover_letter) VALUES (?,?,?)');
            $stmt->execute([$job_id, $user['id'], $cover]);
            jsonResponse(true, null, 'Application submitted!');
        } catch (\PDOException $e) {
            jsonResponse(false, null, 'You have already applied to this job.');
        }
        break;

    // ── LIST TALENT PROFILES ─────────────────────────────────
    case 'list_talent':
        $db     = getDB();
        $sector = intval($_GET['sector'] ?? 0);
        $avail  = clean($_GET['availability'] ?? '');
        $q      = clean($_GET['q'] ?? '');

        $where  = ['1=1'];
        $params = [];
        if ($sector) { $where[] = 't.sector_id = ?';    $params[] = $sector; }
        if ($avail)  { $where[] = 't.availability = ?'; $params[] = $avail;  }
        if ($q)      { $where[] = '(u.full_name LIKE ? OR t.headline LIKE ?)';
                       $params[] = "%$q%"; $params[] = "%$q%"; }

        $sql = 'SELECT t.*, u.username, u.full_name, u.avatar_url, u.location,
                       s.name AS sector_name, s.icon AS sector_icon
                FROM talent_profiles t
                JOIN users   u ON t.user_id   = u.id
                JOIN sectors s ON t.sector_id = s.id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY t.updated_at DESC LIMIT 20';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        jsonResponse(true, $stmt->fetchAll());
        break;

    // ── SAVE / UPDATE TALENT PROFILE ─────────────────────────
    case 'save_talent':
        requireLogin();
        $user = currentUser();
        $db   = getDB();
        $data = [
            intval($_POST['sector_id'] ?? 0),
            clean($_POST['headline'] ?? ''),
            json_encode(array_map('trim', explode(',', $_POST['skills'] ?? ''))),
            intval($_POST['experience_yrs'] ?? 0),
            in_array($_POST['availability'] ?? '', ['immediate','2-weeks','1-month','not-available'])
                ? $_POST['availability'] : 'immediate',
            floatval($_POST['rate_per_hr'] ?? 0),
        ];

        $existing = $db->prepare('SELECT id FROM talent_profiles WHERE user_id=?');
        $existing->execute([$user['id']]);

        if ($existing->fetch()) {
            $stmt = $db->prepare(
                'UPDATE talent_profiles SET sector_id=?,headline=?,skills=?,experience_yrs=?,
                 availability=?,rate_per_hr=? WHERE user_id=?'
            );
            $data[] = $user['id'];
        } else {
            $stmt = $db->prepare(
                'INSERT INTO talent_profiles (sector_id,headline,skills,experience_yrs,availability,rate_per_hr,user_id)
                 VALUES (?,?,?,?,?,?,?)'
            );
            $data[] = $user['id'];
        }
        $stmt->execute($data);
        jsonResponse(true, null, 'Profile saved!');
        break;

    default:
        jsonResponse(false, null, 'Unknown action.');
}
