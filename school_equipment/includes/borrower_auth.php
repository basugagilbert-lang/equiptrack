<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/borrower.php';
require_once __DIR__ . '/auth.php';

$borrowerType = $_SESSION['user_type'] ?? '';
$borrowerUserId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
if (!in_array($borrowerType, ['instructor', 'staff'], true) || $borrowerUserId === false || $borrowerUserId < 1) {
    redirect('../index.php');
}

$table = $borrowerType === 'instructor' ? 'instructors' : 'staff';
$accountQuery = $pdo->prepare("SELECT id, full_name, status, must_change_password FROM {$table} WHERE id=?");
$accountQuery->execute([(int)$borrowerUserId]);
$borrowerAccount = $accountQuery->fetch();
if (!$borrowerAccount || $borrowerAccount['status'] !== 'active') {
    unset($_SESSION['user_id'], $_SESSION['user_type'], $_SESSION['full_name']);
    flash('This borrower account is inactive. Contact an administrator.', 'err');
    redirect('../index.php');
}

$_SESSION['full_name'] = $borrowerAccount['full_name'];
$redirectTo = password_change_redirect_for(
    $borrowerType,
    (int)$borrowerAccount['must_change_password'],
    basename($_SERVER['SCRIPT_NAME'] ?? ''),
    $_SERVER['REQUEST_METHOD'] ?? 'GET',
    $_POST['action'] ?? ''
);
if ($redirectTo !== null) redirect($redirectTo);
