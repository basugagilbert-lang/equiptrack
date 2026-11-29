<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_admin(); $title = 'Borrowers';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    if ($a === 'delete') {
        if (!is_admin()) { flash('Only admins can delete borrowers.', 'err'); redirect('borrowers.php'); }
        if ($id === false || $id < 1) { flash('Choose a valid borrower.', 'err'); redirect('borrowers.php'); }
        $linked = $pdo->prepare('SELECT COUNT(*) FROM users WHERE borrower_id=?'); $linked->execute([$id]);
        if ($linked->fetchColumn() > 0) { flash('Cannot delete: this borrower has a student login account.', 'err'); redirect('borrowers.php'); }
        $used = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE borrower_id=?'); $used->execute([$id]);
        if ($used->fetchColumn() > 0) flash('Cannot delete: this borrower has transaction history.', 'err');
        else { $pdo->prepare('DELETE FROM borrowers WHERE id=?')->execute([$id]); flash('Borrower deleted.'); }
        redirect('borrowers.php');
    }
    $idNumber = isset($_POST['id_number']) && is_string($_POST['id_number']) ? trim($_POST['id_number']) : '';
    $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
    $type = isset($_POST['type']) && is_string($_POST['type']) ? $_POST['type'] : '';
    $grade = isset($_POST['grade_section']) && is_string($_POST['grade_section']) ? trim($_POST['grade_section']) : '';
    $contact = isset($_POST['contact']) && is_string($_POST['contact']) ? trim($_POST['contact']) : '';
    if (!in_array($a, ['add', 'edit'], true) || ($a === 'edit' && ($id === false || $id < 1))) {
        flash('Choose a valid borrower action and record.', 'err');
        redirect('borrowers.php');
    }
    if ($idNumber === '' || strlen($idNumber) > 30 || $name === '' || strlen($name) > 100
        || !in_array($type, ['Student', 'Teacher', 'Staff'], true)
        || strlen($grade) > 50 || strlen($contact) > 50) {
        flash('Enter a valid ID number, name, borrower type, course/department, and contact.', 'err');
        redirect('borrowers.php');
    }
    $d = [$idNumber, $name, $type, $grade, $contact];
    try {
        if ($a === 'add') { $pdo->prepare('INSERT INTO borrowers (id_number,name,type,grade_section,contact) VALUES (?,?,?,?,?)')->execute($d); flash('Borrower added.'); }
        else { $d[] = $id; $pdo->prepare('UPDATE borrowers SET id_number=?,name=?,type=?,grade_section=?,contact=? WHERE id=?')->execute($d); flash('Borrower updated.'); }
    } catch (PDOException $ex) { flash('That ID number is already registered.', 'err'); }
    redirect('borrowers.php');
}

$edit = null;
if (isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($editId === false || $editId < 1) {
        flash('Choose a valid borrower record.', 'err');
        redirect('borrowers.php');
    }
    $s = $pdo->prepare('SELECT * FROM borrowers WHERE id=?');
    $s->execute([$editId]);
    $edit = $s->fetch();
}
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$s = $pdo->prepare("SELECT b.*, (SELECT COALESCE(SUM(qty),0) FROM transactions t WHERE t.borrower_id=b.id AND t.status='Borrowed') AS holding
                    FROM borrowers b WHERE name LIKE ? OR id_number LIKE ? ORDER BY name");
$s->execute(["%$search%", "%$search%"]); $rows = $s->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Borrowers</h2>
<section class="form-card"><h3><?= $edit ? 'Edit borrower' : 'Add borrower' ?></h3>
<form method="post" class="grid"><?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>"><?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
  <label>ID number<input name="id_number" required value="<?= e($edit['id_number'] ?? '') ?>"></label>
  <label>Full name<input name="name" required value="<?= e($edit['name'] ?? '') ?>"></label>
  <label>Type<select name="type"><?php foreach (['Student','Teacher','Staff'] as $t): ?><option <?= ($edit['type'] ?? '')===$t?'selected':'' ?>><?= $t ?></option><?php endforeach; ?></select></label>
  <label>Grade &amp; section / Department<input name="grade_section" value="<?= e($edit['grade_section'] ?? '') ?>"></label>
  <label>Contact number<input name="contact" value="<?= e($edit['contact'] ?? '') ?>"></label>
  <div class="actions"><button class="btn">Save borrower</button><?php if ($edit): ?><a class="btn ghost" href="borrowers.php">Cancel</a><?php endif; ?></div>
</form></section>

<form class="search" method="get"><input name="q" placeholder="Search name or ID number" value="<?= e($search) ?>"><button class="btn">Search</button></form>
<table><tr><th>ID</th><th>Name</th><th>Type</th><th>Grade / Dept.</th><th>Contact</th><th>Units held</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr>
  <td><?= e($r['id_number']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['type']) ?></td><td><?= e($r['grade_section']) ?></td><td><?= e($r['contact']) ?></td>
  <td><?= $r['holding'] ? '<span class="tag amber">'.$r['holding'].'</span>' : '0' ?></td>
  <td class="row-actions"><a href="?edit=<?= $r['id'] ?>">Edit</a>
    <?php if (is_admin()): ?><form method="post" onsubmit="return confirm('Delete this borrower?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="link">Delete</button></form><?php endif; ?></td>
</tr><?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No borrowers found.</td></tr><?php endif; ?></table>
<?php include $appRoot . '/includes/footer.php';
