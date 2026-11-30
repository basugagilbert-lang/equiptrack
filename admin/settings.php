<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Borrower Rules';
$types = ['student', 'instructor', 'staff'];
$labels = ['student' => 'Student', 'instructor' => 'Instructor', 'staff' => 'Staff'];
$registrationSettings = [
    'instructor_registration' => 'instructor_auto_approve',
    'staff_registration' => 'staff_auto_approve',
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (isset($registrationSettings[$action])) {
        $settingKey = $registrationSettings[$action];
        $autoApprove = isset($_POST[$settingKey]) && is_string($_POST[$settingKey])
            ? $_POST[$settingKey]
            : '';
        if (!in_array($autoApprove, ['0', '1'], true)) {
            $error = 'Choose a valid employee registration setting.';
        } else {
            $saveSetting = $pdo->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
            );
            $saveSetting->execute([$settingKey, $autoApprove]);
            flash(($settingKey === 'staff_auto_approve' ? 'Staff' : 'Instructor') . ' registration setting updated.');
            redirect('settings.php');
        }
    } elseif ($action === 'require_2fa') {
        require_super_admin();
        $required = isset($_POST['require_2fa_for_admins']) && is_string($_POST['require_2fa_for_admins'])
            ? $_POST['require_2fa_for_admins']
            : '';
        if (!in_array($required, ['0', '1'], true)) {
            $error = 'Choose a valid admin two-factor policy.';
        } else {
            $savePolicy = $pdo->prepare(
                'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
                 ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)'
            );
            $savePolicy->execute(['require_2fa_for_admins', $required]);
            flash('Admin two-factor policy updated.');
            redirect('settings.php');
        }
    } elseif ($action === 'rules') {
        $submitted = isset($_POST['rules']) && is_array($_POST['rules']) ? $_POST['rules'] : [];
        $validated = [];
        foreach ($types as $type) {
            $row = $submitted[$type] ?? null;
            if (!is_array($row)) {
                $error = 'Provide rules for each borrower type.';
                break;
            }
            $maxItems = isset($row['max_items_per_request']) ? filter_var($row['max_items_per_request'], FILTER_VALIDATE_INT) : false;
            $maxDays = isset($row['max_borrow_days']) ? filter_var($row['max_borrow_days'], FILTER_VALIDATE_INT) : false;
            $autoApprove = isset($row['auto_approve']) && is_string($row['auto_approve']) ? $row['auto_approve'] : '';
            if ($maxItems === false || $maxItems < 1 || $maxItems > 100 || $maxDays === false || $maxDays < 1 || $maxDays > 365 || !in_array($autoApprove, ['0', '1'], true)) {
                $error = 'Limits must be valid (1-100 items, 1-365 days) and auto-approve must be selected.';
                break;
            }
            $validated[$type] = [$maxItems, $maxDays, (int)$autoApprove];
        }
        if ($error === '') {
            try {
                $pdo->beginTransaction();
                $update = $pdo->prepare(
                    'UPDATE borrower_rules SET max_items_per_request=?, max_borrow_days=?, auto_approve=? WHERE borrower_type=?'
                );
                foreach ($validated as $type => $values) {
                    $update->execute([$values[0], $values[1], $values[2], $type]);
                    if ($update->rowCount() === 0) {
                        $exists = $pdo->prepare('SELECT borrower_type FROM borrower_rules WHERE borrower_type=?');
                        $exists->execute([$type]);
                        if (!$exists->fetchColumn()) throw new RuntimeException('Borrowing rules are not seeded. Run the borrower migration first.');
                    }
                }
                $pdo->commit();
                flash('Borrower rules updated.');
                redirect('settings.php');
            } catch (RuntimeException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = 'Borrower rules could not be saved.';
            }
        }
    } else {
        $error = 'Choose a valid settings action.';
    }
}

$rulesQuery = $pdo->query('SELECT borrower_type, max_items_per_request, max_borrow_days, auto_approve FROM borrower_rules');
$ruleRows = [];
foreach ($rulesQuery->fetchAll() as $row) $ruleRows[$row['borrower_type']] = $row;
$registrationSetting = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key='instructor_auto_approve'");
$registrationSetting->execute();
$instructorAutoApprove = $registrationSetting->fetchColumn() === '1';
$registrationSetting = $pdo->prepare("SELECT setting_value FROM settings WHERE setting_key='staff_auto_approve'");
$registrationSetting->execute();
$staffAutoApprove = $registrationSetting->fetchColumn() === '1';
$requireTwoFactorQuery = $pdo->prepare(
    "SELECT setting_value FROM settings WHERE setting_key='require_2fa_for_admins'"
);
$requireTwoFactorQuery->execute();
$requireTwoFactorForAdmins = $requireTwoFactorQuery->fetchColumn() === '1';
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section>
  <h2>Borrowing Limits and Approval Behavior</h2>
  <p class="muted">Auto-Approved Requests Deduct Available Stock Immediately. Other Requests Wait in the Requests Queue.</p>
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="rules">
    <div class="admin-table-wrap"><table>
      <tr><th>Borrower Type</th><th>Max Items per Request</th><th>Max Borrow Days</th><th>Auto-Approve</th></tr>
      <?php foreach ($types as $type): $rule = $ruleRows[$type] ?? null; ?>
      <tr>
        <td><?= e($labels[$type]) ?></td>
        <td><input type="number" name="rules[<?= e($type) ?>][max_items_per_request]" min="1" max="100" required value="<?= e($rule['max_items_per_request'] ?? '') ?>"></td>
        <td><input type="number" name="rules[<?= e($type) ?>][max_borrow_days]" min="1" max="365" required value="<?= e($rule['max_borrow_days'] ?? '') ?>"></td>
        <td><select name="rules[<?= e($type) ?>][auto_approve]" required>
          <option value="0" <?= isset($rule['auto_approve']) && !(int)$rule['auto_approve'] ? 'selected' : '' ?>>Admin approval</option>
          <option value="1" <?= isset($rule['auto_approve']) && (int)$rule['auto_approve'] ? 'selected' : '' ?>>Auto-approve</option>
        </select></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
    <div class="actions"><button class="btn">Save Rules</button></div>
  </form>
</section>
<section>
  <h2>Instructor Self-Registration</h2>
  <p class="muted">When Disabled, New Instructor Accounts Must Be Approved from Instructors. This Setting Is Separate from Auto-Approving Equipment Requests.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="instructor_registration">
    <input type="hidden" name="instructor_auto_approve" value="0">
    <label class="registration-setting">
      <input type="checkbox" name="instructor_auto_approve" value="1" <?= $instructorAutoApprove ? 'checked' : '' ?>>
      Automatically Approve New Instructor Accounts
    </label>
    <div class="actions"><button class="btn">Save Registration Setting</button></div>
  </form>
</section>
<section>
  <h2>Staff Self-Registration</h2>
  <p class="muted">When Disabled, New Staff Accounts Must Be Approved from Staff. This Setting Is Separate from Auto-Approving Equipment Requests.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="staff_registration">
    <input type="hidden" name="staff_auto_approve" value="0">
    <label class="registration-setting">
      <input type="checkbox" name="staff_auto_approve" value="1" <?= $staffAutoApprove ? 'checked' : '' ?>>
      Automatically Approve New Staff Accounts
    </label>
    <div class="actions"><button class="btn">Save Registration Setting</button></div>
  </form>
</section>
<?php if (is_super_admin()): ?>
<section>
  <h2>Admin Two-Factor Policy</h2>
  <p class="muted">When Enabled, Admins without Two-Factor Authentication Must Enroll before Using the Admin Console.</p>
  <form method="post" class="grid">
    <?= csrf_field() ?><input type="hidden" name="action" value="require_2fa">
    <input type="hidden" name="require_2fa_for_admins" value="0">
    <label class="registration-setting">
      <input type="checkbox" name="require_2fa_for_admins" value="1" <?= $requireTwoFactorForAdmins ? 'checked' : '' ?>>
      Require Two-Factor Authentication for All Admins
    </label>
    <div class="actions"><button class="btn">Save Admin Policy</button></div>
  </form>
</section>
<?php endif; ?>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
