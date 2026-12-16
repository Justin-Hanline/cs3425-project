<?php
require_once __DIR__ . '/session.php';

$config = @parse_ini_file(__DIR__ . '/../../db.ini');
if ($config === false || !isset($config['dsn'], $config['user'], $config['pass'])) {
    error_log('db.ini missing, unreadable or incomplete');
    http_response_code(500);
    echo json_encode(['message' => 'Server configuration error (db.ini).']);
    exit;
}
$dsn  = $config['dsn'];
$user = $config['user'];
$pass = $config['pass'];

$selectedCategory = isset($_GET['category']) ? trim((string) $_GET['category']) : 'all';
$categories = [];
$rows = [];

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $catStmt = $pdo->query("SELECT DISTINCT category_name FROM product WHERE category_name IS NOT NULL AND category_name <> '' ORDER BY category_name ASC");
    $categories = $catStmt->fetchAll(PDO::FETCH_COLUMN);

    $stmt = $pdo->query("SELECT category_name, name, description, price, stock_quantity FROM product");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("SELECT history_id, product_id, event, changed_at, employee_id, order_id, old_price, new_price, old_stock, new_stock FROM product_history ORDER BY changed_at DESC");
    $history = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $priceHistory = array_filter($history, fn($row) => $row['new_price'] !== null);
    $stockHistory = array_filter($history, fn($row) => $row['new_stock'] !== null);

} catch (Throwable $err) {
    error_log($err->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Database connection error.']);
}?>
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
            <summary>Account</summary>
            <ul class="dropdown-list">
                <li><a href="/~jahanlin/project/signup.php">Sign Up</a></li>
                <li><a href="/~jahanlin/project/login.php">Log In</a></li>
            </ul>
        </details>
    </header>

    <nav class="navigation" aria-label="Main Navigation">
        <ul>
            <li><a href="/~jahanlin/project/common.php">Common Page</a></li>
            <li><a href="/~jahanlin/project/cart.php">Cart</a></li>
        </ul>
    </nav>

    <main>
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Customer'); ?>!</h2>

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
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= htmlspecialchars($row['category_name']) ?></td>
                        <td><?= htmlspecialchars($row['name']) ?></td>
                        <td><?= htmlspecialchars($row['description']) ?></td>
                        <td><?= htmlspecialchars($row['price']) ?></td>
                        <td><?= htmlspecialchars($row['stock_quantity']) ?></td>
                    </tr>
                <?php endforeach; ?>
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