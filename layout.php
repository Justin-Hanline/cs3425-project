<?php
require_once __DIR__ . '/helpers.php';

const BASE = '/~jahanlin/project/';

function nav_links(): array {
    return match ($_SESSION['role'] ?? null) {
        'employee' => ['emp_main.php' => 'Employee Portal', 'db.php' => 'Item Stocks', 'emp_orders.php' => 'Customer Orders'],
        'customer' => ['cust_main.php' => 'Store', 'cart.php' => 'Cart', 'orders.php' => 'My Orders'],
        default    => ['common.php' => 'Store', 'cart.php' => 'Cart'],
    };
}

function page_header(string $title): void {
    $name = $_SESSION['username'] ?? null;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($title) ?> - Beyond Michigan</title>
    <link rel="icon" type="image/jpeg" href="/~jahanlin/projectimage_79856949.jpg">
    <link rel="stylesheet" href="portal.css">
</head>
<body>
    <header class="site-header">
        <h1>Beyond Michigan</h1>
        <details class="account-menu">
            <summary><?= $name ? h($name) : 'Account' ?> &#9662;</summary>
            <ul class="dropdown-list">
                <?php if ($name): ?>
                    <li><a href="<?= BASE ?>change-password.php">Change Password</a></li>
                    <li><a href="<?= BASE ?>logout.php">Log Out</a></li>
                <?php else: ?>
                    <li><a href="<?= BASE ?>signup.php">Sign Up</a></li>
                    <li><a href="<?= BASE ?>login.php">Log In</a></li>
                <?php endif; ?>
            </ul>
        </details>
    </header>
    <nav class="navigation" aria-label="Main Navigation">
        <ul>
            <?php foreach (nav_links() as $file => $label): ?>
                <li><a href="<?= BASE . $file ?>"><?= h($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </nav>
    <main>
    <?php if ($flash = flash_get()): ?>
        <div class="msg <?= h($flash[0]) ?>"><?= h($flash[1]) ?></div>
    <?php endif;
}

function page_footer(): void {
    ?>
    </main>
    <footer class="site-footer">
        <p>&copy; 2026 Beyond Michigan</p>
        <ul class="footer-links">
            <?php foreach (nav_links() as $file => $label): ?>
                <li><a href="<?= BASE . $file ?>"><?= h($label) ?></a></li>
            <?php endforeach; ?>
        </ul>
    </footer>
</body>
</html>
<?php
}

function render_table(array $headers, array $rows, array $keys): void {
    echo '<table><thead><tr>';
    foreach ($headers as $head) echo '<th>' . h($head) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($keys as $key) echo '<td>' . h($row[$key] ?? '') . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table>';
}

// Category picker + product list. Only customers who are logged in get "Add to cart".
function product_browser(): void {
    $role = $_SESSION['role'] ?? null;
    $category = (string) ($_GET['category'] ?? '');
    $products = get_products($category);
    ?>
    <h2 class="centered-heading">Shop by category</h2>
    <form method="get" class="inline center">
        <label>Category
            <select name="category">
                <option value="">All categories</option>
                <?php foreach (get_categories() as $c): ?>
                    <option value="<?= h($c) ?>" <?= $c === $category ? 'selected' : '' ?>><?= h($c) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <button type="submit">Show products</button>
    </form>
    <?php if ($role === null): ?>
        <p class="center"><a href="<?= BASE ?>login.php">Log in</a> to add products to your cart.</p>
    <?php endif; ?>
    <table>
        <thead><tr>
            <th>Category</th><th>Item</th><th>Description</th><th>Price</th><th>In stock</th>
            <?php if ($role === 'customer'): ?><th>Add to cart</th><?php endif; ?>
        </tr></thead>
        <tbody>
        <?php foreach ($products as $p): ?>
            <tr>
                <td><?= h($p['category_name']) ?></td>
                <td><?= h($p['name']) ?></td>
                <td><?= h($p['description']) ?></td>
                <td class="num"><?= money($p['price']) ?></td>
                <td class="num"><?= h($p['stock_quantity']) ?></td>
                <?php if ($role === 'customer'): ?>
                    <td>
                        <form method="post" class="inline">
                            <input type="hidden" name="product_id" value="<?= h($p['product_id']) ?>">
                            <input type="number" name="quantity" value="1" min="1" required>
                            <button type="submit">Add to cart</button>
                        </form>
                    </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}?>