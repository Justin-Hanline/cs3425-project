<?php
require_once __DIR__ . '/session.php';
require_login('employee');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Main Page - Beyond Michigan</title>
    <link rel="icon" type="image/jpeg" href="/~jahanlin/projectimage_79856949.jpg">
    <link rel="stylesheet" href="portal.css">
</head>
<body>
    <header class="site-header">
        <h1>Beyond Michigan</h1>

        <details class="account-menu">
            <summary><?php echo htmlspecialchars($_SESSION['username'] ?? 'Employee'); ?> &#9662;</summary>
            <ul class="dropdown-list">
                <li><a href="/~jahanlin/project/change-password.php">Change Password</a></li>
                <li><a href="/~jahanlin/project/logout.php">Log Out</a></li>
            </ul>
        </details>
    </header>

    <nav class="navigation" aria-label="Main Navigation">
        <ul>
            <li><a href="/~jahanlin/project/common.php">Common Page</a></li>
            <li><a href="/~jahanlin/project/db.php">Item Stocks</a></li>
            <li><a href="/~jahanlin/project/emp_orders.php">Customer Orders</a></li>
        </ul>
    </nav>

    <main>
        <h2>Welcome, <?php echo htmlspecialchars($_SESSION['username'] ?? 'Employee'); ?>!</h2>
        <p>Select an option from the menu above to manage inventory or view common store resources.</p>
    </main>

    <footer class="site-footer">
        <p>&copy; 2026 Beyond Michigan &mdash; Internal Employee Portal</p>
        <ul class="footer-links">
            <li><a href="/~jahanlin/project/common.php">Common Page</a></li>
            <li><a href="/~jahanlin/project/db.php">Item Stocks</a></li>
            <li><a href="/~jahanlin/project/emp_orders.php">Customer Orders</a></li>
        </ul>
    </footer>
</body>
</html>