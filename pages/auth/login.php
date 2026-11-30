<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/auth.php';
require_once $appRoot . '/includes/admin_session.php';
$setupAdmins = $pdo->query('SELECT username, full_name, must_change_password FROM admins ORDER BY id')->fetchAll();
$firstAdminSetupAvailable = count($setupAdmins) === 0
    || (count($setupAdmins) === 1
        && $setupAdmins[0]['username'] === 'admin'
        && (int)$setupAdmins[0]['must_change_password'] === 1
        && in_array($setupAdmins[0]['full_name'], ['Property Custodian', 'System Administrator'], true));
if (!empty($_SESSION['admin_id']) && in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'], true)) redirect('admin/dashboard.php');
if (in_array($_SESSION['user_type'] ?? '', ['instructor', 'staff'], true) && !empty($_SESSION['user_id'])) redirect('borrower/dashboard.php');
if (!empty($_SESSION['uid'])) redirect(home_for_role());

$error = '';
$username = '';
$loginType = isset($_GET['login_type']) && is_string($_GET['login_type'])
    && in_array($_GET['login_type'], ['student', 'instructor', 'staff', 'admin'], true)
    ? $_GET['login_type']
    : 'student';
$validLoginType = true;
$loginIdLabel = $loginType === 'admin' ? 'Username' : (in_array($loginType, ['instructor', 'staff'], true) ? 'Employee ID' : 'Student ID');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedType = $_POST['login_type'] ?? '';
    $validLoginType = is_string($postedType) && in_array($postedType, ['student', 'instructor', 'staff', 'admin'], true);
    if ($validLoginType) $loginType = $postedType;
    $loginIdLabel = $loginType === 'admin' ? 'Username' : (in_array($loginType, ['instructor', 'staff'], true) ? 'Employee ID' : 'Student ID');
    $username = isset($_POST['username']) && is_string($_POST['username']) ? trim($_POST['username']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $failedAttempt = false;
    $adminFailureId = null;
    $now = time();
    $lockedUntil = (int)($_SESSION['login_locked_until'] ?? 0);

    if ($loginType !== 'admin' && $lockedUntil > $now) {
        $error = 'Too many failed sign-in attempts. Please wait ' . ($lockedUntil - $now) . ' seconds.';
    } else {
        if ($loginType !== 'admin' && $lockedUntil && $lockedUntil <= $now) {
            unset($_SESSION['login_locked_until'], $_SESSION['login_failures']);
        }
        if (!$validLoginType) {
            $error = 'Choose an account type to sign in.';
            $failedAttempt = true;
        } else {
            if ($loginType === 'admin') {
                try {
                    $st = $pdo->prepare(
                        'SELECT id, password_hash, full_name, role, active, failed_attempts,
                                locked_until, must_change_password, two_factor_enabled
                         FROM admins WHERE username=?'
                    );
                    $st->execute([$username]);
                    $u = $st->fetch();
                    $passwordMatches = $u
                        ? password_verify($password, $u['password_hash'])
                        : password_verify($password, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
                    if ($u && $u['locked_until'] !== null && strtotime($u['locked_until']) > time()) {
                        $error = 'Too many failed sign-in attempts. Please try again later.';
                    } elseif (!$u || !$passwordMatches) {
                        $error = 'Wrong username or password.';
                        $failedAttempt = true;
                        if ($u && (int)$u['active']) $adminFailureId = (int)$u['id'];
                    } elseif (!(int)$u['active']) {
                        $error = 'Account unavailable. Contact the administrator.';
                    } else {
                        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                            $rehash = $pdo->prepare('UPDATE admins SET password_hash=? WHERE id=?');
                            $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int)$u['id']]);
                        }
                        if ($u['locked_until'] !== null) admin_clear_failures((int)$u['id']);
                        if ((int)$u['two_factor_enabled'] && !admin_trusted_device_is_valid((int)$u['id'])) {
                            session_regenerate_id(true);
                            unset($_SESSION['uid'], $_SESSION['bid'], $_SESSION['admin_id'], $_SESSION['admin_name']);
                            $_SESSION['pending_admin_2fa'] = [
                                'admin_id' => (int)$u['id'],
                                'issued_at' => time(),
                            ];
                            redirect('admin/2fa_verify.php');
                        }
                        admin_finish_login($u);
                        redirect('admin/dashboard.php');
                    }
                } catch (PDOException $ex) {
                    $error = 'Admin sign-in is not configured. Import database/equiptrack_infinityfree.sql, then open setup_admin.php.';
                    $failedAttempt = true;
                }
            } elseif ($loginType === 'student') {
                $st = $pdo->prepare(
                    "SELECT u.*, b.id_number
                     FROM users u LEFT JOIN borrowers b ON b.id=u.borrower_id
                     WHERE u.role='student' AND (u.username=? OR b.id_number=?)
                     ORDER BY (b.id_number=?) DESC LIMIT 1"
                );
                $st->execute([$username, $username, $username]);
                $u = $st->fetch();
                if (!$u || !$u['active'] || !password_verify($password, $u['password'])) {
                    $error = 'Invalid ID or password.';
                    $failedAttempt = true;
                } else {
                    if (password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
                        $rehash = $pdo->prepare('UPDATE users SET password=? WHERE id=?');
                        $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int)$u['id']]);
                    }
                    session_regenerate_id(true);
                    unset($_SESSION['login_failures'], $_SESSION['login_locked_until'], $_SESSION['admin_id'], $_SESSION['admin_name']);
                    $_SESSION['user_id'] = (int)$u['id'];
                    $_SESSION['user_type'] = 'student';
                    $_SESSION['full_name'] = $u['full_name'];
                    $_SESSION['uid'] = (int)$u['id']; $_SESSION['name'] = $u['full_name'];
                    $_SESSION['role'] = 'student'; $_SESSION['bid'] = $u['borrower_id'];
                    redirect((int)$u['must_change_password'] ? 'account.php' : home_for_role());
                }
            } else {
                $table = $loginType === 'instructor' ? 'instructors' : 'staff';
                try {
                    $st = $pdo->prepare("SELECT id, password_hash, full_name, status, must_change_password FROM {$table} WHERE employee_id=?");
                    $st->execute([$username]);
                    $u = $st->fetch();
                    if (!$u || !password_verify($password, $u['password_hash'])) {
                        $error = 'Invalid ID or password.';
                        $failedAttempt = true;
                    } elseif (in_array($loginType, ['instructor', 'staff'], true) && $u['status'] === 'pending') {
                        $error = 'Your account is waiting for admin approval.';
                    } elseif ($u['status'] !== 'active') {
                        $error = 'Account unavailable. Contact the administrator.';
                    } else {
                        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                            $rehash = $pdo->prepare("UPDATE {$table} SET password_hash=? WHERE id=?");
                            $rehash->execute([password_hash($password, PASSWORD_DEFAULT), (int)$u['id']]);
                        }
                        session_regenerate_id(true);
                        unset($_SESSION['login_failures'], $_SESSION['login_locked_until'], $_SESSION['uid'], $_SESSION['bid'], $_SESSION['admin_id'], $_SESSION['admin_name']);
                        $_SESSION['user_id'] = (int)$u['id'];
                        $_SESSION['user_type'] = $loginType;
                        $_SESSION['full_name'] = $u['full_name'];
                        $_SESSION['name'] = $u['full_name'];
                        $_SESSION['role'] = $loginType;
                        redirect((int)$u['must_change_password'] ? 'borrower/profile.php' : 'borrower/dashboard.php');
                    }
                } catch (PDOException $ex) {
                    $error = 'Instructor and staff sign-in is unavailable until the borrower migration is installed.';
                    $failedAttempt = true;
                }
            }
        }
        if ($failedAttempt) {
            if ($adminFailureId !== null) {
                admin_record_failure($adminFailureId);
            } else {
                $failures = (int)($_SESSION['login_failures'] ?? 0) + 1;
                if ($failures >= 5) {
                    $_SESSION['login_locked_until'] = time() + 30;
                    unset($_SESSION['login_failures']);
                } else {
                    $_SESSION['login_failures'] = $failures;
                }
            }
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in | EquipTrack</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
<link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/auth.css?v=<?= e(filemtime($appRoot . '/assets/auth.css')) ?>"></head>
<body class="login auth-page">
<div class="auth-layout">
<aside class="auth-side">
  <div class="auth-side-top"><a class="auth-home-link" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Home</a><a class="auth-brandbar" href="index.php"><span class="auth-brandmark">E</span><span><strong>EquipTrack</strong><small>School equipment system</small></span></a></div>
  <div class="auth-side-copy"><span class="auth-kicker">ACCOUNT ACCESS</span><h2>Welcome back.</h2><p>Log in to request equipment, check approvals, and manage returns.</p>
    <ol class="auth-benefits"><li><span>1</span>Browse live equipment availability</li><li><span>2</span>Request items and track approvals</li><li><span>3</span>See due dates and borrowing history</li></ol>
  </div>
  <span class="auth-side-footer">&copy; <?= date('Y') ?> EquipTrack</span>
</aside>
<main class="auth-main">
<form method="post" class="login-box auth-card <?= $loginType === 'admin' ? 'admin-mode' : '' ?>">
  <div class="auth-heading"><h1>Log In</h1><p>Use Your School Account to Continue.</p></div>
  <?php if (($f = flash())): ?><div class="alert <?= e($f[1]) ?>"><?= e($f[0]) ?></div><?php endif; ?>
  <?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
  <div class="login-tabs" role="tablist" aria-label="Choose account type">
    <button type="button" role="tab" id="student-tab" aria-controls="login-panel" aria-selected="<?= $loginType === 'student' ? 'true' : 'false' ?>" tabindex="<?= $loginType === 'student' ? '0' : '-1' ?>" data-login-type="student"><i class="bi bi-mortarboard" aria-hidden="true"></i> Student</button>
    <button type="button" role="tab" id="instructor-tab" aria-controls="login-panel" aria-selected="<?= $loginType === 'instructor' ? 'true' : 'false' ?>" tabindex="<?= $loginType === 'instructor' ? '0' : '-1' ?>" data-login-type="instructor"><i class="bi bi-person-workspace" aria-hidden="true"></i> Instructor</button>
    <button type="button" role="tab" id="staff-tab" aria-controls="login-panel" aria-selected="<?= $loginType === 'staff' ? 'true' : 'false' ?>" tabindex="<?= $loginType === 'staff' ? '0' : '-1' ?>" data-login-type="staff"><i class="bi bi-person-badge" aria-hidden="true"></i> Staff</button>
    <button type="button" role="tab" id="admin-tab" aria-controls="login-panel" aria-selected="<?= $loginType === 'admin' ? 'true' : 'false' ?>" tabindex="<?= $loginType === 'admin' ? '0' : '-1' ?>" data-login-type="admin"><i class="bi bi-shield-lock" aria-hidden="true"></i> Admin</button>
  </div>
  <?= csrf_field() ?>
  <input type="hidden" name="login_type" id="login-type" value="<?= e($loginType) ?>">
  <div id="login-panel" role="tabpanel" aria-labelledby="<?= $loginType ?>-tab">
    <label><span class="auth-label"><i class="bi bi-person" aria-hidden="true"></i><span id="login-id-label"><?= e($loginIdLabel) ?></span></span><input id="username" name="username" required autofocus autocomplete="username" value="<?= e($username) ?>"></label>
    <label><span class="auth-label"><i class="bi bi-lock" aria-hidden="true"></i>Password</span><input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn auth-submit" id="login-submit">Sign in as <?= e(ucfirst($loginType)) ?> <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
    <div id="student-registration" <?= $loginType !== 'student' ? 'hidden' : '' ?>>
      <small>First time using EquipTrack? <a href="register.php">Create a Student Account</a></small>
    </div>
    <div id="instructor-registration" <?= $loginType !== 'instructor' ? 'hidden' : '' ?>>
      <small>No account yet? <a href="register_instructor.php">Create an Instructor Account</a></small>
    </div>
    <div id="staff-registration" <?= $loginType !== 'staff' ? 'hidden' : '' ?>>
      <small>No account yet? <a href="register_staff.php">Create a Staff Account</a></small>
    </div>
    <?php if ($loginType === 'admin' && $firstAdminSetupAvailable): ?><small><a href="setup_admin.php">Set up the first administrator account</a></small><?php endif; ?>
    <small class="forgot-link" id="forgot-password-link-container" <?= $loginType === 'admin' ? 'hidden' : '' ?>><a id="forgot-password-link" href="forgot_password.php?role=<?= e($loginType) ?>"><i class="bi bi-question-circle" aria-hidden="true"></i> Forgot password?</a></small>
  </div>
</form>
</main>
</div>
<script>
document.addEventListener('DOMContentLoaded', () => {
const loginTabs = Array.from(document.querySelectorAll('.login-tabs [role="tab"]'));
const loginForm = document.querySelector('.login-box');
const loginTypeInput = document.getElementById('login-type');
const loginPanel = document.getElementById('login-panel');
const loginIdLabel = document.getElementById('login-id-label');
const loginSubmit = document.getElementById('login-submit');
const registrationLinks = {
  student: document.getElementById('student-registration'),
  instructor: document.getElementById('instructor-registration'),
  staff: document.getElementById('staff-registration')
};
const forgotPasswordLink = document.getElementById('forgot-password-link');
const forgotPasswordContainer = document.getElementById('forgot-password-link-container');
if (!loginForm || !loginTypeInput || !loginPanel || !loginIdLabel || !loginSubmit || !forgotPasswordLink || !forgotPasswordContainer) return;
loginSubmit.addEventListener('click', () => {
  loginSubmit.classList.remove('login-clicked');
  void loginSubmit.offsetWidth;
  loginSubmit.classList.add('login-clicked');
  window.setTimeout(() => loginSubmit.classList.remove('login-clicked'), 420);
});
loginForm.addEventListener('submit', event => {
  if (loginForm.dataset.animationComplete === 'true') return;
  event.preventDefault();
  loginSubmit.classList.add('login-submitting');
  loginSubmit.disabled = true;
  loginSubmit.setAttribute('aria-busy', 'true');
  loginSubmit.innerHTML = 'Signing in <i class="bi bi-arrow-repeat" aria-hidden="true"></i>';
  window.setTimeout(() => {
    loginForm.dataset.animationComplete = 'true';
    loginForm.requestSubmit();
  }, 500);
});
function selectLoginType(type) {
  const isAdmin = type === 'admin';
  const labels = { student: 'Student ID', instructor: 'Employee ID', staff: 'Employee ID', admin: 'Username' };
  loginTabs.forEach(tab => {
    const selected = tab.dataset.loginType === type;
    tab.setAttribute('aria-selected', selected ? 'true' : 'false');
    tab.tabIndex = selected ? 0 : -1;
  });
  loginTypeInput.value = type;
  loginPanel.setAttribute('aria-labelledby', type + '-tab');
  loginIdLabel.textContent = labels[type];
  loginSubmit.childNodes[0].nodeValue = 'Sign in as ' + type.charAt(0).toUpperCase() + type.slice(1) + ' ';
  if (registrationLinks.student) registrationLinks.student.hidden = type !== 'student';
  if (registrationLinks.instructor) registrationLinks.instructor.hidden = type !== 'instructor';
  if (registrationLinks.staff) registrationLinks.staff.hidden = type !== 'staff';
  forgotPasswordContainer.hidden = isAdmin;
  forgotPasswordLink.href = 'forgot_password.php?role=' + encodeURIComponent(type);
  loginForm.classList.toggle('admin-mode', isAdmin);
  const username = document.getElementById('username');
  if (username) username.focus();
}
loginTabs.forEach((tab, index) => {
  const type = tab.dataset.loginType;
  if (!type) return;
  tab.addEventListener('click', () => selectLoginType(type));
  tab.addEventListener('keydown', event => {
    let nextIndex = index;
    if (event.key === 'ArrowRight') nextIndex = (index + 1) % loginTabs.length;
    else if (event.key === 'ArrowLeft') nextIndex = (index + loginTabs.length - 1) % loginTabs.length;
    else if (event.key === 'Home') nextIndex = 0;
    else if (event.key === 'End') nextIndex = loginTabs.length - 1;
    else return;
    event.preventDefault();
    const nextType = loginTabs[nextIndex] && loginTabs[nextIndex].dataset.loginType;
    if (nextType) selectLoginType(nextType);
  });
});
});
</script>
<script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body></html>
