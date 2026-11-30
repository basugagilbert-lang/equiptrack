<?php
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/borrower.php';
$title = 'Reports';
$today = date('Y-m-d');
$from = isset($_GET['from']) && is_string($_GET['from']) ? $_GET['from'] : date('Y-m-01');
$to = isset($_GET['to']) && is_string($_GET['to']) ? $_GET['to'] : $today;
$borrowerTypes = ['student' => 'Student', 'instructor' => 'Instructor', 'staff' => 'Staff'];
$typeFilter = isset($_GET['borrower_type']) && is_string($_GET['borrower_type']) ? $_GET['borrower_type'] : '';
if (!isset($borrowerTypes[$typeFilter])) $typeFilter = '';
$error = '';
$isDate = static function ($value) {
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
if (!$isDate($from) || !$isDate($to) || $from > $to) {
    $error = 'Choose valid dates and make sure the start date is not after the end date.';
    $rows = [];
} else {
    $reportSql =
        "SELECT t.id, t.qty, t.date_borrowed, t.requested_at, t.date_needed, t.time_needed,
                t.due_date, t.date_returned, t.status, t.borrower_type, t.purpose, t.subject_class,
                t.return_condition, t.remarks, t.rejection_reason,
                e.name AS equipment_name, e.code,
                COALESCE(b.name, i.full_name, st.full_name) AS borrower_name,
                COALESCE(b.id_number, i.employee_id, st.employee_id) AS borrower_identifier
         FROM transactions t
         JOIN equipment e ON e.id=t.equipment_id
         LEFT JOIN borrowers b ON t.borrower_type='student' AND b.id=t.borrower_id
         LEFT JOIN instructors i ON t.borrower_type='instructor' AND i.id=t.borrower_id
         LEFT JOIN staff st ON t.borrower_type='staff' AND st.id=t.borrower_id
         WHERE t.date_borrowed BETWEEN ? AND ?
        ";
    $reportParams = [$from, $to];
    if ($typeFilter !== '') {
        $reportSql .= ' AND t.borrower_type=?';
        $reportParams[] = $typeFilter;
    }
    $reportSql .= ' ORDER BY t.date_borrowed DESC, t.id DESC';
    $report = $pdo->prepare($reportSql);
    $report->execute($reportParams);
    $rows = $report->fetchAll();
}

if (isset($_GET['export']) && $_GET['export'] === 'csv' && $error === '') {
    $csvSafe = static function ($value) {
        $value = (string)$value;
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'" . $value : $value;
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="equiptrack-report-' . $from . '-to-' . $to . '.csv"');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['ID', 'Equipment', 'Code', 'Borrower type', 'Borrower', 'Borrower ID', 'Quantity', 'Requested', 'Date needed', 'Time needed', 'Borrowed', 'Due', 'Returned', 'Status', 'Purpose', 'Subject / class / room', 'Return condition', 'Notes']);
    foreach ($rows as $row) {
        $displayStatus = $row['status'] === 'Borrowed' && $row['due_date'] < $today ? 'Overdue' : $row['status'];
        fputcsv($output, array_map($csvSafe, [
            $row['id'], $row['equipment_name'], $row['code'], borrower_label($row['borrower_type']),
            $row['borrower_name'], $row['borrower_identifier'], $row['qty'], $row['requested_at'],
            $row['date_needed'], $row['time_needed'], $row['date_borrowed'], $row['due_date'],
            $row['date_returned'], $displayStatus, $row['purpose'], $row['subject_class'],
            $row['return_condition'], $row['remarks'],
        ]));
    }
    fclose($output);
    exit;
}

$totalUnits = array_sum(array_map(static function ($row) { return (int)$row['qty']; }, $rows));
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="no-print">
  <form method="get" class="search">
    <label>From<input type="date" name="from" value="<?= e($from) ?>" required></label>
    <label>To<input type="date" name="to" value="<?= e($to) ?>" required></label>
    <select name="borrower_type"><option value="">All Borrower Types</option>
      <?php foreach ($borrowerTypes as $type => $label): ?><option value="<?= e($type) ?>" <?= $typeFilter === $type ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
    </select>
    <button class="btn">Generate report</button>
    <button class="btn ghost" type="submit" name="export" value="csv">Export CSV</button>
    <button class="btn ghost" type="button" onclick="window.print()">Print</button>
  </form>
</section>
<div class="admin-stat-grid">
  <div class="admin-stat"><strong><?= count($rows) ?></strong><span>Transaction Records</span></div>
  <div class="admin-stat primary"><strong><?= $totalUnits ?></strong><span>Units in These Records</span></div>
  <div class="admin-stat"><strong><?= e($from) ?></strong><span>From Date</span></div>
  <div class="admin-stat"><strong><?= e($to) ?></strong><span>To Date</span></div>
</div>
<section>
  <div class="admin-section-title"><h2>Transaction Report</h2></div>
  <div class="admin-table-wrap"><table>
    <tr><th>#</th><th>Equipment</th><th>Borrower Type</th><th>Borrower</th><th>Qty</th><th>Requested</th><th>Needed</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Status</th><th>Purpose / Subject</th><th>Condition / Notes</th></tr>
    <?php foreach ($rows as $row):
        $overdue = $row['status'] === 'Borrowed' && $row['due_date'] < $today;
        $displayStatus = $overdue ? 'Overdue' : $row['status'];
        $statusClass = $row['status'] === 'Pending' ? 'amber' : (($overdue || in_array($row['status'], ['Rejected', 'Cancelled'], true)) ? 'red' : 'green');
    ?>
    <tr>
      <td><?= (int)$row['id'] ?></td><td><?= e($row['equipment_name']) ?><br><small class="muted"><?= e($row['code']) ?></small></td>
      <td><span class="tag grey"><?= e($borrowerTypes[$row['borrower_type']] ?? 'Borrower') ?></span></td>
      <td><?= e($row['borrower_name'] ?? '-') ?><br><small class="muted"><?= e($row['borrower_identifier'] ?? '-') ?></small></td>
      <td><?= (int)$row['qty'] ?></td><td><?= e($row['requested_at'] ?: '-') ?></td>
      <td><?= e($row['date_needed'] ?: '-') ?><?= $row['time_needed'] ? ' ' . e(substr($row['time_needed'], 0, 5)) : '' ?></td>
      <td><?= e($row['date_borrowed']) ?></td><td><?= e($row['due_date']) ?></td><td><?= e($row['date_returned'] ?: '-') ?></td>
      <td><span class="tag <?= e($statusClass) ?>"><?= e($displayStatus) ?></span>
        <?php if ($row['status'] === 'Rejected' && $row['rejection_reason']): ?><br><small><?= e($row['rejection_reason']) ?></small><?php endif; ?></td>
      <td><?= e($row['purpose'] ?: '-') ?><?= $row['subject_class'] ? '<br><small>' . e($row['subject_class']) . '</small>' : '' ?></td>
      <td><?= e($row['return_condition'] ?: '-') ?><?= $row['remarks'] ? '<br>' . e($row['remarks']) : '' ?></td>
    </tr>
    <?php endforeach; if (!$rows): ?><tr><td colspan="13" class="muted">No Transactions in This Date Range.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
