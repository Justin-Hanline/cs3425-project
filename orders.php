<?php
require_once __DIR__ . '/layout.php';
require_login('customer');
$cid = (int) ($_SESSION['customer_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = ($_POST['action'] ?? '') === 'return' ? 'return' : 'cancel';
    [$ok, $msg] = close_order($cid, (int) ($_POST['order_id'] ?? 0), $mode);
    flash_set($ok ? 'ok' : 'error', $msg);
    header('Location: ./orders.php');
    exit;
}

$orders = get_orders($cid);
page_header('My Orders');
?>
<h2 class="centered-heading">My Orders</h2>
<?php if (!$orders): ?>
    <p class="center">You have no orders yet. <a href="<?= BASE ?>cust_main.php">Browse the store</a>.</p>
<?php else: ?>
    <p class="center">Newest orders are first. You can cancel an order that is still processing, or return a delivered order within 7 days of ordering.</p>
    <?php foreach ($orders as $i => $o): $status = strtolower($o['status']); ?>
        <details class="order" <?= $i === 0 ? 'open' : '' ?>>
            <summary>Order #<?= h($o['order_id']) ?> &middot; <?= h($o['order_time']) ?> &middot; <?= h($o['status']) ?> &middot; total <?= money($o['total_amount']) ?></summary>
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
                <div class="order-actions">
                    <form method="post" class="inline" onsubmit="return confirm('Cancel order #<?= (int) $o['order_id'] ?>?');">
                        <input type="hidden" name="order_id" value="<?= h($o['order_id']) ?>">
                        <button type="submit" name="action" value="cancel" class="danger">Cancel order</button>
                    </form>
                </div>
            <?php elseif ($status === 'delivered'): ?>
                <div class="order-actions">
                    <?php if ($o['within_week']): ?>
                        <form method="post" class="inline" onsubmit="return confirm('Return order #<?= (int) $o['order_id'] ?>?');">
                            <input type="hidden" name="order_id" value="<?= h($o['order_id']) ?>">
                            <button type="submit" name="action" value="return" class="secondary">Return order</button>
                        </form>
                    <?php else: ?>
                        <span>The 7-day return window has passed.</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </details>
    <?php endforeach; ?>
<?php endif;
page_footer();
?>