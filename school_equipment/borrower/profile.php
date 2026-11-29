<?php
require_once __DIR__ . '/../includes/borrower_auth.php';
require_once __DIR__ . '/../includes/password_reset.php';
$title = 'My Profile';
$type = $borrowerType;
$id = (int)$borrowerUserId;
$profile = get_borrower($type, $id);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if ($action === 'profile') {
        $name = isset($_POST['full_name']) && is_string($_POST['full_name']) ? trim($_POST['full_name']) : '';
        $department = isset($_POST['department']) && is_string($_POST['department']) ? trim($_POST['department']) : '';
        $position = isset($_POST['position']) && is_string($_POST['position']) ? trim($_POST['position']) : '';
        $email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
        $phone = isset($_POST['phone']) && is_string($_POST['phone']) ? trim($_POST['phone']) : '';
        if ($name === '' || strlen($name) > 100) {
            $error = 'Full name is required and must be 100 characters or fewer.';
        } elseif ($department === '' || strlen($department) > 100 || ($type === 'staff' && ($position === '' || strlen($position) > 100))) {
            $error = 'Enter a department' . ($type === 'staff' ? ' and position' : '') . ' within 100 characters.';
        } elseif (strlen($email) > 150 || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            $error = 'Enter a valid email address (150 characters or fewer).';
        } elseif (strlen($phone) > 20) {
            $error = 'Phone number must be 20 characters or fewer.';
        } else {
            try {
                if ($type === 'instructor') {
                    $update = $pdo->prepare('UPDATE instructors SET full_name=?, department=?, email=?, phone=? WHERE id=?');
                    $update->execute([$name, $department, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $id]);
                } else {
                    $update = $pdo->prepare('UPDATE staff SET full_name=?, office_department=?, position=?, email=?, phone=? WHERE id=?');
                    $update->execute([$name, $department, $position, $email !== '' ? $email : null, $phone !== '' ? $phone : null, $id]);
                }
                $_SESSION['full_name'] = $name;
                $_SESSION['name'] = $name;
                flash('Profile updated.');
                redirect('profile.php');
            } catch (PDOException $exception) {
                if (in_array($type, ['instructor', 'staff'], true) && $exception->getCode() === '23000') {
                    $error = 'That email address is already in use.';
                } else {
                    $error = 'Profile could not be saved. Please try again.';
                }
            }
        }
    } elseif ($action === 'password') {
        $current = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
        $password = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
        $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
        $table = $type === 'instructor' ? 'instructors' : 'staff';
        $hashQuery = $pdo->prepare("SELECT password_hash FROM {$table} WHERE id=?");
        $hashQuery->execute([$id]);
        $hash = $hashQuery->fetchColumn();
        if (!$hash || !password_verify($current, $hash)) {
            $error = 'Current password is incorrect.';
        } elseif (!password_meets_policy($type, $password)) {
            $error = password_policy_message($type);
        } elseif ($password !== $confirm) {
            $error = 'The new passwords do not match.';
        } else {
            $change = $pdo->prepare("UPDATE {$table} SET password_hash=?, must_change_password=0 WHERE id=?");
            $change->execute([password_hash($password, PASSWORD_DEFAULT), $id]);
            $borrowerAccount['must_change_password'] = 0;
            flash('Password changed successfully.');
            redirect('profile.php');
        }
    } else {
        $error = 'Choose a valid profile action.';
    }
}

$profile = get_borrower($type, $id);
include __DIR__ . '/../includes/borrower_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="form-card">
  <h2>Edit profile</h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="profile">
    <label>Employee ID<input value="<?= e($profile['identifier']) ?>" readonly></label>
    <label>Full name<input name="full_name" maxlength="100" required value="<?= e($profile['full_name']) ?>"></label>
    <label><?= $type === 'instructor' ? 'Department' : 'Office / department' ?><input name="department" maxlength="100" required value="<?= e($profile['department']) ?>"></label>
    <?php if ($type === 'staff'): ?><label>Position<input name="position" maxlength="100" required value="<?= e($profile['position']) ?>"></label><?php endif; ?>
    <label>Email<input type="email" name="email" maxlength="150" value="<?= e($profile['email']) ?>"></label>
    <label>Phone<input type="tel" name="phone" maxlength="20" value="<?= e($profile['phone']) ?>"></label>
    <div class="actions"><button class="btn">Save profile</button></div>
  </form>
</section>
<section class="form-card">
  <h2>Change password</h2>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="password">
    <label>Current password<input type="password" name="current_password" required autocomplete="current-password"></label>
    <label>New password (6+ characters, uppercase, lowercase, and a number)<input type="password" name="new_password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
    <label>Confirm new password<input type="password" name="confirm_password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password"></label>
    <div class="actions"><button class="btn">Change password</button></div>
  </form>
</section>
<?php include __DIR__ . '/../includes/borrower_footer.php'; ?>
