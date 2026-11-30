<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/auth.php';
if (!empty($_SESSION['admin_id']) && in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'], true)) redirect('admin/dashboard.php');
if (in_array($_SESSION['user_type'] ?? '', ['instructor', 'staff'], true) && !empty($_SESSION['user_id'])) redirect('borrower/dashboard.php');
if (!empty($_SESSION['uid'])) redirect(home_for_role());
$landingStats = $pdo->query(
    "SELECT (SELECT COUNT(*) FROM equipment) AS equipment_types,
            (SELECT COUNT(*) FROM transactions WHERE status='Borrowed') AS active_loans,
            (SELECT COUNT(*) FROM transactions WHERE status='Pending') AS pending_requests,
            (SELECT COUNT(*) FROM transactions WHERE status='Returned' AND date_returned IS NOT NULL AND date_returned <= due_date) AS on_time_returns"
)->fetch();
$equipmentPreview = $pdo->query(
    'SELECT name, code, available_qty, location FROM equipment ORDER BY available_qty DESC, name ASC LIMIT 3'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="description" content="EquipTrack helps students and campus teams request, manage, and track school equipment.">
  <title>EquipTrack | School Equipment Management</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-sRIl4kxILFvY47J16cr9ZwB07vP4J8+LH7qKQnuqkuIAvNWLzeN8tE5YBujZqJLB" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/landing.css?v=<?= e(filemtime(__DIR__ . '/assets/landing.css')) ?>">
</head>
<body id="top" class="landing-page">
<header class="site-header">
  <a class="brand" href="index.php" aria-label="EquipTrack home"><span class="brand-mark">E</span><span>EquipTrack<small>SCHOOL EQUIPMENT SYSTEM</small></span></a>
  <button class="mobile-nav-toggle" type="button" aria-controls="landing-navigation" aria-expanded="false" aria-label="Open navigation"><i class="bi bi-list" aria-hidden="true"></i></button>
  <nav id="landing-navigation" aria-label="Main navigation">
    <a class="nav-home" href="index.php">Home</a><a href="#features">Features</a><a href="about.php#system-proposal"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> Proposal</a><a href="#how-it-works">How it works</a><a href="about.php">About</a>
    <details class="register-menu"><summary>Register <i class="bi bi-chevron-down" aria-hidden="true"></i></summary><div class="register-options"><a href="register.php">Student Account</a><a href="register_instructor.php">Instructor Account</a><a href="register_staff.php">Staff Account</a></div></details>
    <a class="nav-login" href="login.php">Log in</a>
  </nav>
</header>
<main>
  <section class="hero">
    <div class="hero-copy">
      <p class="eyebrow hero-pill">School Equipment Management</p>
      <h1>Borrow with care.<br>Return with <em>pride.</em></h1>
      <p class="hero-intro">Students, Instructors, and Staff can request equipment in minutes. Administrators manage approvals, inventory, and returns in one place.</p>
      <div class="hero-actions"><a class="button button-dark btn" href="login.php">Log In to EquipTrack <i class="bi bi-arrow-right" aria-hidden="true"></i></a><a class="text-link" href="register.php">Create a Student Account <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div>
      <div class="trust-line"><span class="trust-rule"></span><span>Requests &nbsp; / &nbsp; Inventory &nbsp; / &nbsp; Borrowing History</span></div>
    </div>
    <div class="hero-art" aria-label="EquipTrack borrower workspace preview">
      <div class="product-panel">
        <div class="product-panel-header"><span class="panel-brand"><b>E</b> EquipTrack</span><span class="preview-label">AVAILABLE EQUIPMENT</span></div>
        <div class="panel-title"><div><span class="panel-kicker">EQUIPMENT CATALOG</span><h2>Available Now</h2></div><a class="catalog-link" href="login.php">Browse <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div>
        <div class="panel-table-head"><span>EQUIPMENT</span><span>CODE</span><span>IN STOCK</span></div>
        <?php if ($equipmentPreview): foreach ($equipmentPreview as $index => $item): ?>
          <div class="panel-table-row"><span class="equipment-cell"><i class="equipment-icon bi <?= ['bi-camera-video', 'bi-laptop', 'bi-speaker'][$index % 3] ?>" aria-hidden="true"></i><span><b><?= e($item['name']) ?></b><small><?= e($item['location'] ?: 'School equipment') ?></small></span></span><span class="panel-code"><?= e($item['code']) ?></span><span><i class="stock-status <?= (int)$item['available_qty'] > 0 ? '' : 'stock-empty' ?>"><?= (int)$item['available_qty'] > 0 ? ((int)$item['available_qty'] . ' available') : 'Out of stock' ?></i></span></div>
        <?php endforeach; else: ?>
          <div class="panel-empty"><i class="bi bi-inboxes" aria-hidden="true"></i><span>No equipment has been added to the catalog yet.</span></div>
        <?php endif; ?>
        <div class="panel-foot"><span><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Availability changes as requests are processed</span><span>Live Catalog</span></div>
      </div>
    </div>
  </section>
  <section class="stats-strip" aria-label="EquipTrack activity summary">
    <div><strong><?= number_format((int)$landingStats['equipment_types']) ?></strong><span>Equipment Types</span></div>
    <div><strong><?= number_format((int)$landingStats['active_loans']) ?></strong><span>Active Loans</span></div>
    <div><strong><?= number_format((int)$landingStats['pending_requests']) ?></strong><span>Pending Requests</span></div>
    <div><strong><?= number_format((int)$landingStats['on_time_returns']) ?></strong><span>On-Time Returns</span></div>
  </section>
  <section class="process-section" id="how-it-works">
    <div class="center-heading"><p class="eyebrow">HOW IT WORKS</p><h2>A Clear Borrowing Process</h2></div>
    <div class="process-grid">
      <article class="process-step"><span class="process-number">01</span><span class="process-icon"><i class="bi bi-search" aria-hidden="true"></i></span><h3>Browse Equipment</h3><p>Check what is in stock before you make a request.</p></article>
      <article class="process-step"><span class="process-number">02</span><span class="process-icon process-icon-yellow"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span><h3>Request an Item</h3><p>Submit the dates and details needed for your request.</p></article>
      <article class="process-step"><span class="process-number">03</span><span class="process-icon process-icon-dark"><i class="bi bi-arrow-return-left" aria-hidden="true"></i></span><h3>Return and Review</h3><p>Track due dates, request status, and borrowing history.</p></article>
    </div>
  </section>
  <section class="features" id="features">
    <div class="section-heading"><div><p class="eyebrow">FEATURES</p><h2>Everything In One Shared System</h2></div><p>Tools for borrowers and administrators to keep school equipment organized and accountable.</p></div>
    <div class="feature-grid">
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-search" aria-hidden="true"></i></div><h3>Live Availability</h3><p>See what is in stock before you request it.</p></article>
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-check2" aria-hidden="true"></i></div><h3>Request Approvals</h3><p>Administrators can approve or decline equipment requests.</p></article>
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-clock" aria-hidden="true"></i></div><h3>Due-Date Tracking</h3><p>Keep deadlines and overdue items visible.</p></article>
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-pc-display-horizontal" aria-hidden="true"></i></div><h3>Inventory Control</h3><p>Add, edit, and monitor equipment and stock levels.</p></article>
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-people" aria-hidden="true"></i></div><h3>Borrower Accounts</h3><p>Separate access for students, instructors, and staff.</p></article>
      <article class="feature-card"><div class="feature-icon"><i class="bi bi-journal-text" aria-hidden="true"></i></div><h3>Transaction History</h3><p>Review records from request approval through return.</p></article>
    </div>
  </section>
  <section class="role-section">
    <div class="section-heading role-heading"><div><p class="eyebrow">BUILT FOR CAMPUS WORKFLOWS</p><h2>One System. Clear Responsibilities.</h2></div></div>
    <div class="role-grid">
      <article class="role-card role-borrower"><p>STUDENTS, INSTRUCTORS &amp; STAFF</p><h3>Request and Track Items</h3><span>Browse equipment and follow your requests from your dashboard.</span><a href="login.php">Borrower Sign In <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
      <article class="role-card role-admin"><p>EQUIPMENT ADMINISTRATORS</p><h3>Review and Manage</h3><span>Process requests, maintain inventory, and record returns.</span><a href="login.php?login_type=admin">Administrator Sign In <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
      <article class="role-card role-history"><p>RECORDS &amp; FOLLOW-UP</p><h3>Keep Borrowing Visible</h3><span>Use due dates and transaction history for follow-up.</span><a href="#how-it-works">See the Process <i class="bi bi-arrow-right" aria-hidden="true"></i></a></article>
    </div>
  </section>
  <section class="access-section"><div><p class="eyebrow">GET STARTED</p><h2>Ready to Manage Your Next Equipment Request?</h2><p>Sign in or create an account to start borrowing.</p></div><div class="access-actions"><a class="button button-yellow" href="login.php">Log In <i class="bi bi-arrow-right" aria-hidden="true"></i></a><details class="register-menu access-register"><summary>Create Account <i class="bi bi-chevron-down" aria-hidden="true"></i></summary><div class="register-options"><a href="register.php">Student Account</a><a href="register_instructor.php">Instructor Account</a><a href="register_staff.php">Staff Account</a></div></details></div></section>
</main>
<footer class="site-footer">
  <div class="footer-main">
    <div class="footer-identity"><a class="footer-brand" href="index.php"><span class="brand-mark">E</span><span>EquipTrack<small>School equipment system</small></span></a><p>A shared place to request equipment and manage campus borrowing records.</p></div>
    <div class="footer-link-group"><h2>Explore</h2><a href="index.php">Home</a><a href="#features">Features</a><a href="#how-it-works">How it works</a><a href="about.php">Student profile</a></div>
    <div class="footer-link-group"><h2>Accounts</h2><a href="register.php">Student Registration</a><a href="register_instructor.php">Instructor Registration</a><a href="register_staff.php">Staff Registration</a><a href="login.php">Log In</a></div>
    <div class="footer-link-group"><h2>Follow us</h2><a href="https://www.instagram.com/kupidoqt" target="_blank" rel="noopener noreferrer"><i class="bi bi-instagram" aria-hidden="true"></i> Instagram</a><a href="https://www.facebook.com/gilbertgaviolabasuga172003" target="_blank" rel="noopener noreferrer"><i class="bi bi-facebook" aria-hidden="true"></i> Facebook</a><a href="https://github.com/basugagilbert-lang/equiptrack" target="_blank" rel="noopener noreferrer"><i class="bi bi-github" aria-hidden="true"></i> GitHub</a></div>
  </div>
  <div class="footer-bottom"><span>&copy; <?= date('Y') ?> EquipTrack</span><span>School equipment borrowing and tracking</span><a href="#top" onclick="window.scrollTo({top:0,behavior:'smooth'});return false;">Back to top <i class="bi bi-arrow-up" aria-hidden="true"></i></a></div>
</footer>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js?v=2" defer></script>
</body>
</html>
