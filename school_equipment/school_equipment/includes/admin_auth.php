<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/password_reset.php';
auth_security_cleanup();

if (empty($_SESSION['admin_id']) || !in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'], true)) {
    redirect(rtrim(BASE_URL, '/') . '/index.php');
}

$adminQuery = $pdo->prepare(
    'SELECT id, full_name, role, active, locked_until, must_change_password, two_factor_enabled
     FROM admins WHERE id=?'
);
$adminQuery->execute([(int)$_SESSION['admin_id']]);
$currentAdmin = $adminQuery->fetch();
if (!$currentAdmin || !(int)$currentAdmin['active']
    || ($currentAdmin['locked_until'] !== null && strtotime($currentAdmin['locked_until']) > time())) {
    unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['role'], $_SESSION['user_id'], $_SESSION['user_type']);
    redirect(rtrim(BASE_URL, '/') . '/index.php');
}
$_SESSION['admin_name'] = $currentAdmin['full_name'];
$_SESSION['role'] = $currentAdmin['role'];

$adminPage = basename($_SERVER['SCRIPT_NAME']);
$adminAccessPages = ['account.php', 'change_password.php', '2fa_setup.php', '2fa_verify.php', 'logout.php'];
$mustChangePassword = (bool)$currentAdmin['must_change_password'];
$requiresTwoFactorSetup = false;
$requireTwoFactor = $pdo->prepare(
    "SELECT setting_value FROM settings WHERE setting_key='require_2fa_for_admins'"
);
$requireTwoFactor->execute();
$requiresTwoFactorSetup = $requireTwoFactor->fetchColumn() === '1'
    && !(int)$currentAdmin['two_factor_enabled'];
if ($mustChangePassword && $_SERVER['REQUEST_METHOD'] === 'POST'
    && !in_array($adminPage, $adminAccessPages, true)) {
    http_response_code(403);
    exit('You must change your password before submitting changes on this page.');
}
if ($requiresTwoFactorSetup && !in_array($adminPage, $adminAccessPages, true)) {
    redirect(rtrim(BASE_URL, '/') . '/admin/2fa_setup.php');
}

function is_super_admin() {
    return ($_SESSION['role'] ?? '') === 'super_admin';
}

function require_super_admin() {
    if (!is_super_admin()) {
        http_response_code(403);
        exit('Not allowed');
    }
}
