<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$_SERVER['REQUEST_METHOD'] = 'GET';
require_once __DIR__ . '/../includes/db.php';

$copyAdmins = $pdo->prepare(
    "SELECT username, password, full_name FROM users WHERE role='admin' AND active=1"
);
try {
    $copyAdmins->execute();
    $insertAdmin = $pdo->prepare(
        'INSERT IGNORE INTO admins (username, password_hash, full_name) VALUES (?, ?, ?)'
    );
    foreach ($copyAdmins->fetchAll() as $legacyAdmin) {
        $legacyHash = $legacyAdmin['password'];
        if (!password_get_info($legacyHash)['algo']) {
            $legacyHash = password_hash($legacyHash, PASSWORD_DEFAULT);
        }
        $insertAdmin->execute([$legacyAdmin['username'], $legacyHash, $legacyAdmin['full_name']]);
    }
} catch (PDOException $error) {
    fwrite(STDERR, "Could not initialize admin accounts. Import database/equiptrack_infinityfree.sql first.\n");
    exit(1);
}

$hasSuperAdmin = $pdo->query("SELECT id FROM admins WHERE role='super_admin' AND active=1 LIMIT 1")->fetchColumn();
if (!$hasSuperAdmin) {
    $promote = $pdo->query("SELECT id FROM admins WHERE role='admin' AND active=1 ORDER BY id LIMIT 1")->fetchColumn();
    if ($promote) {
        $pdo->prepare("UPDATE admins SET role='super_admin' WHERE id=?")->execute([(int)$promote]);
    }
}

$findDefault = $pdo->prepare('SELECT id FROM admins WHERE username=?');
$findDefault->execute(['admin']);
if (!$findDefault->fetchColumn()) {
    $hasAdminRoles = $pdo->query("SHOW COLUMNS FROM admins LIKE 'role'")->fetch();
    if ($hasAdminRoles) {
        $addDefault = $pdo->prepare(
            "INSERT INTO admins (username, password_hash, full_name, role, active, must_change_password)
             VALUES (?, ?, ?, 'super_admin', 1, 1)"
        );
    } else {
        $addDefault = $pdo->prepare(
            'INSERT INTO admins (username, password_hash, full_name) VALUES (?, ?, ?)'
        );
    }
    $addDefault->execute([
        'admin',
        '$2y$10$cJIQG3cBHi0EW4yGwqaU1OdKx5FwKFq.sDR5x4HOHsk6ZZuoKKiB2',
        'System Administrator',
    ]);
}

$sampleEquipment = [
    ['PRJ-001', 'LCD Projector', 'Audio-Visual', 5, 'AVR Room'],
    ['LAP-001', 'Laptop', 'Computing', 10, 'ICT Office'],
    ['EXT-001', 'Extension Cord (5m)', 'Electrical', 15, 'Storeroom'],
    ['SCI-001', 'Microscope', 'Laboratory', 8, 'Science Lab'],
    ['SPK-001', 'Portable Speaker', 'Audio-Visual', 4, 'AVR Room'],
    ['PE-001', 'Basketball', 'Sports', 12, 'PE Storage'],
];
$addEquipment = $pdo->prepare(
    'INSERT IGNORE INTO equipment (code, name, category, total_qty, available_qty, location) VALUES (?, ?, ?, ?, ?, ?)'
);
foreach ($sampleEquipment as $item) {
    $addEquipment->execute([$item[0], $item[1], $item[2], $item[3], $item[3], $item[4]]);
}

echo "Seed complete. Existing admin hashes were preserved; default admin was added if missing.\n";
