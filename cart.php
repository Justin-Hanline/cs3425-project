<?php
require_once __DIR__ . '/helpers.php';   // database functions (reads db.ini) and session.php
require_login('customer');

$cid = (int) ($_SESSION['customer_id'] ?? 0);

// Update a quantity or remove an item (posts back here, then redirects so a refresh does not repeat it)
// Update a quantity, remove an item, or check out (posts back here, then redirects so a refresh does not repeat it)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'checkout') {
        $result = checkout($cid);
        if ($result['ok']) {
            flash_set('ok', 'Order #' . $result['order_id'] . ' has been placed.');
            header('Location: ./orders.php');
        } else {
            flash_set('error', implode(' ', $result['problems']));
            header('Location: ./cart.php');
        }
        exit;
    }

    $pid = (int) ($_POST['product_id'] ?? 0);
    if ($action === 'remove') {
        remove_from_cart($cid, $pid);
        flash_set('ok', 'The item was removed from your cart.');
    } else {
        set_cart_quantity($cid, $pid, (int) ($_POST['quantity'] ?? 0));
        flash_set('ok', 'The quantity was updated.');
    }
    header('Location: ./cart.php');
    exit;
}

$rows = get_cart($cid);
$grandTotal = 0.0;
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Your Cart - Beyond Michigan</title>
    <link rel="icon" type="image/jpeg" href="/~jahanlin/projectimage_79856949.jpg">
    <link rel="stylesheet" href="portal.css">
</head>
<body>
    <header class="site-header">
        <h1>Beyond Michigan</h1>

        <details class="account-menu">
            <summary><?php echo htmlspecialchars($_SESSION['username'] ?? 'Customer'); ?> &#9662;</summary>
            <ul class="dropdown-list">
                <li><a href="/~jahanlin/project/change-password.php">Change Password</a></li>
                <li><a href="/~jahanlin/project/logout.php">Log Out</a></li>
            </ul>
        </details>
    </header>

    <nav class="navigation" aria-label="Main Navigation">
        <ul>
            <li><a href="/~jahanlin/project/cust_main.php">Store</a></li>
            <li><a href="/~jahanlin/project/orders.php">Orders</a></li>
        </ul>
    </nav>

    <main>
        <?php if ($flash): ?>
            <div class="msg <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
        <?php endif; ?>

        <?php if (empty($rows)): ?>
            <p>Your cart is empty. To add things to it, browse the <a href="/~jahanlin/project/cust_main.php">store</a>.</p>
        <?php else: ?>
            <h2 class="centered-heading"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Customer'); ?>'s Cart</h2>
            <table id="current-inventory" style="margin-bottom: 20px">
                <thead>
                    <tr>
                        <th>Category</th>
                        <th>Item</th>
                        <th>Description</th>
                        <th>Price</th>
                        <th>Quantity</th>
                        <th>Subtotal</th>
                        <th>Remove?</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row):
                        $subtotal = (float) $row['price'] * (int) $row['quantity'];
                        $grandTotal += $subtotal; ?>
                        <tr>
                            <td><?= htmlspecialchars((string) ($row['category_name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['name'] ?? '')) ?><?= $row['status'] !== 'active' ? ' (no longer available)' : '' ?></td>
                            <td><?= htmlspecialchars((string) ($row['description'] ?? '')) ?></td>
                            <td class="num"><?= money($row['price']) ?></td>
                            <td>
                                <form method="post" class="inline">
                                    <input type="hidden" name="product_id" value="<?= h($row['product_id']) ?>">
                                    <input type="number" name="quantity" value="<?= h($row['quantity']) ?>" min="1" required>
                                    <button type="submit">Update</button>
                                </form>
                            </td>
                            <td class="num"><?= money($subtotal) ?></td>
                            <td>
                                <form method="post" class="inline">
                                    <input type="hidden" name="action" value="remove">
                                    <input type="hidden" name="product_id" value="<?= h($row['product_id']) ?>">
                                    <button type="submit" class="secondary">Remove</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <td colspan="5"><strong>Grand total</strong></td>
                        <td class="num"><strong><?= money($grandTotal) ?></strong></td>
                        <td><form method="post" class="inline" onsubmit="return confirm('Place this order now?');">
                            <input type="hidden" name="action" value="checkout">
                            <button type="submit">Checkout</button>
                        </form></td>
                    </tr>
                </tbody>
            </table>
        <?php endif; ?>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 Beyond Michigan &mdash; Customer Portal</p>
        <ul class="footer-links">
            <li><a href="/~jahanlin/project/common.php">Common Page</a></li>
            <li><a href="/~jahanlin/project/cust_main.php">Store</a></li>
        </ul>
    </footer>

</body>
</html>