<?php
require_once __DIR__ . '/config.php';

$currentPage = basename($_SERVER['PHP_SELF']);
if ($currentPage === 'borrowed_detail.php') $currentPage = 'borrowed.php';
if ($currentPage === 'change_password.php') $currentPage = 'account.php';
$adminPrefix = $adminPrefix ?? '';
$siteBaseUrl = rtrim(BASE_URL, '/');
$adminPrefix = $siteBaseUrl . '/' . trim($adminPrefix !== '' ? $adminPrefix : 'admin', '/') . '/';
$adminAssetPrefix = $siteBaseUrl . '/assets/';
$adminLogoutHref = $siteBaseUrl . '/logout.php';
$adminCssVersion = filemtime(__DIR__ . '/../assets/style.css');
$flashMessage = flash();
$pendingCount = (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status='Pending'")->fetchColumn();
$pendingInstructorCount = (int)$pdo->query("SELECT COUNT(*) FROM instructors WHERE status='pending'")->fetchColumn();
$pendingStaffCount = (int)$pdo->query("SELECT COUNT(*) FROM staff WHERE status='pending'")->fetchColumn();
$adminNav = [
    ['group' => 'Overview', 'file' => 'dashboard.php', 'label' => 'Dashboard', 'icon' => 'bi-grid-1x2', 'count' => 0],
    ['group' => 'Management', 'file' => 'equipment.php', 'label' => 'Equipment', 'icon' => 'bi-pc-display-horizontal', 'count' => 0],
    ['group' => 'Management', 'file' => 'students.php', 'label' => 'Students', 'icon' => 'bi-mortarboard', 'count' => 0],
    ['group' => 'Management', 'file' => 'instructors.php', 'label' => 'Instructors', 'icon' => 'bi-person-workspace', 'count' => $pendingInstructorCount],
    ['group' => 'Management', 'file' => 'staff.php', 'label' => 'Staff', 'icon' => 'bi-person-badge', 'count' => $pendingStaffCount],
    ['group' => 'Management', 'file' => 'requests.php', 'label' => 'Requests', 'icon' => 'bi-inbox', 'count' => $pendingCount],
    ['group' => 'Management', 'file' => 'borrowed.php', 'label' => 'Borrowed items', 'icon' => 'bi-box-seam', 'count' => 0],
    ['group' => 'Insights', 'file' => 'reports.php', 'label' => 'Reports', 'icon' => 'bi-bar-chart', 'count' => 0],
    ['group' => 'Settings', 'file' => 'profile.php', 'label' => 'Profile', 'icon' => 'bi-person-gear', 'count' => 0],
    ['group' => 'Settings', 'file' => 'account.php', 'label' => 'Account security', 'icon' => 'bi-shield-lock', 'count' => 0],
    ['group' => 'Settings', 'file' => 'settings.php', 'label' => 'System settings', 'icon' => 'bi-sliders', 'count' => 0],
];
if (function_exists('is_super_admin') && is_super_admin()) {
    $adminNav[] = ['group' => 'Settings', 'file' => 'admins.php', 'label' => 'Administrators', 'icon' => 'bi-people', 'count' => 0];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Admin') ?> | EquipTrack</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e($adminAssetPrefix) ?>style.css?v=<?= e($adminCssVersion) ?>">
  <script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script>
</head>
<body class="admin-body">
<div class="admin-shell">
  <aside class="admin-sidebar">
    <a class="admin-brand" href="<?= e($adminPrefix) ?>dashboard.php"><span class="admin-brand-mark">E</span><span>EquipTrack<small>ADMIN CONSOLE</small></span></a>
    <nav aria-label="Admin navigation">
      <?php $lastNavGroup = ''; foreach ($adminNav as $navItem): ?>
      <?php if ($lastNavGroup !== $navItem['group']): ?><p class="admin-nav-label"><?= e($navItem['group']) ?></p><?php $lastNavGroup = $navItem['group']; endif; ?>
      <a href="<?= e($adminPrefix . $navItem['file']) ?>"<?= $currentPage === $navItem['file'] ? ' class="active" aria-current="page"' : '' ?>>
        <i class="bi <?= e($navItem['icon']) ?>" aria-hidden="true"></i><span><?= e($navItem['label']) ?></span>
        <?php if ($navItem['count'] > 0): ?><span class="admin-nav-badge"><?= (int)$navItem['count'] ?></span><?php endif; ?>
      </a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-sidebar-footer">
      <div class="admin-sidebar-user"><span class="admin-user-avatar"><?= e(function_exists('mb_substr') ? mb_strtoupper(mb_substr((string)($currentAdmin['full_name'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr((string)($currentAdmin['full_name'] ?? 'A'), 0, 1))) ?></span><span><strong><?= e($currentAdmin['full_name'] ?? 'Administrator') ?></strong><small><?= is_super_admin() ? 'Super administrator' : 'Administrator' ?></small></span></div>
      <a class="admin-nav-logout" href="<?= e($adminLogoutHref) ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a>
    </div>
  </aside>
  <main class="admin-main">
    <header class="admin-page-heading">
      <div><p class="admin-kicker">Borrow Smart, Track Easy, Return Responsibly</p><h1><?= e($title ?? 'Admin') ?></h1></div>
    </header>
    <?php if (!empty($mustChangePassword)): ?>
      <div class="alert warnbar" role="status">You must change your password before using the other pages.</div>
    <?php endif; ?>
    <?php if (!empty($requiresTwoFactorSetup)): ?>
      <div class="alert warnbar" role="status">You must set up 2FA first.</div>
    <?php endif; ?>
    <?php if ($flashMessage): ?><div class="alert <?= e($flashMessage[1]) ?>" role="status"><?= e($flashMessage[0]) ?></div><?php endif; ?>
