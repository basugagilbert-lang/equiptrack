<?php
$borrowerPage = basename($_SERVER['PHP_SELF']);
$borrowerPrefix = $borrowerPrefix ?? '';
$borrowerAssetPrefix = $borrowerAssetPrefix ?? '../assets/';
$borrowerLogoutHref = $borrowerLogoutHref ?? '../logout.php';
$borrowerName = $_SESSION['full_name'] ?? 'Borrower';
$borrowerRole = borrower_label($_SESSION['user_type'] ?? '');
$borrowerInitial = function_exists('mb_substr') ? mb_strtoupper(mb_substr((string)$borrowerName, 0, 1, 'UTF-8'), 'UTF-8') : strtoupper(substr((string)$borrowerName, 0, 1));
$borrowerPendingQuery = $pdo->prepare("SELECT COUNT(*) FROM transactions WHERE borrower_type=? AND borrower_id=? AND status='Pending'");
$borrowerPendingQuery->execute([$borrowerType, (int)$borrowerUserId]);
$borrowerPendingCount = (int)$borrowerPendingQuery->fetchColumn();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Borrower') ?> | EquipTrack</title>
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e($borrowerAssetPrefix) ?>style.css?v=<?= e(filemtime(__DIR__ . '/../assets/style.css')) ?>">
  <script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script>
</head>
<body class="portal-body">
<div class="portal-shell">
  <aside class="portal-sidebar">
    <a class="portal-brand" href="<?= e($borrowerPrefix) ?>dashboard.php"><span class="portal-brand-mark">E</span><span>EquipTrack<small>BORROWER PORTAL</small></span></a>
    <nav class="portal-navigation" aria-label="Borrower navigation">
      <p class="portal-nav-label">Workspace</p>
      <a href="<?= e($borrowerPrefix) ?>dashboard.php"<?= $borrowerPage === 'dashboard.php' || $borrowerPage === 'borrowed_detail.php' ? ' class="active" aria-current="page"' : '' ?>><i class="bi bi-grid-1x2" aria-hidden="true"></i><span>Dashboard</span></a>
      <a href="<?= e($borrowerPrefix) ?>dashboard.php#available-equipment"<?= $borrowerPage === 'request.php' ? ' class="active"' : '' ?>><i class="bi bi-search" aria-hidden="true"></i><span>Browse equipment</span></a>
      <a href="<?= e($borrowerPrefix) ?>dashboard.php#pending-requests"><i class="bi bi-inbox" aria-hidden="true"></i><span>My Requests</span><?php if ($borrowerPendingCount > 0): ?><span class="portal-nav-badge"><?= $borrowerPendingCount ?></span><?php endif; ?></a>
      <p class="portal-nav-label">Account</p>
      <a href="<?= e($borrowerPrefix) ?>profile.php"<?= $borrowerPage === 'profile.php' ? ' class="active" aria-current="page"' : '' ?>><i class="bi bi-person-gear" aria-hidden="true"></i><span>My Profile</span></a>
    </nav>
    <div class="portal-sidebar-footer"><div class="portal-user"><span class="portal-avatar"><?= e($borrowerInitial) ?></span><span><strong><?= e($borrowerName) ?></strong><small><?= e($borrowerRole) ?></small></span></div><a class="portal-logout" href="<?= e($borrowerLogoutHref) ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Log out</span></a></div>
  </aside>
  <main class="portal-main">
    <header class="portal-topbar"><span><i class="bi bi-building" aria-hidden="true"></i> School Equipment Borrowing</span><span class="portal-role-chip"><?= e($borrowerRole) ?></span></header>
    <div class="portal-content">
      <?php $borrowerFlash = flash(); if ($borrowerFlash): ?><div class="alert <?= e($borrowerFlash[1]) ?>" role="status"><?= e($borrowerFlash[0]) ?></div><?php endif; ?>
