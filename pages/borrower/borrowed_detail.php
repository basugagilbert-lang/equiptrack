<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php';
require_once $appRoot . '/includes/borrower.php';

$newAdmin = !empty($_SESSION['admin_id'])
    && in_array($_SESSION['role'] ?? '', ['admin', 'super_admin'], true);
if ($newAdmin) require_once $appRoot . '/includes/admin_auth.php';
$legacyAdmin = !empty($_SESSION['uid']) && is_admin();
$viewerType = $_SESSION['user_type'] ?? ($_SESSION['role'] ?? '');
$viewerId = 0;

if ($newAdmin) {
    $checkAdmin = $pdo->prepare('SELECT id FROM admins WHERE id=?');
    $checkAdmin->execute([(int)$_SESSION['admin_id']]);
    if (!$checkAdmin->fetchColumn()) redirect('index.php');
} elseif ($legacyAdmin) {
    require_login();
    $legacyAdmin = is_admin();
} elseif ($viewerType === 'student' && !empty($_SESSION['uid'])) {
    require_login();
    $viewerId = (int)($_SESSION['bid'] ?? 0);
} elseif (in_array($viewerType, ['instructor', 'staff'], true) && !empty($_SESSION['user_id'])) {
    $table = $viewerType === 'instructor' ? 'instructors' : 'staff';
    $account = $pdo->prepare("SELECT id, full_name, status FROM {$table} WHERE id=?");
    $account->execute([(int)$_SESSION['user_id']]);
    $borrowerAccount = $account->fetch();
    if (!$borrowerAccount || $borrowerAccount['status'] !== 'active') {
        unset($_SESSION['user_id'], $_SESSION['user_type'], $_SESSION['full_name']);
        flash('This borrower account is inactive. Contact an administrator.', 'err');
        redirect('index.php');
    }
    $viewerId = (int)$borrowerAccount['id'];
    $_SESSION['full_name'] = $borrowerAccount['full_name'];
} else {
    redirect('index.php');
}

$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT);
$record = null;
$message = '';
if ($id === false || $id < 1) {
    http_response_code(404);
    $message = 'Record not found.';
} else {
    $query = $pdo->prepare(
        "SELECT t.*, e.name AS equipment_name, e.code, e.category,
                COALESCE(approver_admin.full_name, approver.full_name) AS approved_by_name,
                COALESCE(rejecter_admin.full_name, rejecter.full_name) AS rejected_by_name
         FROM transactions t
         JOIN equipment e ON e.id=t.equipment_id
         LEFT JOIN users approver ON approver.id=t.approved_by
         LEFT JOIN admins approver_admin ON approver_admin.id=t.approved_by
         LEFT JOIN users rejecter ON rejecter.id=t.rejected_by
         LEFT JOIN admins rejecter_admin ON rejecter_admin.id=t.rejected_by
         WHERE t.id=?"
    );
    $query->execute([(int)$id]);
    $record = $query->fetch();
    if (!$record) {
        http_response_code(404);
        $message = 'Record not found.';
    } elseif (!$newAdmin && !$legacyAdmin &&
        ($record['borrower_type'] !== $viewerType || (int)$record['borrower_id'] !== $viewerId)) {
        http_response_code(403);
        $record = null;
        $message = 'Not allowed.';
    } else {
        $record['borrower'] = get_borrower($record['borrower_type'], $record['borrower_id']);
        if (!$record['borrower']) {
            http_response_code(404);
            $record = null;
            $message = 'Borrower record not found.';
        }
    }
}

$back = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : '';
$allowedBack = [
    'dashboard.php', 'transactions.php', 'my_items.php', 'reports.php',
    'borrower/dashboard.php', 'admin/dashboard.php', 'admin/requests.php',
    'admin/borrowed.php', 'admin/reports.php',
];
if (!in_array($back, $allowedBack, true)) {
    $back = $newAdmin ? 'admin/dashboard.php' : (in_array($viewerType, ['instructor', 'staff'], true) ? 'borrower/dashboard.php' : 'transactions.php');
}

if ($newAdmin) {
    $title = 'Borrowing Details';
    $adminPrefix = 'admin/';
    include $appRoot . '/includes/admin_header.php';
} elseif (in_array($viewerType, ['instructor', 'staff'], true)) {
    $title = 'Borrowing Details';
    $borrowerPrefix = 'borrower/';
    $borrowerAssetPrefix = 'assets/';
    $borrowerLogoutHref = 'logout.php';
    include $appRoot . '/includes/borrower_header.php';
} else {
    $title = 'Borrowing Details';
    include $appRoot . '/includes/header.php';
}
?>
<?php if ($message): ?>
<section><h2><?= e($message) ?></h2><a class="btn ghost" href="<?= e($back) ?>">Back</a></section>
<?php else:
    $overdue = $record['status'] === 'Borrowed' && $record['due_date'] < date('Y-m-d');
    $status = $record['status'] === 'Pending' ? 'Pending' : ($record['status'] === 'Rejected' ? 'Rejected' : ($record['status'] === 'Cancelled' ? 'Cancelled' : ($record['status'] === 'Returned' ? 'Returned' : ($overdue ? 'Overdue' : 'Approved / Borrowed'))));
    $statusClass = in_array($record['status'], ['Rejected', 'Cancelled'], true) || $overdue || ($record['status'] === 'Returned' && $record['return_condition'] !== 'Good')
        ? 'red' : ($record['status'] === 'Pending' ? 'amber' : 'green');
?>
<section>
  <h2><?= e($record['equipment_name']) ?></h2>
  <table>
    <tr><th>Equipment code</th><td><?= e($record['code']) ?></td></tr>
    <tr><th>Category</th><td><?= e($record['category']) ?></td></tr>
    <tr><th>Borrower type</th><td><?= e(borrower_label($record['borrower_type'])) ?></td></tr>
    <tr><th>Borrower</th><td><?= e($record['borrower']['full_name']) ?> (<?= e($record['borrower']['identifier']) ?><?= $record['borrower']['email'] ? ', ' . e($record['borrower']['email']) : '' ?>)</td></tr>
    <tr><th>Date requested</th><td><?= e($record['requested_at'] ?: '-') ?></td></tr>
    <tr><th>Date needed</th><td><?= e($record['date_needed'] ?: '-') ?><?= $record['time_needed'] ? ' ' . e(substr($record['time_needed'], 0, 5)) : '' ?></td></tr>
    <tr><th>Date borrowed</th><td><?= e(in_array($record['status'], ['Pending', 'Rejected', 'Cancelled'], true) ? '-' : $record['date_borrowed']) ?></td></tr>
    <tr><th>Due date</th><td><?= e($record['due_date']) ?></td></tr>
    <tr><th>Date returned</th><td><?= e($record['date_returned'] ?: '-') ?></td></tr>
    <tr><th>Purpose</th><td><?= e($record['purpose'] ?: $record['remarks'] ?: '-') ?></td></tr>
    <tr><th>Subject / class / room</th><td><?= e($record['subject_class'] ?: '-') ?></td></tr>
    <tr><th>Return condition</th><td><?= e($record['return_condition'] ?: '-') ?></td></tr>
    <tr><th>Approved by / at</th><td><?= e($record['approved_by_name'] ?: '-') ?><?= $record['approved_at'] ? ' / ' . e($record['approved_at']) : '' ?></td></tr>
    <tr><th>Rejected by / at</th><td><?= e($record['rejected_by_name'] ?: '-') ?><?= $record['rejected_at'] ? ' / ' . e($record['rejected_at']) : '' ?></td></tr>
    <tr><th>Status</th><td><span class="tag <?= e($statusClass) ?>"><?= e($status) ?></span><?php if ($record['rejection_reason']): ?><br><?= e($record['rejection_reason']) ?><?php endif; ?></td></tr>
    <tr><th>Quantity</th><td><?= (int)$record['qty'] ?></td></tr>
  </table>
  <div class="actions">
    <a class="btn ghost" href="<?= e($back) ?>">Back</a>
    <?php if ($newAdmin && $record['status'] === 'Borrowed'): ?>
    <form method="post" action="admin/borrowed.php" class="inline">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$record['id'] ?>">
      <input type="hidden" name="condition" value="Good"><button class="btn">Mark as Returned</button>
    </form>
    <?php elseif ($legacyAdmin && $record['status'] === 'Borrowed'): ?>
    <form method="post" action="transactions.php" class="inline">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$record['id'] ?>">
      <input type="hidden" name="condition" value="Good"><button class="btn">Mark as Returned</button>
    </form>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php
if ($newAdmin) include $appRoot . '/includes/admin_footer.php';
elseif (in_array($viewerType, ['instructor', 'staff'], true)) include $appRoot . '/includes/borrower_footer.php';
else include $appRoot . '/includes/footer.php';
?>
