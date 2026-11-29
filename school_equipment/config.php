<?php
require_once __DIR__ . '/includes/config.php';

date_default_timezone_set('Asia/Manila');
error_reporting(E_ALL);
ini_set('display_errors', APP_DEBUG ? '1' : '0');
ini_set('log_errors', '1');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$dbHost = $deploymentConfig['db_host'] ?? (getenv('EQUIPTRACK_DB_HOST') ?: 'localhost');
$dbPort = (int)($deploymentConfig['db_port'] ?? (getenv('EQUIPTRACK_DB_PORT') ?: 3306));
$dbName = $deploymentConfig['db_name'] ?? (getenv('EQUIPTRACK_DB_NAME') ?: 'school_equipment');
$dbUser = $deploymentConfig['db_user'] ?? (getenv('EQUIPTRACK_DB_USER') ?: 'root');
$dbPassword = $deploymentConfig['db_password'] ?? (getenv('EQUIPTRACK_DB_PASSWORD') ?: '');

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
} catch (PDOException $exception) {
    error_log('EquipTrack database connection failed: ' . $exception->getMessage());
    http_response_code(500);
    $message = 'Database connection failed. Check the EquipTrack database configuration.';
    if (APP_DEBUG) $message .= ' ' . $exception->getMessage();
    exit(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function csrf_field() {
    if (empty($_SESSION['t']) || !is_string($_SESSION['t'])) {
        $_SESSION['t'] = bin2hex(random_bytes(32));
    }
    return '<input type="hidden" name="_t" value="' . e($_SESSION['t']) . '">';
}

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $providedToken = isset($_POST['_t']) && is_string($_POST['_t']) ? $_POST['_t'] : '';
    if (empty($_SESSION['t']) || !is_string($_SESSION['t'])
        || !hash_equals($_SESSION['t'], $providedToken)) {
        http_response_code(400);
        exit('Invalid or expired form. Go back and try again.');
    }
}

function is_admin() {
    return in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'], true);
}

function require_login() {
    global $pdo;
    require_once __DIR__ . '/includes/auth.php';
    if (empty($_SESSION['uid'])) redirect('index.php');
    $query = $pdo->prepare('SELECT role, active, must_change_password FROM users WHERE id=?');
    $query->execute([(int)$_SESSION['uid']]);
    $user = $query->fetch();
    if (!$user || !(int)$user['active']) {
        $_SESSION = [];
        session_destroy();
        redirect('index.php');
    }
    $_SESSION['role'] = $user['role'];
    $redirectTo = password_change_redirect_for(
        $user['role'],
        (int)$user['must_change_password'],
        basename($_SERVER['SCRIPT_NAME'] ?? ''),
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_POST['action'] ?? ''
    );
    if ($redirectTo !== null) redirect($redirectTo);
}

function require_admin() {
    require_login();
    if (!is_admin()) {
        flash('That page is for admins only.', 'err');
        redirect('dashboard.php');
    }
}

function require_student() {
    require_login();
    if (is_admin()) redirect('dashboard.php');
}

function flash($message = null, $type = 'ok') {
    if ($message !== null) {
        $_SESSION['flash'] = [$message, $type];
        return null;
    }
    if (isset($_SESSION['flash']) && is_array($_SESSION['flash'])) {
        $stored = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $stored;
    }
    return null;
}

function redirect($url) {
    header('Location: ' . $url);
    exit;
}
