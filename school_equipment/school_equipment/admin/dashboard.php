<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Dashboard';

$stats = [
    'Equipment types' => (int)$pdo->query('SELECT COUNT(*) FROM equipment')->fetchColumn(),
    'Units available' => (int)$pdo->query('SELECT COALESCE(SUM(available_qty), 0) FROM equipment')->fetchColumn(),
    'Currently borrowed' => (int)$pdo->query("SELECT COALESCE(SUM(qty), 0) FROM transactions WHERE status='Borrowed'")->fetchColumn(),
    'Overdue records' => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status='Borrowed' AND due_date < CURDATE()")->fetchColumn(),
    'Pending requests' => (int)$pdo->query("SELECT COUNT(*) FROM transactions WHERE status='Pending'")->fetchColumn(),
];
$statusRows = $pdo->query(
    "SELECT CASE WHEN status='Borrowed' AND due_date < CURDATE() THEN 'Overdue' ELSE status END AS chart_status,
            COUNT(*) AS total
     FROM transactions
     GROUP BY chart_status"
)->fetchAll();
$statusLabels = ['Borrowed' => 'Active loans', 'Pending' => 'Pending', 'Returned' => 'Returned', 'Overdue' => 'Overdue', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled'];
$statusCounts = array_fill_keys(array_keys($statusLabels), 0);
foreach ($statusRows as $statusRow) {
    if (isset($statusCounts[$statusRow['chart_status']])) $statusCounts[$statusRow['chart_status']] = (int)$statusRow['total'];
}
$statusTotal = array_sum($statusCounts);
$monthlyRows = $pdo->query(
    "SELECT DATE_FORMAT(COALESCE(requested_at, date_borrowed), '%Y-%m') AS month_key, COUNT(*) AS total
     FROM transactions
     WHERE COALESCE(requested_at, date_borrowed) >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
     GROUP BY month_key"
)->fetchAll(PDO::FETCH_KEY_PAIR);
$currentMonth = new DateTimeImmutable('first day of this month');
$monthlyActivity = [];
$monthlyMax = 0;
for ($offset = 5; $offset >= 0; $offset--) {
    $month = $currentMonth->modify('-' . $offset . ' months');
    $value = (int)($monthlyRows[$month->format('Y-m')] ?? 0);
    $monthlyActivity[] = ['label' => $month->format('M'), 'value' => $value];
    $monthlyMax = max($monthlyMax, $value);
}
$borrowerTypes = ['student' => 'Student', 'instructor' => 'Instructor', 'staff' => 'Staff'];
$typeFilter = isset($_GET['borrower_type']) && is_string($_GET['borrower_type']) ? $_GET['borrower_type'] : '';
if (!isset($borrowerTypes[$typeFilter])) $typeFilter = '';
$recentSql =
    "SELECT t.id, t.qty, t.date_borrowed, t.requested_at, t.due_date, t.status, t.borrower_type,
            COALESCE(b.name, i.full_name, st.full_name) AS borrower_name,
            COALESCE(b.id_number, i.employee_id, st.employee_id) AS borrower_identifier,
            e.name AS equipment_name
     FROM transactions t
     JOIN equipment e ON e.id=t.equipment_id
     LEFT JOIN borrowers b ON t.borrower_type='student' AND b.id=t.borrower_id
     LEFT JOIN instructors i ON t.borrower_type='instructor' AND i.id=t.borrower_id
     LEFT JOIN staff st ON t.borrower_type='staff' AND st.id=t.borrower_id";
$recentParams = [];
if ($typeFilter !== '') {
    $recentSql .= ' WHERE t.borrower_type=?';
    $recentParams[] = $typeFilter;
}
$recentSql .= ' ORDER BY t.id DESC LIMIT 10';
$recentQuery = $pdo->prepare($recentSql);
$recentQuery->execute($recentParams);
$recent = $recentQuery->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<div class="admin-stat-grid">
  <?php foreach ($stats as $label => $value): ?>
    <div class="admin-stat <?= $label === 'Pending requests' ? 'primary' : ($label === 'Overdue records' && $value > 0 ? 'warning' : '') ?>">
      <strong><?= $value ?></strong><span><?= e($label) ?></span>
    </div>
  <?php endforeach; ?>
</div>
<div class="admin-chart-grid">
  <section class="admin-chart-card">
    <div class="admin-chart-heading"><div><h2>Borrowing status</h2><p>Current status across all transactions</p></div><span class="chart-heading-icon"><i class="bi bi-pie-chart" aria-hidden="true"></i></span></div>
    <div class="status-chart-layout">
      <div class="status-donut" role="img" aria-label="Transaction status distribution: <?= e(implode(', ', array_map(static fn($key, $value) => $statusLabels[$key] . ' ' . $value, array_keys($statusCounts), array_values($statusCounts)))) ?>">
        <svg viewBox="0 0 100 100" aria-hidden="true"><circle class="donut-track" cx="50" cy="50" r="40"></circle>
          <?php $chartOffset = 0; $chartCircumference = 251.33; foreach ($statusCounts as $status => $count): if ($count < 1 || $statusTotal < 1) continue; $segmentLength = $count / $statusTotal * $chartCircumference; ?>
          <circle class="donut-segment status-color-<?= e(strtolower($status)) ?>" cx="50" cy="50" r="40" stroke-dasharray="<?= number_format($segmentLength, 2, '.', '') ?> <?= number_format($chartCircumference - $segmentLength, 2, '.', '') ?>" stroke-dashoffset="<?= number_format(-$chartOffset, 2, '.', '') ?>"></circle>
          <?php $chartOffset += $segmentLength; endforeach; ?>
        </svg>
        <div class="donut-total"><strong><?= number_format($statusTotal) ?></strong><span>transactions</span></div>
      </div>
      <ul class="status-legend">
        <?php foreach ($statusCounts as $status => $count): ?><li><span class="legend-swatch status-color-<?= e(strtolower($status)) ?>"></span><span><?= e($statusLabels[$status]) ?></span><strong><?= number_format($count) ?></strong></li><?php endforeach; ?>
      </ul>
    </div>
  </section>
  <section class="admin-chart-card">
    <div class="admin-chart-heading"><div><h2>Monthly activity</h2><p>Requests and loans over the last six months</p></div><span class="chart-heading-icon"><i class="bi bi-bar-chart" aria-hidden="true"></i></span></div>
    <div class="activity-chart" role="img" aria-label="Monthly transaction counts for the last six months">
      <?php foreach ($monthlyActivity as $monthActivity): $barHeight = $monthlyMax > 0 ? max(4, (int)round($monthActivity['value'] / $monthlyMax * 100)) : 0; ?>
      <div class="activity-month"><div class="activity-bar-area"><span class="activity-value"><?= $monthActivity['value'] > 0 ? number_format($monthActivity['value']) : '' ?></span><span class="activity-bar" style="height:<?= $barHeight ?>%"></span></div><span class="activity-month-label"><?= e($monthActivity['label']) ?></span></div>
      <?php endforeach; ?>
    </div>
    <?php if ($monthlyMax === 0): ?><p class="chart-empty-note">No transaction activity recorded in this period.</p><?php endif; ?>
  </section>
</div>
<section>
  <div class="admin-section-title"><h2>Recent transactions</h2><a href="borrowed.php">View active borrowings</a></div>
  <form method="get" class="search">
    <select name="borrower_type"><option value="">All borrower types</option>
      <?php foreach ($borrowerTypes as $type => $label): ?><option value="<?= e($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button class="btn">Filter</button>
  </form>
  <div class="admin-table-wrap">
  <table>
    <tr><th>#</th><th>Equipment</th><th>Borrower type</th><th>Borrower</th><th>Qty</th><th>Requested / borrowed</th><th>Due</th><th>Status</th></tr>
    <?php foreach ($recent as $row):
        $overdue = $row['status'] === 'Borrowed' && $row['due_date'] < date('Y-m-d');
        $label = $overdue ? 'Overdue' : $row['status'];
        $class = $row['status'] === 'Pending' ? 'amber' : (($overdue || $row['status'] === 'Rejected') ? 'red' : 'green');
        $activityDate = in_array($row['status'], ['Pending', 'Rejected'], true)
            ? ($row['requested_at'] ?: $row['date_borrowed']) : $row['date_borrowed'];
    ?>
    <tr>
      <td><?= (int)$row['id'] ?></td><td><?= e($row['equipment_name']) ?></td>
      <td><span class="tag grey"><?= e($borrowerTypes[$row['borrower_type']] ?? 'Borrower') ?></span></td>
      <td><?= e($row['borrower_name'] ?? '-') ?><br><small class="muted"><?= e($row['borrower_identifier'] ?? '-') ?></small></td>
      <td><?= (int)$row['qty'] ?></td>
      <td><?= e($activityDate) ?></td><td><?= e($row['due_date']) ?></td>
      <td><span class="tag <?= e($class) ?>"><?= e($label) ?></span></td>
    </tr>
    <?php endforeach; if (!$recent): ?><tr><td colspan="8" class="muted">No transactions yet.</td></tr><?php endif; ?>
  </table>
  </div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
