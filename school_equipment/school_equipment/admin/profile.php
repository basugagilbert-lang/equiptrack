<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Admin profile';
$error = '';
$profileQuery = $pdo->prepare('SELECT full_name, email, two_factor_enabled FROM admins WHERE id=?');
$profileQuery->execute([(int)$_SESSION['admin_id']]);
$profile = $profileQuery->fetch();
$name = $profile['full_name'];
$email = $profile['email'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '';
    $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
    if ($name === '' || strlen($name) > 100) {
        $error = 'Full name is required and must be 100 characters or fewer.';
    } elseif (strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address (150 characters or fewer).';
    } else {
        $update = $pdo->prepare('UPDATE admins SET full_name=?, email=? WHERE id=?');
        $update->execute([$name, $email, (int)$_SESSION['admin_id']]);
        $_SESSION['admin_name'] = $name;
        $_SESSION['full_name'] = $name;
        flash('Admin profile updated.');
        redirect('profile.php');
    }
}

include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="form-card">
  <h2>Profile and password recovery</h2>
  <p class="muted">Keep a current email address on file to receive password reset links.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <label>Full name<input name="full_name" maxlength="100" required value="<?= e($name) ?>"></label>
    <label>Recovery email<input type="email" name="email" maxlength="150" required value="<?= e($email) ?>"></label>
    <div class="actions"><button class="btn">Save profile</button><a class="btn ghost" href="account.php">Change password</a></div>
  </form>
</section>
<section>
  <h2>Two-factor authentication</h2>
  <p>Status: <span class="tag <?= $profile['two_factor_enabled'] ? 'green' : 'amber' ?>"><?= $profile['two_factor_enabled'] ? 'Enabled' : 'Not enabled' ?></span></p>
  <a class="btn" href="2fa_setup.php"><?= $profile['two_factor_enabled'] ? 'Manage two-factor authentication' : 'Set up two-factor authentication' ?></a>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
