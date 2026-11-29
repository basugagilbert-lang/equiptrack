<?php
$appRoot = dirname(__DIR__, 2);
require $appRoot . '/config.php'; require_admin(); $title = 'Equipment';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !is_admin()) { flash('Only admins can change equipment.', 'err'); redirect('equipment.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    if ($a === 'delete') {
        if ($id === false || $id < 1) { flash('Choose a valid equipment record.', 'err'); redirect('equipment.php'); }
        $used = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE equipment_id=?'); $used->execute([$id]);
        if ($used->fetchColumn() > 0) flash('Cannot delete: this equipment has transaction history.', 'err');
        else { $pdo->prepare('DELETE FROM equipment WHERE id=?')->execute([$id]); flash('Equipment deleted.'); }
        redirect('equipment.php');
    }
    $code = isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '';
    $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
    $cat = isset($_POST['category']) && is_string($_POST['category']) ? trim($_POST['category']) : '';
    $loc = isset($_POST['location']) && is_string($_POST['location']) ? trim($_POST['location']) : '';
    $total = isset($_POST['total_qty']) ? filter_var($_POST['total_qty'], FILTER_VALIDATE_INT) : false;
    $avail = isset($_POST['available_qty']) ? filter_var($_POST['available_qty'], FILTER_VALIDATE_INT) : $total;
    if (!in_array($a, ['add', 'edit'], true) || ($a === 'edit' && ($id === false || $id < 1))) {
        flash('Choose a valid equipment action and record.', 'err');
        redirect('equipment.php');
    }
    if ($code === '' || strlen($code) > 30 || $name === '' || strlen($name) > 100
        || $cat === '' || strlen($cat) > 50 || strlen($loc) > 100
        || $total === false || $total < 0 || $avail === false || $avail < 0 || $avail > $total) {
        flash('Enter valid equipment details and quantities.', 'err');
        redirect('equipment.php' . ($a === 'edit' ? '?edit=' . (int)$id : ''));
    }
    try {
        if ($a === 'add') {
            $pdo->prepare('INSERT INTO equipment (code,name,category,total_qty,available_qty,location) VALUES (?,?,?,?,?,?)')
                ->execute([$code,$name,$cat,$total,$total,$loc]); flash('Equipment added.');
        } else {
            $pdo->beginTransaction();
            $lock = $pdo->prepare('SELECT total_qty, available_qty FROM equipment WHERE id=? FOR UPDATE');
            $lock->execute([$id]);
            $existing = $lock->fetch();
            if (!$existing) throw new RuntimeException('Equipment record not found.');
            $held = (int)$existing['total_qty'] - (int)$existing['available_qty'];
            if ($total < $held || $avail > $total - $held) {
                throw new RuntimeException('Quantities cannot be lower than units currently out or exceed the adjusted total.');
            }
            $pdo->prepare('UPDATE equipment SET code=?,name=?,category=?,total_qty=?,available_qty=?,location=? WHERE id=?')
                ->execute([$code,$name,$cat,$total,$avail,$loc,$id]);
            $pdo->commit();
            flash('Equipment updated.');
        }
    } catch (RuntimeException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash($ex->getMessage(), 'err');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('That equipment code already exists.', 'err');
    }
    redirect('equipment.php');
}

$edit = null;
if (is_admin() && isset($_GET['edit'])) {
    $editId = filter_var($_GET['edit'], FILTER_VALIDATE_INT);
    if ($editId === false || $editId < 1) {
        flash('Choose a valid equipment record.', 'err');
        redirect('equipment.php');
    }
    $s = $pdo->prepare('SELECT * FROM equipment WHERE id=?');
    $s->execute([$editId]);
    $edit = $s->fetch() ?: null;
}
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$s = $pdo->prepare('SELECT * FROM equipment WHERE name LIKE ? OR code LIKE ? OR category LIKE ? ORDER BY category, name');
$s->execute(["%$search%", "%$search%", "%$search%"]); $rows = $s->fetchAll();
include $appRoot . '/includes/header.php'; ?>
<h2>Equipment</h2>
<?php if (is_admin()): ?>
<section class="form-card"><h3><?= $edit ? 'Edit equipment' : 'Add equipment' ?></h3>
<form method="post" class="grid"><?= csrf_field() ?>
  <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>"><?php if ($edit): ?><input type="hidden" name="id" value="<?= $edit['id'] ?>"><?php endif; ?>
  <label>Code<input name="code" required value="<?= e($edit['code'] ?? '') ?>"></label>
  <label>Name<input name="name" required value="<?= e($edit['name'] ?? '') ?>"></label>
  <label>Category<input name="category" list="cats" required value="<?= e($edit['category'] ?? '') ?>">
    <datalist id="cats"><option>Audio-Visual<option>Computing<option>Electrical<option>Laboratory<option>Sports<option>Tools</datalist></label>
  <label>Total quantity<input type="number" min="0" name="total_qty" required value="<?= e($edit['total_qty'] ?? 1) ?>"></label>
  <?php if ($edit): ?><label>Available now<input type="number" min="0" name="available_qty" value="<?= e($edit['available_qty']) ?>"></label><?php endif; ?>
  <label>Storage location<input name="location" value="<?= e($edit['location'] ?? '') ?>"></label>
  <div class="actions"><button class="btn">Save equipment</button><?php if ($edit): ?><a class="btn ghost" href="equipment.php">Cancel</a><?php endif; ?></div>
</form></section>
<?php endif; ?>

<form class="search" method="get"><input name="q" placeholder="Search name, code or category" value="<?= e($search) ?>"><button class="btn">Search</button></form>
<table><tr><th>Code</th><th>Name</th><th>Category</th><th>Location</th><th>Total</th><th>Available</th><th>Borrow</th><th></th></tr>
<?php foreach ($rows as $r): ?><tr>
  <td><?= e($r['code']) ?></td><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><?= e($r['location']) ?></td>
  <td><?= $r['total_qty'] ?></td>
  <td><span class="tag <?= $r['available_qty']==0?'red':($r['available_qty']<=1?'amber':'green') ?>"><?= $r['available_qty'] ?></span></td>
  <td><?php if ((int)$r['available_qty'] > 0): ?><a class="btn sm" href="borrow.php?equipment_id=<?= (int)$r['id'] ?>">Borrow</a><?php else: ?><span class="tag grey">Not available</span><?php endif; ?></td>
  <td class="row-actions"><?php if (is_admin()): ?><a href="?edit=<?= $r['id'] ?>">Edit</a>
    <form method="post" onsubmit="return confirm('Delete this equipment?')"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="link">Delete</button></form><?php endif; ?></td>
</tr><?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No equipment found.</td></tr><?php endif; ?></table>
<?php include $appRoot . '/includes/footer.php';
