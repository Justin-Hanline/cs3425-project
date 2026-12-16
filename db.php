<?php
require_once __DIR__ . '/layout.php';
require_login('employee');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pid = (int) ($_POST['product_id'] ?? 0);
    $emp = (int) ($_SESSION['employee_id'] ?? 0);
    if (($_POST['action'] ?? '') === 'price') {
        [$ok, $msg] = change_price($pid, (string) ($_POST['new_price'] ?? ''), $emp);
    } else {
        [$ok, $msg] = restock_product($pid, (int) ($_POST['new_stock'] ?? -1), $emp);
    }
    flash_set($ok ? 'ok' : 'error', $msg);
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

$products = get_all_products();
$selected = (string) ($_GET['history'] ?? '');   // '', 'all', or a product id
$names = array_column($products, 'name', 'product_id');
$history = $selected === '' ? null : get_history($selected === 'all' ? null : (int) $selected);
if ($history) {
    foreach ($history['price'] as &$r) {
        $old = (float) $r['old_price'];
        $r['change'] = ($r['old_price'] !== null && $old != 0)
            ? sprintf('%+.1f%%', ((float) $r['new_price'] - $old) / $old * 100)
            : '—';
    }
    unset($r);

    foreach ($history['stock'] as &$r) {
        $old = (float) $r['old_stock'];
        $r['change'] = ($r['old_stock'] !== null && $old != 0)
            ? sprintf('%+.1f%%', ((float) $r['new_stock'] - $old) / $old * 100)
            : '—';
    }
    unset($r);
}

page_header('Item Stocks');
?>
<h2 class="centered-heading">Current Item Inventory</h2>
<p class="center"><span class="legend low">Red: below its restock threshold</span>
   <span class="legend discontinued">Blue: discontinued</span></p>
<table>
    <thead><tr><th>ID</th><th>Category</th><th>Item</th><th>Description</th><th>Price</th><th>Quantity</th><th>Threshold</th><th>Status</th><th>Change price</th><th>Restock</th></tr></thead>
    <tbody>
    <?php foreach ($products as $p):
        $discontinued = $p['status'] === 'discontinued';
        $low = !$discontinued && (int) $p['stock_quantity'] < (int) $p['threshold'];
        $suggest = max((int) $p['threshold'] * 2, (int) $p['stock_quantity'] + 1); ?>
        <tr class="<?= $discontinued ? 'discontinued' : ($low ? 'low' : '') ?>">
            <td><?= h($p['product_id']) ?></td>
            <td><?= h($p['category_name']) ?></td>
            <td><?= h($p['name']) ?></td>
            <td><?= h($p['description']) ?></td>
            <td class="num"><?= money($p['price']) ?></td>
            <td class="num"><?= h($p['stock_quantity']) ?></td>
            <td class="num"><?= h($p['threshold']) ?></td>
            <td><?= h($p['status']) ?></td>
            <td>
                <form method="post" class="inline">
                    <input type="hidden" name="action" value="price">
                    <input type="hidden" name="product_id" value="<?= h($p['product_id']) ?>">
                    <input type="number" name="new_price" value="<?= h(number_format((float) $p['price'], 2, '.', '')) ?>" min="0.01" step="0.01" required>
                    <button type="submit">Save price</button>
                </form>
            </td>
            <td>
                <?php if ($discontinued): ?>—<?php else: ?>
                <form method="post" class="inline">
                    <input type="hidden" name="action" value="restock">
                    <input type="hidden" name="product_id" value="<?= h($p['product_id']) ?>">
                    <input type="number" name="new_stock" value="<?= $suggest ?>" min="0" required>
                    <button type="submit">Restock</button>
                </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<h2 class="centered-heading">Product History</h2>
<form method="get" class="inline center">
    <label>Product
        <select name="history">
            <option value="">-- choose a product --</option>
            <option value="all" <?= $selected === 'all' ? 'selected' : '' ?>>All products</option>
            <?php foreach ($names as $id => $name): ?>
                <option value="<?= h($id) ?>" <?= (string) $id === $selected ? 'selected' : '' ?>><?= h($name) ?> (#<?= h($id) ?>)</option>
            <?php endforeach; ?>
        </select>
    </label>
    <button type="submit">Show history</button>
</form>

<?php if ($history === null): ?>
    <p class="center">Choose a product to see its price and stock history.</p>
<?php else: ?>
    <h3 class="centered-heading">Price History<?= isset($names[$selected]) ? ': ' . h($names[$selected]) : '' ?></h3>
    <?php render_table(['When', 'Product ID', 'Event', 'By', 'Old Price', 'New Price', 'Change'],
        $history['price'], ['changed_at', 'product_id', 'event', 'by', 'old_price', 'new_price', 'change']); ?>
    <h3 class="centered-heading">Stock History<?= isset($names[$selected]) ? ': ' . h($names[$selected]) : '' ?></h3>
    <?php render_table(
        ['When', 'Product ID', 'Event', 'By', 'Order', 'Order Status', 'Old Stock', 'New Stock', 'Change'],
        $history['stock'],
        ['changed_at', 'product_id', 'event', 'by', 'order_id', 'order_status', 'old_stock', 'new_stock', 'change']
    ); ?>
<?php endif;
page_footer();