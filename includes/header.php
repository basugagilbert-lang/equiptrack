<?php
$page = basename($_SERVER['PHP_SELF']);
$f = flash();
$portalAdmin = is_admin();
$portalUserName = $_SESSION['name'] ?? 'Student';
$portalUserRole = $portalAdmin ? 'Administrator' : 'Student';
$portalInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr((string)$portalUserName, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr((string)$portalUserName, 0, 1));
$pendingApprovals = $portalAdmin ? (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status='Pending'")->fetchColumn() : 0;
$portalGroups = $portalAdmin ? [
    'Overview' => [['dashboard.php', 'Dashboard', 'bi-grid-1x2', 0]],
    'Equipment' => [['borrow.php', 'Issue equipment', 'bi-box-arrow-up-right', 0], ['approvals.php', 'Approvals', 'bi-inbox', $pendingApprovals], ['transactions.php', 'Transactions', 'bi-arrow-left-right', 0], ['equipment.php', 'Equipment', 'bi-pc-display-horizontal', 0]],
    'Directory' => [['borrowers.php', 'Borrowers', 'bi-people', 0], ['users.php', 'Users', 'bi-person-gear', 0], ['reports.php', 'Reports', 'bi-bar-chart', 0]],
    'Account' => [['account.php', 'My account', 'bi-shield-lock', 0]],
] : [
    'Workspace' => [['my_items.php', 'My items', 'bi-grid-1x2', 0], ['borrow.php', 'Browse equipment', 'bi-search', 0]],
    'Account' => [['account.php', 'My account', 'bi-person-gear', 0]],
];
?>
<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'EquipTrack') ?> | EquipTrack</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime(__DIR__ . '/../assets/style.css')) ?>">
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></head>
<body class="portal-body">
<div class="portal-shell">
  <aside class="portal-sidebar">
    <a class="portal-brand" href="<?= $portalAdmin ? 'dashboard.php' : 'my_items.php' ?>"><span class="portal-brand-mark">E</span><span>EquipTrack<small><?= $portalAdmin ? 'ADMIN CONSOLE' : 'STUDENT PORTAL' ?></small></span></a>
    <nav class="portal-navigation" aria-label="<?= $portalAdmin ? 'Administrator' : 'Student' ?> navigation">
      <?php foreach ($portalGroups as $group => $items): ?><p class="portal-nav-label"><?= e($group) ?></p>
        <?php foreach ($items as [$file, $label, $icon, $count]): $active = $page === $file || ($portalAdmin && $page === 'borrowed_detail.php' && $file === 'borrow.php') || (!$portalAdmin && $page === 'borrowed_detail.php' && $file === 'my_items.php'); ?>
        <a href="<?= e($file) ?>"<?= $active ? ' class="active" aria-current="page"' : '' ?>><i class="bi <?= e($icon) ?>" aria-hidden="true"></i><span><?= e($label) ?></span><?php if ($count > 0): ?><span class="portal-nav-badge"><?= (int)$count ?></span><?php endif; ?></a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <div class="portal-sidebar-footer"><div class="portal-user"><span class="portal-avatar"><?= e($portalInitial) ?></span><span><strong><?= e($portalUserName) ?></strong><small><?= e($portalUserRole) ?></small></span></div><a class="portal-logout" href="logout.php"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a></div>
  </aside>
  <main class="portal-main">
    <header class="portal-topbar"><span><i class="bi bi-building" aria-hidden="true"></i> School equipment borrowing</span><span class="portal-role-chip"><?= e($portalUserRole) ?></span></header>
    <div class="portal-content">
      <?php if ($f): ?><div class="alert <?= e($f[1]) ?>" role="status"><?= e($f[0]) ?></div><?php endif; ?>
