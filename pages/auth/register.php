<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/auth.php';
require_once $appRoot . '/includes/password_reset.php';
if (!empty($_SESSION['uid'])) redirect(home_for_role());
$error = ''; $v = ['id_number'=>'','name'=>'','grade_section'=>'','contact'=>'','username'=>'','email'=>'','birthday'=>''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($v as $k => $_) {
        $v[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : '';
    }
    $pw = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $confirm = isset($_POST['confirm']) && is_string($_POST['confirm']) ? $_POST['confirm'] : '';
    if ($v['id_number']==='' || strlen($v['id_number']) > 30 || $v['name']==='' || strlen($v['name']) > 100
        || $v['username']==='' || $v['email']==='') $error = 'ID number, full name, username, and email are required.';
    elseif (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $v['username'])) $error = 'Username must be 3-30 characters: letters, numbers, dot, dash or underscore.';
    elseif (strlen($v['email']) > 150 || !filter_var($v['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
    elseif (strlen($v['grade_section']) > 50 || strlen($v['contact']) > 50) $error = 'Course/section and contact must be 50 characters or fewer.';
    elseif ($v['birthday'] !== '' && !valid_birthday($v['birthday'])) $error = 'Enter a valid birthday that is not in the future.';
    elseif (!password_meets_policy('student', $pw)) $error = password_policy_message('student');
    elseif ($pw !== $confirm) $error = 'The two passwords do not match.';
    else {
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare('SELECT * FROM borrowers WHERE id_number=?'); $s->execute([$v['id_number']]); $b = $s->fetch();
            if ($b) {
                $taken = $pdo->prepare('SELECT COUNT(*) FROM users WHERE borrower_id=?'); $taken->execute([$b['id']]);
                if ($taken->fetchColumn() > 0) throw new Exception('This ID number already has an account. Try signing in.');
                if (strcasecmp($b['name'], $v['name']) !== 0) throw new Exception('This ID number is registered under a different name. Please see the property custodian.');
                $bid = $b['id'];   // custodian already added this student: link the account to it
                $pdo->prepare('UPDATE borrowers SET grade_section=?, contact=?, birthday=? WHERE id=?')
                    ->execute([
                        $v['grade_section'] ?: $b['grade_section'],
                        $v['contact'] ?: $b['contact'],
                        $bid,
                    ]);
            } else {
                $pdo->prepare("INSERT INTO borrowers (id_number,name,type,grade_section,contact,birthday) VALUES (?,?, 'Student', ?,?,?)")
                    ->execute([
                        $v['id_number'],
                        $v['name'],
                        $v['grade_section'],
                        $v['contact'],
                        $v['birthday'] !== '' ? $v['birthday'] : null,
                    ]);
                $bid = $pdo->lastInsertId();
            }
            $pdo->prepare("INSERT INTO users (username,password,full_name,role,borrower_id,email,must_change_password) VALUES (?,?,?,'student',?,?,0)")
                ->execute([$v['username'], password_hash($pw, PASSWORD_DEFAULT), $v['name'], $bid, $v['email']]);
            $pdo->commit();
            flash('Registration complete. You can sign in now.'); redirect('login.php');
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($ex->getCode() === '23000') {
                $error = 'That student ID or username is already in use.';
            } else {
                error_log('EquipTrack student registration failed: ' . $ex->getMessage());
                $error = 'The student account could not be created. Please try again.';
            }
        } catch (Exception $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $ex->getMessage();
        }
    }
}
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Student Registration | EquipTrack</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.2/font/bootstrap-icons.min.css">
<link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/style.css?v=<?= e(filemtime($appRoot . '/assets/style.css')) ?>">
<link rel="stylesheet" href="<?= e(rtrim(BASE_URL, '/')) ?>/assets/auth.css?v=<?= e(filemtime($appRoot . '/assets/auth.css')) ?>"></head>
<body class="login auth-page">
<div class="auth-layout">
<aside class="auth-side">
  <div class="auth-side-top"><a class="auth-home-link" href="index.php"><i class="bi bi-arrow-left" aria-hidden="true"></i> Home</a><a class="auth-brandbar" href="index.php"><span class="auth-brandmark">E</span><span><strong>EquipTrack</strong><small>School equipment system</small></span></a></div>
  <div class="auth-side-copy"><span class="auth-kicker">STUDENT REGISTRATION</span><h2>Create your account.</h2><p>Register once and start borrowing school equipment in minutes.</p>
    <ol class="auth-benefits"><li><span>1</span>Browse live equipment availability</li><li><span>2</span>Request items and track approvals</li><li><span>3</span>See due dates and borrowing history</li></ol>
  </div>
  <span class="auth-side-footer">&copy; <?= date('Y') ?> EquipTrack</span>
</aside>
<main class="auth-main">
<form method="post" class="login-box wide register-box auth-card" data-password-min-length="<?= PASSWORD_MIN_LENGTH ?>">
  <div class="auth-heading"><h1>Register</h1><p>Choose your role, then fill in your details.</p></div>
  <nav class="registration-roles" aria-label="Choose account role"><a class="active" href="register.php">Student</a><a href="register_instructor.php">Instructor</a><a href="register_staff.php">Staff</a></nav>
  <?php if ($error): ?><div class="alert err"><?= e($error) ?></div><?php endif; ?>
  <?= csrf_field() ?>
  <label>Student ID number<input name="id_number" required value="<?= e($v['id_number']) ?>"></label>
  <label>Full name<input name="name" required value="<?= e($v['name']) ?>"></label>
  <label>Course &amp; Section<input name="grade_section" maxlength="50" placeholder="e.g. BSIT- 303" value="<?= e($v['grade_section']) ?>"></label>
  <label>Contact number<input name="contact" value="<?= e($v['contact']) ?>"></label>
  <label>Email address<input type="email" name="email" maxlength="150" required value="<?= e($v['email']) ?>"></label>
  <label>Create Your Username<input name="username" required value="<?= e($v['username']) ?>"></label>
  <label>Password (6+ characters, uppercase, lowercase, and a number)
    <span class="register-password"><input id="student-password" type="password" name="password" minlength="<?= PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
      <button type="button" class="btn ghost password-toggle" data-password-toggle="student-password" data-password-label="password" aria-label="Show password"><i class="bi bi-eye" aria-hidden="true"></i><span class="toggle-text">Show</span></button></span>
  </label>
  <label>Confirm password
    <span class="register-password"><input id="student-confirm" type="password" name="confirm" minlength="<?= PASSWORD_MIN_LENGTH ?>" required autocomplete="new-password">
      <button type="button" class="btn ghost password-toggle" data-password-toggle="student-confirm" data-password-label="confirm password" aria-label="Show confirm password"><i class="bi bi-eye" aria-hidden="true"></i><span class="toggle-text">Show</span></button></span>
  </label>
  <button class="btn auth-submit">Create account <i class="bi bi-arrow-right" aria-hidden="true"></i></button>
  <small class="auth-bottom-link">Already registered? <a href="login.php">Log in</a></small>
</form></main></div><script src="assets/registration.js" defer></script><script src="<?= e(rtrim(BASE_URL, '/')) ?>/assets/theme.js" defer></script></body></html>
