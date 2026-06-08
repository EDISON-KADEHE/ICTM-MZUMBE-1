<?php
session_start();

$appName = 'MU Arms Management System';
$dbHost = '127.0.0.1';
$dbUser = 'root';
$dbPass = '';
$dbName = 'mu_arms_management_system';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function db(): mysqli
{
    static $conn = null;
    global $dbHost, $dbUser, $dbPass, $dbName;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    $server = new mysqli($dbHost, $dbUser, $dbPass);
    $server->set_charset('utf8mb4');
    $server->query("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
    $conn->set_charset('utf8mb4');
    install_schema($conn);

    return $conn;
}

function install_schema(mysqli $conn): void
{
    $conn->query("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(120) NOT NULL,
        email VARCHAR(160) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM('Admin','Armory Officer','Commanding Officer') NOT NULL DEFAULT 'Armory Officer',
        status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS armory_locations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        location_name VARCHAR(120) NOT NULL UNIQUE,
        officer_in_charge VARCHAR(120) NULL,
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS personnel (
        id INT AUTO_INCREMENT PRIMARY KEY,
        service_no VARCHAR(50) NOT NULL UNIQUE,
        full_name VARCHAR(160) NOT NULL,
        rank_title VARCHAR(80) NOT NULL,
        unit VARCHAR(120) NOT NULL,
        phone VARCHAR(40) NULL,
        status ENUM('Active','Suspended','Transferred') NOT NULL DEFAULT 'Active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS arms (
        id INT AUTO_INCREMENT PRIMARY KEY,
        serial_no VARCHAR(80) NOT NULL UNIQUE,
        arm_type VARCHAR(120) NOT NULL,
        model VARCHAR(120) NOT NULL,
        caliber VARCHAR(80) NULL,
        location VARCHAR(120) NOT NULL DEFAULT 'Main Armory',
        condition_status ENUM('Serviceable','Under Maintenance','Damaged','Retired') NOT NULL DEFAULT 'Serviceable',
        availability ENUM('Available','Issued','Unavailable') NOT NULL DEFAULT 'Available',
        date_acquired DATE NULL,
        notes TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS issues (
        id INT AUTO_INCREMENT PRIMARY KEY,
        arm_id INT NOT NULL,
        personnel_id INT NOT NULL,
        issued_by INT NOT NULL,
        purpose VARCHAR(180) NOT NULL,
        issued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        expected_return_at DATETIME NULL,
        returned_at DATETIME NULL,
        received_by INT NULL,
        return_condition VARCHAR(120) NULL,
        remarks TEXT NULL,
        FOREIGN KEY (arm_id) REFERENCES arms(id),
        FOREIGN KEY (personnel_id) REFERENCES personnel(id),
        FOREIGN KEY (issued_by) REFERENCES users(id),
        FOREIGN KEY (received_by) REFERENCES users(id)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS maintenance (
        id INT AUTO_INCREMENT PRIMARY KEY,
        arm_id INT NOT NULL,
        reported_by INT NOT NULL,
        issue_summary VARCHAR(220) NOT NULL,
        action_taken TEXT NULL,
        status ENUM('Open','In Progress','Completed') NOT NULL DEFAULT 'Open',
        opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        completed_at DATETIME NULL,
        FOREIGN KEY (arm_id) REFERENCES arms(id),
        FOREIGN KEY (reported_by) REFERENCES users(id)
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS audit_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NULL,
        action VARCHAR(120) NOT NULL,
        details TEXT NULL,
        ip_address VARCHAR(45) NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id)
    )");

    $stmt = $conn->prepare("SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'status'");
    $stmt->execute();
    $hasStatus = (int) $stmt->get_result()->fetch_row()[0] > 0;
    if (!$hasStatus) {
        $conn->query("ALTER TABLE users ADD COLUMN status ENUM('Active','Inactive') NOT NULL DEFAULT 'Active'");
    }

    $stmt = $conn->prepare('SELECT COUNT(*) FROM users');
    $stmt->execute();
    $count = $stmt->get_result()->fetch_row()[0];
    if ((int) $count === 0) {
        $hash = password_hash('admin123', PASSWORD_DEFAULT);
        $stmt = $conn->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        $name = 'MU-ARMS Admin';
        $email = 'admin@mu-arms.local';
        $role = 'Admin';
        $stmt->bind_param('ssss', $name, $email, $hash, $role);
        $stmt->execute();
    }

    $stmt = $conn->prepare('SELECT COUNT(*) FROM armory_locations');
    $stmt->execute();
    $count = $stmt->get_result()->fetch_row()[0];
    if ((int) $count === 0) {
        $stmt = $conn->prepare('INSERT INTO armory_locations (location_name, officer_in_charge, notes) VALUES (?, ?, ?)');
        foreach ([
            ['Main Armory', 'Chief Armory Officer', 'Primary secure storage room'],
            ['Training Store', 'Training Coordinator', 'Controlled storage for training operations'],
            ['Maintenance Bay', 'Maintenance Officer', 'Inspection and repair holding area']
        ] as $location) {
            $stmt->bind_param('sss', $location[0], $location[1], $location[2]);
            $stmt->execute();
        }
    }
}

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = db()->prepare("SELECT id, name, email, role FROM users WHERE id = ? AND status = 'Active'");
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function render_link_section(string $title, string $subtitle, array $links): void
{
    ?>
    <header class="page-header">
        <div>
            <span class="eyebrow"><?= e($subtitle) ?></span>
            <h1><?= e($title) ?></h1>
            <p class="page-intro">Open any student portal section directly from this dashboard.</p>
        </div>
    </header>
    <section class="link-grid">
        <?php foreach ($links as $link): ?>
            <a class="dashboard-card external" href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer">
                <span class="card-icon <?= e($link['icon'] ?? 'icon-registration') ?>"><?= e($link['emoji'] ?? '🔗') ?></span>
                <strong><?= e($link['label']) ?></strong>
                <?php if (!empty($link['description'])): ?>
                    <span class="card-note"><?= e($link['description']) ?></span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </section>
    <?php
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        header('Location: ?page=login');
        exit;
    }
    return $user;
}

function flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

function redirect_to(string $page): void
{
    header('Location: ?page=' . urlencode($page));
    exit;
}

function scalar(string $sql): int
{
    return (int) db()->query($sql)->fetch_row()[0];
}

function post(string $key, string $default = ''): string
{
    return trim($_POST[$key] ?? $default);
}

function log_action(?int $userId, string $action, string $details = ''): void
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
    $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, details, ip_address) VALUES (?, ?, ?, ?)');
    $stmt->bind_param('isss', $userId, $action, $details, $ip);
    $stmt->execute();
}

try {
    db();
} catch (Throwable $error) {
    http_response_code(500);
    echo '<h1>Database connection failed</h1>';
    echo '<p>Start MySQL in XAMPP, then reload this page.</p>';
    echo '<pre>' . e($error->getMessage()) . '</pre>';
    exit;
}

$page = $_GET['page'] ?? 'dashboard';

if ($page === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = post('email');
    $password = post('password');
    $stmt = db()->prepare("SELECT * FROM users WHERE email = ? AND status = 'Active'");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    if ($user && password_verify($password, $user['password_hash'])) {
        $_SESSION['user_id'] = $user['id'];
        log_action((int) $user['id'], 'Login', 'User signed in.');
        flash('Welcome back, ' . $user['name'] . '.');
        redirect_to('dashboard');
    }
    flash('Invalid email or password.', 'error');
    redirect_to('login');
}

if ($page === 'logout') {
    session_destroy();
    header('Location: ?page=login');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $page !== 'login') {
    $user = require_login();

    if ($page === 'save_arm') {
        $id = (int) post('id', '0');
        $serial = post('serial_no');
        $type = post('arm_type');
        $model = post('model');
        $caliber = post('caliber');
        $location = post('location');
        $condition = post('condition_status');
        $date = post('date_acquired') ?: null;
        $notes = post('notes');

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE arms SET serial_no=?, arm_type=?, model=?, caliber=?, location=?, condition_status=?, date_acquired=?, notes=? WHERE id=?');
            $stmt->bind_param('ssssssssi', $serial, $type, $model, $caliber, $location, $condition, $date, $notes, $id);
            $stmt->execute();
            log_action((int) $user['id'], 'Updated arm', 'Serial: ' . $serial);
            flash('Arm record updated.');
        } else {
            $stmt = db()->prepare('INSERT INTO arms (serial_no, arm_type, model, caliber, location, condition_status, date_acquired, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('ssssssss', $serial, $type, $model, $caliber, $location, $condition, $date, $notes);
            $stmt->execute();
            log_action((int) $user['id'], 'Registered arm', 'Serial: ' . $serial);
            flash('Arm added to inventory.');
        }
        redirect_to('arms');
    }

    if ($page === 'save_personnel') {
        $id = (int) post('id', '0');
        $serviceNo = post('service_no');
        $name = post('full_name');
        $rank = post('rank_title');
        $unit = post('unit');
        $phone = post('phone');
        $status = post('status');

        if ($id > 0) {
            $stmt = db()->prepare('UPDATE personnel SET service_no=?, full_name=?, rank_title=?, unit=?, phone=?, status=? WHERE id=?');
            $stmt->bind_param('ssssssi', $serviceNo, $name, $rank, $unit, $phone, $status, $id);
            $stmt->execute();
            log_action((int) $user['id'], 'Updated personnel', $serviceNo . ' - ' . $name);
            flash('Personnel record updated.');
        } else {
            $stmt = db()->prepare('INSERT INTO personnel (service_no, full_name, rank_title, unit, phone, status) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('ssssss', $serviceNo, $name, $rank, $unit, $phone, $status);
            $stmt->execute();
            log_action((int) $user['id'], 'Added personnel', $serviceNo . ' - ' . $name);
            flash('Personnel member added.');
        }
        redirect_to('personnel');
    }

    if ($page === 'save_user') {
        if ($user['role'] !== 'Admin') {
            flash('Only administrators can manage users.', 'error');
            redirect_to('users');
        }
        $id = (int) post('id', '0');
        $name = post('name');
        $email = post('email');
        $role = post('role');
        $status = post('status', 'Active');
        $password = post('password');

        if ($id > 0) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmt = db()->prepare('UPDATE users SET name=?, email=?, role=?, status=?, password_hash=? WHERE id=?');
                $stmt->bind_param('sssssi', $name, $email, $role, $status, $hash, $id);
            } else {
                $stmt = db()->prepare('UPDATE users SET name=?, email=?, role=?, status=? WHERE id=?');
                $stmt->bind_param('ssssi', $name, $email, $role, $status, $id);
            }
            $stmt->execute();
            log_action((int) $user['id'], 'Updated user', $email);
            flash('System user updated.');
        } else {
            $hash = password_hash($password ?: 'changeme123', PASSWORD_DEFAULT);
            $stmt = db()->prepare('INSERT INTO users (name, email, password_hash, role, status) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $name, $email, $hash, $role, $status);
            $stmt->execute();
            log_action((int) $user['id'], 'Created user', $email);
            flash('System user created.');
        }
        redirect_to('users');
    }

    if ($page === 'save_location') {
        $name = post('location_name');
        $officer = post('officer_in_charge');
        $notes = post('notes');
        $stmt = db()->prepare('INSERT INTO armory_locations (location_name, officer_in_charge, notes) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE officer_in_charge = VALUES(officer_in_charge), notes = VALUES(notes)');
        $stmt->bind_param('sss', $name, $officer, $notes);
        $stmt->execute();
        log_action((int) $user['id'], 'Saved location', $name);
        flash('Armory location saved.');
        redirect_to('locations');
    }

    if ($page === 'issue_arm') {
        $armId = (int) post('arm_id');
        $personnelId = (int) post('personnel_id');
        $purpose = post('purpose');
        $expected = post('expected_return_at') ?: null;
        $stmt = db()->prepare('INSERT INTO issues (arm_id, personnel_id, issued_by, purpose, expected_return_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->bind_param('iiiss', $armId, $personnelId, $user['id'], $purpose, $expected);
        $stmt->execute();
        $stmt = db()->prepare("UPDATE arms SET availability = 'Issued' WHERE id = ?");
        $stmt->bind_param('i', $armId);
        $stmt->execute();
        log_action((int) $user['id'], 'Issued arm', 'Arm ID ' . $armId . ' to personnel ID ' . $personnelId);
        flash('Arm issued successfully.');
        redirect_to('issues');
    }

    if ($page === 'return_arm') {
        $issueId = (int) post('issue_id');
        $condition = post('return_condition');
        $remarks = post('remarks');
        $stmt = db()->prepare('SELECT arm_id FROM issues WHERE id = ? AND returned_at IS NULL');
        $stmt->bind_param('i', $issueId);
        $stmt->execute();
        $issue = $stmt->get_result()->fetch_assoc();
        if ($issue) {
            $stmt = db()->prepare('UPDATE issues SET returned_at = NOW(), received_by = ?, return_condition = ?, remarks = ? WHERE id = ?');
            $stmt->bind_param('issi', $user['id'], $condition, $remarks, $issueId);
            $stmt->execute();
            $availability = $condition === 'Serviceable' ? 'Available' : 'Unavailable';
            $armStatus = $condition === 'Serviceable' ? 'Serviceable' : 'Damaged';
            $stmt = db()->prepare('UPDATE arms SET availability = ?, condition_status = ? WHERE id = ?');
            $stmt->bind_param('ssi', $availability, $armStatus, $issue['arm_id']);
            $stmt->execute();
            log_action((int) $user['id'], 'Returned arm', 'Issue ID ' . $issueId . ', condition: ' . $condition);
            flash('Return recorded.');
        }
        redirect_to('issues');
    }

    if ($page === 'save_maintenance') {
        $armId = (int) post('arm_id');
        $summary = post('issue_summary');
        $action = post('action_taken');
        $status = post('status');
        $completed = $status === 'Completed' ? date('Y-m-d H:i:s') : null;
        $stmt = db()->prepare('INSERT INTO maintenance (arm_id, reported_by, issue_summary, action_taken, status, completed_at) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('iissss', $armId, $user['id'], $summary, $action, $status, $completed);
        $stmt->execute();
        $availability = $status === 'Completed' ? 'Available' : 'Unavailable';
        $condition = $status === 'Completed' ? 'Serviceable' : 'Under Maintenance';
        $stmt = db()->prepare('UPDATE arms SET availability = ?, condition_status = ? WHERE id = ?');
        $stmt->bind_param('ssi', $availability, $condition, $armId);
        $stmt->execute();
        log_action((int) $user['id'], 'Saved maintenance', 'Arm ID ' . $armId . ', status: ' . $status);
        flash('Maintenance record saved.');
        redirect_to('maintenance');
    }
}

$user = $page === 'login' ? current_user() : require_login();
if ($page === 'users' && $user && $user['role'] !== 'Admin') {
    flash('Only administrators can access system users.', 'error');
    redirect_to('dashboard');
}

function layout_start(string $title, ?array $user, string $appName): void
{
    $flash = flash();
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> - <?= e($appName) ?></title>
    <link rel="stylesheet" href="styles.css">
</head>
<body>
<?php if ($user): ?>
    <aside class="sidebar">
        <div class="brand">
            <img class="brand-logo" src="assets/mzumbe-logo/mzumbe-logo.png" alt="Mzumbe University logo">
            <div>
                <strong>MU-ARMS</strong>
                <small>2.0.0</small>
            </div>
        </div>
        <?php
        $navSections = [
            'Academic Apps' => [
                'registration' => 'Registration',
                'academic_records' => 'Academic Records',
                'field_project' => 'Field & Projects',
            ],
            'Other Apps' => [
                'accommodation' => 'Accommodation',
                'nhif' => 'NHIF',
                'student_guide' => 'Student Guide',
            ],
        ];
        ?>
        <nav>
            <?php foreach ($navSections as $section => $links): ?>
                <div class="nav-group">
                    <div class="nav-group-title"><?= e($section) ?></div>
                    <?php foreach ($links as $key => $label): ?>
                        <a class="<?= ($_GET['page'] ?? 'dashboard') === $key ? 'active' : '' ?>" href="?page=<?= e($key) ?>"><?= e($label) ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </nav>
        <div class="account">
            <strong><?= e($user['name']) ?></strong>
            <span><?= e($user['role']) ?></span>
            <a href="?page=logout">Sign out</a>
        </div>
    </aside>
<?php endif; ?>
<main class="<?= $user ? 'content' : 'login-content' ?>">
    <?php if ($user): ?>
        <header class="topbar">
            <div class="topbar-brand">
                <strong>MU-ARMS</strong>
                <span>Secure armory dashboard</span>
            </div>
        </header>
    <?php endif; ?>
    <?php if ($flash): ?>
        <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <?php
}

function layout_end(): void
{
    echo '</main></body></html>';
}

if ($page === 'login') {
    layout_start('Login', null, $appName);
    ?>
    <section class="login-panel">
        <div class="login-copy">
            <h1>MU-ARMS</h1>
            <p>Mzumbe University Academic Records Management System (MU-ARMS) is a web-based application which keeps student records and supports academic workflows.</p>
            <ul class="feature-list">
                <li>Students’ Registration</li>
                <li>Students’ Bills Payments</li>
                <li>Examinations Results</li>
                <li>Students’ files tracking</li>
                <li>NHIF and Student Guide access</li>
            </ul>
            <p class="login-note">* By logging into this system you accept its terms and conditions of use. Mzumbe University retains the right to use the data provided in the system for any lawful purpose within the objectives of establishment of the University and for any such other purpose if required by the law in force in the United Republic of Tanzania.</p>
        </div>
        <form method="post" class="form-card login-form-card">
            <img class="login-logo" src="assets/mzumbe-logo/mzumbe-logo.png" alt="Mzumbe University logo">
            <p class="form-subtitle">Sign in with credentials</p>
            <label>Service No
                <input name="email" type="text" placeholder="14320096/t.24" required>
            </label>
            <label>Password
                <input name="password" type="password" placeholder="********" required>
            </label>
            <button type="submit">Sign in</button>
            <a class="forgot-link" href="#">Forgot password?</a>
        </form>
    </section>
    <?php
    layout_end();
    exit;
}

layout_start(ucwords(str_replace('_', ' ', $page)), $user, $appName);

if ($page === 'dashboard') {
    $stats = [
        'Total Arms' => scalar('SELECT COUNT(*) FROM arms'),
        'Available' => scalar("SELECT COUNT(*) FROM arms WHERE availability = 'Available'"),
        'Currently Issued' => scalar("SELECT COUNT(*) FROM issues WHERE returned_at IS NULL"),
        'Maintenance Open' => scalar("SELECT COUNT(*) FROM maintenance WHERE status <> 'Completed'")
    ];
    $recent = db()->query("SELECT i.id, a.serial_no, a.arm_type, p.full_name, i.purpose, i.issued_at, i.returned_at
        FROM issues i
        JOIN arms a ON a.id = i.arm_id
        JOIN personnel p ON p.id = i.personnel_id
        ORDER BY i.issued_at DESC LIMIT 6");
    ?>
    <header class="page-header">
        <div>
            <span class="eyebrow">Welcome back</span>
            <h1>Dashboard</h1>
            <p class="page-intro">Quick access to the most important sections of MU-ARMS.</p>
        </div>
    </header>
    <section class="dashboard-cards">
        <a href="?page=registration" class="dashboard-card">
            <span class="card-icon icon-registration">📖</span>
            <strong>Registration</strong>
        </a>
        <a href="?page=academic_records" class="dashboard-card">
            <span class="card-icon icon-academic">📋</span>
            <strong>Academic Records</strong>
        </a>
        <a href="?page=field_project" class="dashboard-card">
            <span class="card-icon icon-field">🧭</span>
            <strong>Field & Projects</strong>
        </a>
        <a href="?page=accommodation" class="dashboard-card">
            <span class="card-icon icon-accommodation">🛏️</span>
            <strong>Accommodation</strong>
        </a>
    </section>
    <section class="stats">
        <?php foreach ($stats as $label => $value): ?>
            <article class="stat"><span><?= e($label) ?></span><strong><?= e((string) $value) ?></strong></article>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <h2>Recent Issue Activity</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Serial</th><th>Type</th><th>Issued To</th><th>Purpose</th><th>Date</th><th>Status</th></tr></thead>
                <tbody>
                <?php while ($row = $recent->fetch_assoc()): ?>
                    <tr>
                        <td><?= e($row['serial_no']) ?></td>
                        <td><?= e($row['arm_type']) ?></td>
                        <td><?= e($row['full_name']) ?></td>
                        <td><?= e($row['purpose']) ?></td>
                        <td><?= e($row['issued_at']) ?></td>
                        <td><span class="badge <?= $row['returned_at'] ? 'ok' : 'warn' ?>"><?= $row['returned_at'] ? 'Returned' : 'Issued' ?></span></td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

if ($page === 'registration') {
    render_link_section('Registration Dashboard', 'Academic Apps', [
        ['label' => 'Dashboard', 'url' => 'https://arms.mzumbe.ac.tz/registration/dashboard', 'emoji' => '🏠', 'icon' => 'icon-registration', 'description' => 'Your registration home'],
        ['label' => 'Semester Registration', 'url' => 'https://arms.mzumbe.ac.tz/registration/initiate-semester-registration', 'emoji' => '🗓️', 'icon' => 'icon-registration', 'description' => 'Start or continue semester registration'],
        ['label' => 'Programme Structure', 'url' => 'https://arms.mzumbe.ac.tz/registration/student-programme-structure', 'emoji' => '📚', 'icon' => 'icon-registration', 'description' => 'View your programme structure'],
        ['label' => 'Registration History', 'url' => 'https://arms.mzumbe.ac.tz/registration/student-registration-history', 'emoji' => '🧾', 'icon' => 'icon-registration', 'description' => 'Review past registration activity'],
        ['label' => 'Programme Transfer', 'url' => 'https://arms.mzumbe.ac.tz/registration/students/transfer-requests', 'emoji' => '🔁', 'icon' => 'icon-registration', 'description' => 'Request transfer of programme'],
        ['label' => 'Postpone Study', 'url' => 'https://arms.mzumbe.ac.tz/registration/students/study-postponement-requests', 'emoji' => '⏳', 'icon' => 'icon-registration', 'description' => 'Apply for study postponement'],
    ]);
}

if ($page === 'academic_records') {
    render_link_section('Academic Records', 'Academic Apps', [
        ['label' => 'Exam Result', 'url' => 'https://arms.mzumbe.ac.tz/academic-records/exam-results-home', 'emoji' => '📝', 'icon' => 'icon-academic', 'description' => 'View your exam results'],
        ['label' => 'Course Evaluations', 'url' => 'https://arms.mzumbe.ac.tz/academic-records/course-evaluation-home', 'emoji' => '🧪', 'icon' => 'icon-academic', 'description' => 'Complete course evaluations'],
        ['label' => 'Postpone Examination', 'url' => 'https://arms.mzumbe.ac.tz/academic-records/students/exam-postponements/request', 'emoji' => '⏳', 'icon' => 'icon-academic', 'description' => 'Request exam postponement'],
    ]);
}

if ($page === 'field_project') {
    render_link_section('Field & Projects', 'Academic Apps', [
        ['label' => 'My Placement', 'url' => 'https://arms.mzumbe.ac.tz/field-projects/my-placement', 'emoji' => '📍', 'icon' => 'icon-field', 'description' => 'Track your field placement'],
    ]);
}

if ($page === 'accommodation') {
    render_link_section('Accommodation', 'Other Apps', [
        ['label' => 'Accommodation Home', 'url' => 'https://arms.mzumbe.ac.tz/accommodation', 'emoji' => '🏨', 'icon' => 'icon-accommodation', 'description' => 'Accommodation homepage'],
        ['label' => 'Booking', 'url' => 'https://arms.mzumbe.ac.tz/accommodation/booking', 'emoji' => '📅', 'icon' => 'icon-accommodation', 'description' => 'Book accommodation'],
        ['label' => 'History', 'url' => 'https://arms.mzumbe.ac.tz/accommodation/history', 'emoji' => '📜', 'icon' => 'icon-accommodation', 'description' => 'View accommodation history'],
    ]);
}

if ($page === 'nhif') {
    render_link_section('NHIF', 'Other Apps', [
        ['label' => 'NHIF Portal', 'url' => 'https://arms.mzumbe.ac.tz/nhif', 'emoji' => '💊', 'icon' => 'icon-accommodation', 'description' => 'Access NHIF information'],
    ]);
}

if ($page === 'student_guide') {
    render_link_section('Student Guide', 'Other Apps', [
        ['label' => 'Student Guide', 'url' => 'https://arms.mzumbe.ac.tz/student-guide', 'emoji' => '📘', 'icon' => 'icon-esb', 'description' => 'Open the student guide'],
    ]);
}

if ($page === 'arms') {
    $edit = null;
    if (!empty($_GET['edit'])) {
        $stmt = db()->prepare('SELECT * FROM arms WHERE id = ?');
        $id = (int) $_GET['edit'];
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $edit = $stmt->get_result()->fetch_assoc();
    }
    $arms = db()->query('SELECT * FROM arms ORDER BY created_at DESC');
    $locations = db()->query('SELECT location_name FROM armory_locations ORDER BY location_name');
    ?>
    <header class="page-header"><div><span class="eyebrow">Inventory control</span><h1>Arms Inventory</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=save_arm" class="panel form-grid">
            <h2><?= $edit ? 'Update Arm' : 'Register Arm' ?></h2>
            <input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? 0)) ?>">
            <label>Serial Number<input name="serial_no" value="<?= e($edit['serial_no'] ?? '') ?>" required></label>
            <label>Arm Type<input name="arm_type" value="<?= e($edit['arm_type'] ?? '') ?>" placeholder="Rifle, Pistol, Carbine" required></label>
            <label>Model<input name="model" value="<?= e($edit['model'] ?? '') ?>" required></label>
            <label>Caliber<input name="caliber" value="<?= e($edit['caliber'] ?? '') ?>"></label>
            <label>Location
                <select name="location" required>
                    <?php while ($location = $locations->fetch_assoc()): ?>
                        <option <?= ($edit['location'] ?? 'Main Armory') === $location['location_name'] ? 'selected' : '' ?>><?= e($location['location_name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label>Condition
                <select name="condition_status">
                    <?php foreach (['Serviceable','Under Maintenance','Damaged','Retired'] as $option): ?>
                        <option <?= ($edit['condition_status'] ?? 'Serviceable') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Date Acquired<input name="date_acquired" type="date" value="<?= e($edit['date_acquired'] ?? '') ?>"></label>
            <label class="full">Notes<textarea name="notes"><?= e($edit['notes'] ?? '') ?></textarea></label>
            <button type="submit"><?= $edit ? 'Save Changes' : 'Add Arm' ?></button>
        </form>
        <section class="panel">
            <h2>Inventory List</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Serial</th><th>Type</th><th>Model</th><th>Condition</th><th>Availability</th><th></th></tr></thead>
                    <tbody>
                    <?php while ($row = $arms->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['serial_no']) ?></td>
                            <td><?= e($row['arm_type']) ?></td>
                            <td><?= e($row['model']) ?></td>
                            <td><?= e($row['condition_status']) ?></td>
                            <td><span class="badge"><?= e($row['availability']) ?></span></td>
                            <td><a href="?page=arms&edit=<?= e((string) $row['id']) ?>">Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'personnel') {
    $edit = null;
    if (!empty($_GET['edit'])) {
        $stmt = db()->prepare('SELECT * FROM personnel WHERE id = ?');
        $id = (int) $_GET['edit'];
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $edit = $stmt->get_result()->fetch_assoc();
    }
    $people = db()->query('SELECT * FROM personnel ORDER BY created_at DESC');
    ?>
    <header class="page-header"><div><span class="eyebrow">Authorized handlers</span><h1>Personnel</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=save_personnel" class="panel form-grid">
            <h2><?= $edit ? 'Update Personnel' : 'Add Personnel' ?></h2>
            <input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? 0)) ?>">
            <label>Service Number<input name="service_no" value="<?= e($edit['service_no'] ?? '') ?>" required></label>
            <label>Full Name<input name="full_name" value="<?= e($edit['full_name'] ?? '') ?>" required></label>
            <label>Rank<input name="rank_title" value="<?= e($edit['rank_title'] ?? '') ?>" required></label>
            <label>Unit<input name="unit" value="<?= e($edit['unit'] ?? '') ?>" required></label>
            <label>Phone<input name="phone" value="<?= e($edit['phone'] ?? '') ?>"></label>
            <label>Status
                <select name="status">
                    <?php foreach (['Active','Suspended','Transferred'] as $option): ?>
                        <option <?= ($edit['status'] ?? 'Active') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <button type="submit"><?= $edit ? 'Save Changes' : 'Add Personnel' ?></button>
        </form>
        <section class="panel">
            <h2>Personnel List</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Service No.</th><th>Name</th><th>Rank</th><th>Unit</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php while ($row = $people->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['service_no']) ?></td>
                            <td><?= e($row['full_name']) ?></td>
                            <td><?= e($row['rank_title']) ?></td>
                            <td><?= e($row['unit']) ?></td>
                            <td><span class="badge"><?= e($row['status']) ?></span></td>
                            <td><a href="?page=personnel&edit=<?= e((string) $row['id']) ?>">Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'issues') {
    $arms = db()->query("SELECT id, serial_no, arm_type, model FROM arms WHERE availability = 'Available' AND condition_status = 'Serviceable' ORDER BY serial_no");
    $people = db()->query("SELECT id, service_no, full_name FROM personnel WHERE status = 'Active' ORDER BY full_name");
    $issues = db()->query("SELECT i.*, a.serial_no, a.arm_type, p.full_name, p.service_no, u.name AS issued_by_name
        FROM issues i
        JOIN arms a ON a.id = i.arm_id
        JOIN personnel p ON p.id = i.personnel_id
        JOIN users u ON u.id = i.issued_by
        ORDER BY i.issued_at DESC");
    ?>
    <header class="page-header"><div><span class="eyebrow">Accountability log</span><h1>Issue & Return</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=issue_arm" class="panel form-grid">
            <h2>Issue Arm</h2>
            <label class="full">Available Arm
                <select name="arm_id" required>
                    <option value="">Select arm</option>
                    <?php while ($row = $arms->fetch_assoc()): ?>
                        <option value="<?= e((string) $row['id']) ?>"><?= e($row['serial_no'] . ' - ' . $row['arm_type'] . ' ' . $row['model']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label class="full">Personnel
                <select name="personnel_id" required>
                    <option value="">Select personnel</option>
                    <?php while ($row = $people->fetch_assoc()): ?>
                        <option value="<?= e((string) $row['id']) ?>"><?= e($row['service_no'] . ' - ' . $row['full_name']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label>Purpose<input name="purpose" placeholder="Training, Guard duty, Patrol" required></label>
            <label>Expected Return<input name="expected_return_at" type="datetime-local"></label>
            <button type="submit">Record Issue</button>
        </form>
        <section class="panel">
            <h2>Issue History</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Arm</th><th>Personnel</th><th>Purpose</th><th>Issued</th><th>Status</th><th>Return</th></tr></thead>
                    <tbody>
                    <?php while ($row = $issues->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['serial_no'] . ' ' . $row['arm_type']) ?></td>
                            <td><?= e($row['full_name']) ?></td>
                            <td><?= e($row['purpose']) ?></td>
                            <td><?= e($row['issued_at']) ?></td>
                            <td><span class="badge <?= $row['returned_at'] ? 'ok' : 'warn' ?>"><?= $row['returned_at'] ? 'Returned' : 'Issued' ?></span></td>
                            <td>
                                <?php if (!$row['returned_at']): ?>
                                    <form method="post" action="?page=return_arm" class="inline-form">
                                        <input type="hidden" name="issue_id" value="<?= e((string) $row['id']) ?>">
                                        <select name="return_condition">
                                            <option>Serviceable</option>
                                            <option>Damaged</option>
                                            <option>Needs Maintenance</option>
                                        </select>
                                        <input name="remarks" placeholder="Remarks">
                                        <button type="submit">Return</button>
                                    </form>
                                <?php else: ?>
                                    <?= e($row['returned_at']) ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'maintenance') {
    $arms = db()->query('SELECT id, serial_no, arm_type, model FROM arms ORDER BY serial_no');
    $records = db()->query("SELECT m.*, a.serial_no, a.arm_type, u.name AS reported_by_name
        FROM maintenance m
        JOIN arms a ON a.id = m.arm_id
        JOIN users u ON u.id = m.reported_by
        ORDER BY m.opened_at DESC");
    ?>
    <header class="page-header"><div><span class="eyebrow">Service readiness</span><h1>Maintenance</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=save_maintenance" class="panel form-grid">
            <h2>Record Maintenance</h2>
            <label class="full">Arm
                <select name="arm_id" required>
                    <?php while ($row = $arms->fetch_assoc()): ?>
                        <option value="<?= e((string) $row['id']) ?>"><?= e($row['serial_no'] . ' - ' . $row['arm_type'] . ' ' . $row['model']) ?></option>
                    <?php endwhile; ?>
                </select>
            </label>
            <label class="full">Issue Summary<input name="issue_summary" required></label>
            <label>Status
                <select name="status"><option>Open</option><option>In Progress</option><option>Completed</option></select>
            </label>
            <label class="full">Action Taken<textarea name="action_taken"></textarea></label>
            <button type="submit">Save Maintenance</button>
        </form>
        <section class="panel">
            <h2>Maintenance Log</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Arm</th><th>Issue</th><th>Status</th><th>Opened</th><th>Completed</th></tr></thead>
                    <tbody>
                    <?php while ($row = $records->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['serial_no'] . ' ' . $row['arm_type']) ?></td>
                            <td><?= e($row['issue_summary']) ?></td>
                            <td><span class="badge"><?= e($row['status']) ?></span></td>
                            <td><?= e($row['opened_at']) ?></td>
                            <td><?= e($row['completed_at'] ?? '-') ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'locations') {
    $locations = db()->query('SELECT * FROM armory_locations ORDER BY location_name');
    ?>
    <header class="page-header"><div><span class="eyebrow">Storage control</span><h1>Armory Locations</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=save_location" class="panel form-grid">
            <h2>Add or Update Location</h2>
            <label class="full">Location Name<input name="location_name" placeholder="Main Armory" required></label>
            <label class="full">Officer in Charge<input name="officer_in_charge" placeholder="Officer name or title"></label>
            <label class="full">Notes<textarea name="notes" placeholder="Storage details, access notes, or restrictions"></textarea></label>
            <button type="submit">Save Location</button>
        </form>
        <section class="panel">
            <h2>Location Register</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Location</th><th>Officer</th><th>Notes</th><th>Created</th></tr></thead>
                    <tbody>
                    <?php while ($row = $locations->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['location_name']) ?></td>
                            <td><?= e($row['officer_in_charge'] ?? '-') ?></td>
                            <td><?= e($row['notes'] ?? '-') ?></td>
                            <td><?= e($row['created_at']) ?></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'users') {
    $edit = null;
    if (!empty($_GET['edit'])) {
        $stmt = db()->prepare('SELECT id, name, email, role, status, created_at FROM users WHERE id = ?');
        $id = (int) $_GET['edit'];
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $edit = $stmt->get_result()->fetch_assoc();
    }
    $users = db()->query('SELECT id, name, email, role, status, created_at FROM users ORDER BY created_at DESC');
    ?>
    <header class="page-header"><div><span class="eyebrow">Access control</span><h1>System Users</h1></div></header>
    <section class="grid two">
        <form method="post" action="?page=save_user" class="panel form-grid">
            <h2><?= $edit ? 'Update User' : 'Create User' ?></h2>
            <input type="hidden" name="id" value="<?= e((string) ($edit['id'] ?? 0)) ?>">
            <label>Name<input name="name" value="<?= e($edit['name'] ?? '') ?>" required></label>
            <label>Email<input name="email" type="email" value="<?= e($edit['email'] ?? '') ?>" required></label>
            <label>Role
                <select name="role">
                    <?php foreach (['Admin','Armory Officer','Commanding Officer'] as $option): ?>
                        <option <?= ($edit['role'] ?? 'Armory Officer') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>Status
                <select name="status">
                    <?php foreach (['Active','Inactive'] as $option): ?>
                        <option <?= ($edit['status'] ?? 'Active') === $option ? 'selected' : '' ?>><?= e($option) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label class="full">Password<input name="password" type="password" placeholder="<?= $edit ? 'Leave blank to keep current password' : 'Default: changeme123' ?>"></label>
            <button type="submit"><?= $edit ? 'Save User' : 'Create User' ?></button>
        </form>
        <section class="panel">
            <h2>User Accounts</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                    <?php while ($row = $users->fetch_assoc()): ?>
                        <tr>
                            <td><?= e($row['name']) ?></td>
                            <td><?= e($row['email']) ?></td>
                            <td><?= e($row['role']) ?></td>
                            <td><span class="badge <?= $row['status'] === 'Active' ? 'ok' : 'warn' ?>"><?= e($row['status']) ?></span></td>
                            <td><a href="?page=users&edit=<?= e((string) $row['id']) ?>">Edit</a></td>
                        </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </section>
    </section>
    <?php
}

if ($page === 'audit') {
    $logs = db()->query("SELECT l.*, u.name
        FROM audit_logs l
        LEFT JOIN users u ON u.id = l.user_id
        ORDER BY l.created_at DESC
        LIMIT 200");
    ?>
    <header class="page-header"><div><span class="eyebrow">Accountability trail</span><h1>Audit Logs</h1></div></header>
    <section class="panel">
        <h2>Recent System Activity</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>User</th><th>Action</th><th>Details</th><th>IP</th></tr></thead>
                <tbody>
                <?php while ($row = $logs->fetch_assoc()): ?>
                    <tr>
                        <td><?= e($row['created_at']) ?></td>
                        <td><?= e($row['name'] ?? 'System') ?></td>
                        <td><?= e($row['action']) ?></td>
                        <td><?= e($row['details'] ?? '-') ?></td>
                        <td><?= e($row['ip_address'] ?? '-') ?></td>
                    </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </section>
    <?php
}

if ($page === 'reports') {
    $inventory = db()->query("SELECT condition_status, availability, COUNT(*) total FROM arms GROUP BY condition_status, availability ORDER BY condition_status");
    $overdue = db()->query("SELECT a.serial_no, p.full_name, i.expected_return_at
        FROM issues i
        JOIN arms a ON a.id = i.arm_id
        JOIN personnel p ON p.id = i.personnel_id
        WHERE i.returned_at IS NULL AND i.expected_return_at IS NOT NULL AND i.expected_return_at < NOW()
        ORDER BY i.expected_return_at");
    ?>
    <header class="page-header"><div><span class="eyebrow">Audit support</span><h1>Reports</h1></div><button onclick="window.print()" class="button">Print</button></header>
    <section class="grid two">
        <section class="panel">
            <h2>Inventory Summary</h2>
            <table><thead><tr><th>Condition</th><th>Availability</th><th>Total</th></tr></thead><tbody>
            <?php while ($row = $inventory->fetch_assoc()): ?>
                <tr><td><?= e($row['condition_status']) ?></td><td><?= e($row['availability']) ?></td><td><?= e((string) $row['total']) ?></td></tr>
            <?php endwhile; ?>
            </tbody></table>
        </section>
        <section class="panel">
            <h2>Overdue Returns</h2>
            <table><thead><tr><th>Serial</th><th>Personnel</th><th>Expected Return</th></tr></thead><tbody>
            <?php while ($row = $overdue->fetch_assoc()): ?>
                <tr><td><?= e($row['serial_no']) ?></td><td><?= e($row['full_name']) ?></td><td><?= e($row['expected_return_at']) ?></td></tr>
            <?php endwhile; ?>
            </tbody></table>
        </section>
    </section>
    <?php
}

if ($page === 'requirements') {
    $requirements = [
        'Authentication with default admin login and protected pages',
        'Dashboard showing total arms, available arms, issued arms, and open maintenance',
        'Arms inventory registration, editing, condition tracking, and availability tracking',
        'Personnel registration, editing, service number, rank, unit, phone, and status tracking',
        'Arm issuing to active personnel with purpose and expected return date',
        'Arm return workflow with return condition and remarks',
        'Automatic availability updates when arms are issued, returned, or maintained',
        'Maintenance recording with issue summary, action taken, status, and dates',
        'Armory location registration with officers in charge and notes',
        'System user management with roles and active/inactive status',
        'Audit log for login, inventory, issue, return, maintenance, user, and location activity',
        'Reports for inventory summary and overdue returns',
        'Printable reports through the browser print button',
        'MySQL database and tables are created automatically on first run',
        'Standalone SQL installer is available in database/mu_arms_management_system.sql',
        'Mzumbe University branded logo is included in the local assets folder',
        'Prepared statements and escaped output used to reduce SQL injection and XSS risk',
        'Responsive interface for desktop and mobile screens'
    ];
    ?>
    <header class="page-header"><div><span class="eyebrow">Completed scope</span><h1>System Requirements</h1></div></header>
    <section class="panel">
        <h2>Requirements Implemented</h2>
        <ul class="checklist">
            <?php foreach ($requirements as $item): ?>
                <li><span>OK</span><?= e($item) ?></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php
}

layout_end();
