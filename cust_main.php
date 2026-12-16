<?php
require_once __DIR__ . '/helpers.php';   // database functions (reads db.ini) and session.php
require_login('customer');

$cid = (int) ($_SESSION['customer_id'] ?? 0);

// Add to cart (form posts back to this page, then redirects so a refresh does not add twice)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($cid === 0) {
        flash_set('error', 'Please log in again.');
    } else {
        [$ok, $msg] = add_to_cart($cid, (int) ($_POST['product_id'] ?? 0), (int) ($_POST['quantity'] ?? 0));
        flash_set($ok ? 'ok' : 'error', $msg);
    }
    header('Location: ' . $_SERVER['REQUEST_URI']);
    exit;
}

$categories = get_categories();                       // active products only
$selectedCategory = isset($_GET['category']) ? trim((string) $_GET['category']) : 'all';
if (!in_array($selectedCategory, $categories, true)) {
    $selectedCategory = 'all';
}
$rows = get_products($selectedCategory === 'all' ? null : $selectedCategory);
$flash = flash_get();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Main Page - Beyond Michigan</title>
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
            <li><a href="/~jahanlin/project/cart.php">Cart</a></li>
            <li><a href="/~jahanlin/project/orders.php">Orders</a></li>
        </ul>
    </nav>

    <main>
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Customer'); ?>!</h2>

        <?php if ($flash): ?>
            <div class="msg <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
        <?php endif; ?>

        <form method="get" action="" style="margin-bottom: 12px;">
            <label for="category-filter">Category:</label>
            <select id="category-filter" name="category" onchange="this.form.submit()">
                <option value="all" <?= $selectedCategory === 'all' ? 'selected' : '' ?>>All Categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= htmlspecialchars($category) ?>" <?= $selectedCategory === $category ? 'selected' : '' ?>>
                        <?= htmlspecialchars($category) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <noscript><button type="submit">Filter</button></noscript>
        </form>

        <h3 class="centered-heading">Current Item Inventory</h3>

        <table id="current-inventory" style="margin-bottom: 20px">
            <thead>
                <tr>
                    <th>Category</th>
                    <th>Item</th>
                    <th>Description</th>
                    <th>Price</th>
                    <th>Quantity</th>
                    <th>Add to cart</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="6">No products found for this category.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars((string) ($row['category_name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['name'] ?? '')) ?></td>
                            <td><?= htmlspecialchars((string) ($row['description'] ?? '')) ?></td>
                            <td class="num"><?= money($row['price']) ?></td>
                            <td class="num"><?= htmlspecialchars((string) ($row['stock_quantity'] ?? '')) ?></td>
                            <td>
                                <form method="post" class="inline">
                                    <input type="hidden" name="product_id" value="<?= h($row['product_id']) ?>">
                                    <input type="number" name="quantity" value="1" min="1" required>
                                    <button type="submit">Add to cart</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 Beyond Michigan &mdash; Customer Portal</p>
        <ul class="footer-links">
            <li><a href="/~jahanlin/project/common.php">Common Page</a></li>
            <li><a href="/~jahanlin/project/cart.php">Cart</a></li>
        </ul>
    </footer>

</body>
</html>