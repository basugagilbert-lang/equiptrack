<?php
require_once __DIR__ . '/../includes/admin_auth.php';
$title = 'Equipment';
$error = '';
$edit = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    $id = isset($_POST['id']) ? filter_var($_POST['id'], FILTER_VALIDATE_INT) : false;
    if ($action === 'delete') {
        if ($id === false || $id < 1) {
            $error = 'Choose a valid equipment record.';
        } else {
            $used = $pdo->prepare('SELECT COUNT(*) FROM transactions WHERE equipment_id=?');
            $used->execute([$id]);
            if ((int)$used->fetchColumn() > 0) {
                $error = 'Equipment with transaction history cannot be deleted.';
            } else {
                $delete = $pdo->prepare('DELETE FROM equipment WHERE id=?');
                $delete->execute([$id]);
                flash('Equipment deleted.');
                redirect('equipment.php');
            }
        }
    } elseif (in_array($action, ['add', 'edit'], true)) {
        $code = isset($_POST['code']) && is_string($_POST['code']) ? trim($_POST['code']) : '';
        $name = isset($_POST['name']) && is_string($_POST['name']) ? trim($_POST['name']) : '';
        $category = isset($_POST['category']) && is_string($_POST['category']) ? trim($_POST['category']) : '';
        $location = isset($_POST['location']) && is_string($_POST['location']) ? trim($_POST['location']) : '';
        $total = isset($_POST['total_qty']) ? filter_var($_POST['total_qty'], FILTER_VALIDATE_INT) : false;

        if ($code === '' || strlen($code) > 30 || $name === '' || strlen($name) > 100 || $category === '' || strlen($category) > 50) {
            $error = 'Enter a code, name, and category within their allowed lengths.';
        } elseif ($total === false || $total < 0) {
            $error = 'Total quantity must be a non-negative whole number.';
        } elseif ($action === 'edit' && ($id === false || $id < 1)) {
            $error = 'Choose a valid equipment record.';
        } else {
            try {
                if ($action === 'add') {
                    $insert = $pdo->prepare(
                        'INSERT INTO equipment (code, name, category, total_qty, available_qty, location) VALUES (?, ?, ?, ?, ?, ?)'
                    );
                    $insert->execute([$code, $name, $category, $total, $total, $location !== '' ? $location : null]);
                    flash('Equipment added.');
                } else {
                    $pdo->beginTransaction();
                    $lock = $pdo->prepare('SELECT total_qty, available_qty FROM equipment WHERE id=? FOR UPDATE');
                    $lock->execute([$id]);
                    $existing = $lock->fetch();
                    if (!$existing) {
                        throw new RuntimeException('Equipment record not found.');
                    }
                    $held = (int)$existing['total_qty'] - (int)$existing['available_qty'];
                    if ($total < $held) {
                        throw new RuntimeException('Total quantity cannot be lower than the number of units currently out.');
                    }
                    $update = $pdo->prepare(
                        'UPDATE equipment SET code=?, name=?, category=?, total_qty=?, available_qty=?, location=? WHERE id=?'
                    );
                    $update->execute([$code, $name, $category, $total, $total - $held, $location !== '' ? $location : null, $id]);
                    $pdo->commit();
                    flash('Equipment updated.');
                }
                redirect('equipment.php');
            } catch (RuntimeException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception->getMessage();
            } catch (PDOException $exception) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $error = $exception->getCode() === '23000'
                    ? 'That equipment code is already in use.'
                    : 'Equipment could not be saved. Check the database and try again.';
            }
        }
    } else {
        $error = 'Choose a valid equipment action.';
    }
}

$editId = isset($_GET['edit']) ? filter_var($_GET['edit'], FILTER_VALIDATE_INT) : false;
if (isset($_GET['edit']) && ($editId === false || $editId < 1)) {
    $error = 'Choose a valid equipment record.';
} elseif (isset($_GET['edit'])) {
    $findEdit = $pdo->prepare('SELECT * FROM equipment WHERE id=?');
    $findEdit->execute([$editId]);
    $edit = $findEdit->fetch() ?: null;
    if (!$edit) $error = 'Equipment record not found.';
}
$search = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
$categoryFilter = isset($_GET['category']) && is_string($_GET['category']) ? trim($_GET['category']) : '';
$categories = $pdo->query('SELECT DISTINCT category FROM equipment ORDER BY category')->fetchAll(PDO::FETCH_COLUMN);
$sql = 'SELECT * FROM equipment WHERE (name LIKE :name OR code LIKE :code OR category LIKE :category)';
$params = [':name' => '%' . $search . '%', ':code' => '%' . $search . '%', ':category' => '%' . $search . '%'];
if ($categoryFilter !== '') {
    $sql .= ' AND category=:category_filter';
    $params[':category_filter'] = $categoryFilter;
}
$sql .= ' ORDER BY category, name';
$list = $pdo->prepare($sql);
$list->execute($params);
$equipment = $list->fetchAll();
include __DIR__ . '/../includes/admin_header.php';
?>
<?php if ($error): ?><div class="alert err admin-form-error" role="alert"><?= e($error) ?></div><?php endif; ?>
<section>
  <h2><?= $edit ? 'Edit equipment' : 'Add equipment' ?></h2>
  <form method="post" class="grid">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
    <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
    <label>Code<input name="code" maxlength="30" required value="<?= e($edit['code'] ?? '') ?>"></label>
    <label>Name<input name="name" maxlength="100" required value="<?= e($edit['name'] ?? '') ?>"></label>
    <label>Category<input name="category" maxlength="50" required value="<?= e($edit['category'] ?? '') ?>"></label>
    <label>Total quantity<input type="number" name="total_qty" min="0" required value="<?= e($edit['total_qty'] ?? 1) ?>"></label>
    <label>Location<input name="location" maxlength="100" value="<?= e($edit['location'] ?? '') ?>"></label>
    <div class="actions"><button class="btn"><?= $edit ? 'Save changes' : 'Add equipment' ?></button>
      <?php if ($edit): ?><a class="btn ghost" href="equipment.php">Cancel</a><?php endif; ?></div>
  </form>
</section>
<section>
  <div class="admin-section-title"><h2>Equipment inventory</h2></div>
  <form class="search" method="get">
    <input name="q" placeholder="Search equipment" value="<?= e($search) ?>">
    <select name="category"><option value="">All categories</option><?php foreach ($categories as $category): ?>
      <option value="<?= e($category) ?>" <?= $categoryFilter === $category ? 'selected' : '' ?>><?= e($category) ?></option>
    <?php endforeach; ?></select>
    <button class="btn">Filter</button>
  </form>
  <div class="admin-table-wrap"><table>
    <tr><th>Code</th><th>Name</th><th>Category</th><th>Location</th><th>Total</th><th>Available</th><th>Actions</th></tr>
    <?php foreach ($equipment as $item): ?><tr>
      <td><?= e($item['code']) ?></td><td><?= e($item['name']) ?></td><td><?= e($item['category']) ?></td>
      <td><?= e($item['location'] ?? '-') ?></td><td><?= (int)$item['total_qty'] ?></td>
      <td><?= (int)$item['available_qty'] ?></td>
      <td class="row-actions"><a href="?edit=<?= (int)$item['id'] ?>">Edit</a>
        <form method="post" class="admin-inline-form" onsubmit="return confirm('Delete this equipment?')">
          <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>">
          <button class="link">Delete</button>
        </form></td>
    </tr><?php endforeach; if (!$equipment): ?><tr><td colspan="7" class="muted">No equipment found.</td></tr><?php endif; ?>
  </table></div>
</section>
<?php include __DIR__ . '/../includes/admin_footer.php'; ?>
