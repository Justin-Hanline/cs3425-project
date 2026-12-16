<?php
require_once __DIR__ . '/layout.php';
require_login('employee');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    [$ok, $msg] = set_order_status((int) ($_POST['order_id'] ?? 0), (string) ($_POST['action'] ?? ''),
        (int) ($_SESSION['employee_id'] ?? 0));
    flash_set($ok ? 'ok' : 'error', $msg);
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

$filter = (string) ($_GET['status'] ?? '');
if (!in_array($filter, ['processing', 'delivered', 'cancelled'], true)) $filter = '';
$orders = get_all_orders($filter ?: null);

page_header('Customer Orders');
?>
<h2 class="centered-heading">Customer Orders</h2>
<form method="get" class="inline center">
    <label>Show
        <select name="status" onchange="this.form.submit()">
            <option value="">All orders</option>
            <?php foreach (['processing', 'delivered', 'cancelled'] as $s): ?>
                <option value="<?= $s ?>" <?= $filter === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <noscript><button type="submit">Filter</button></noscript>
</form>
<p class="center">Newest first. A processing order can be marked delivered or cancelled (cancelling puts the stock back).</p>

<?php if (!$orders): ?>
    <p class="center">No orders to show.</p>
<?php endif; ?>
<?php foreach ($orders as $o): $status = strtolower($o['status']); ?>
    <details class="order" <?= $status === 'processing' ? 'open' : '' ?>>
        <summary>Order #<?= h($o['order_id']) ?> &middot; <?= h($o['order_time']) ?> &middot;
            <?= h($o['username']) ?> (<?= h(trim($o['first_name'] . ' ' . $o['last_name'])) ?>) &middot;
            <?= h($o['status']) ?> &middot; total <?= money($o['total_amount']) ?></summary>
        <table>
            <thead><tr><th>Product ID</th><th>Product</th><th>Price at order</th><th>Quantity</th><th>Subtotal</th></tr></thead>
            <tbody>
            <?php foreach ($o['items'] as $it): ?>
                <tr>
                    <td><?= h($it['product_id']) ?></td>
                    <td><?= h($it['name']) ?></td>
                    <td class="num"><?= money($it['unit_price']) ?></td>
                    <td class="num"><?= h($it['quantity']) ?></td>
                    <td class="num"><?= money((float) $it['unit_price'] * (int) $it['quantity']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php if ($status === 'processing'): ?>
            <form method="post" class="order-actions" onsubmit="return confirm('Update order #<?= (int) $o['order_id'] ?>?');">
                <input type="hidden" name="order_id" value="<?= h($o['order_id']) ?>">
                <button type="submit" name="action" value="delivered">Mark delivered</button>
                <button type="submit" name="action" value="cancelled" class="danger">Cancel order</button>
            </form>
        <?php endif; ?>
    </details>
<?php endforeach;
page_footer();