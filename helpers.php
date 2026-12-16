<?php
// Database helpers: every SQL statement for the store lives here.
// Real column names: product.is_discontinued / restock_thresh, orders.order_date, order_item.line_no.
require_once __DIR__ . '/session.php';

const DEBUG = false;           // shows real error messages on screen if true
const RETURNED_STATUS = 'cancelled';  // orders.status only allows processing/delivered/cancelled, so a return is stored as cancelled
const HISTORY_IN_PHP = false;

set_exception_handler(function (Throwable $e) {
    error_log((string) $e);
    http_response_code(500);
    echo '<p style="padding:24px">Something went wrong.' . (DEBUG ? ' ' . htmlspecialchars($e->getMessage()) : '') . '</p>';
});

const DB_INI = __DIR__ . '/../../db.ini';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $config = @parse_ini_file(DB_INI);
        if ($config === false || !isset($config['dsn'], $config['user'], $config['pass'])) {
            throw new RuntimeException('db.ini is missing, unreadable or incomplete.');
        }
        $pdo = new PDO($config['dsn'], $config['user'], $config['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function h($v): string { return htmlspecialchars((string) ($v ?? ''), ENT_QUOTES); }
function money($v): string { return '$' . number_format((float) $v, 2); }
function flash_set(string $type, string $msg): void { $_SESSION['flash'] = [$type, $msg]; }
function flash_get(): ?array { $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

// browsing (customers only ever see active products)

function get_categories(): array {
    return db()->query("SELECT DISTINCT category_name FROM product WHERE is_discontinued = 0 ORDER BY category_name")
        ->fetchAll(PDO::FETCH_COLUMN);
}

function get_products(?string $category = null): array {
    $sql = "SELECT product_id, category_name, name, description, price, stock_quantity
            FROM product WHERE is_discontinued = 0";
    $args = [];
    if ($category) { $sql .= ' AND category_name = :c'; $args['c'] = $category; }
    $stmt = db()->prepare($sql . ' ORDER BY name');
    $stmt->execute($args);
    return $stmt->fetchAll();
}

// cart
// returns [success, message]
function add_to_cart(int $cid, int $pid, int $qty): array {
    if ($qty < 1) return [false, 'Enter a quantity of at least 1.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $p = $pdo->prepare("SELECT name FROM product WHERE product_id = :p AND is_discontinued = 0");
        $p->execute(['p' => $pid]);
        $name = $p->fetchColumn();
        if ($name === false) { $pdo->rollBack(); return [false, 'That product is not available.']; }

        $s = $pdo->prepare('SELECT quantity FROM cart_item WHERE customer_id = :c AND product_id = :p FOR UPDATE');
        $s->execute(['c' => $cid, 'p' => $pid]);
        if ($s->fetchColumn() !== false) {
            $q = $pdo->prepare('UPDATE cart_item SET quantity = quantity + :q WHERE customer_id = :c AND product_id = :p');
        } else {
            $q = $pdo->prepare('INSERT INTO cart_item (customer_id, product_id, quantity) VALUES (:c, :p, :q)');
        }
        $q->execute(['c' => $cid, 'p' => $pid, 'q' => $qty]);
        $pdo->commit();
        return [true, "Added {$qty} × {$name} to your cart."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function get_cart(int $cid): array {
    $stmt = db()->prepare(
        'SELECT p.product_id, p.category_name, p.name, p.description, p.price, p.stock_quantity,
                IF(p.is_discontinued = 1, \'discontinued\', \'active\') AS status, ci.quantity
         FROM cart_item ci JOIN product p ON p.product_id = ci.product_id
         WHERE ci.customer_id = :c ORDER BY p.name');
    $stmt->execute(['c' => $cid]);
    return $stmt->fetchAll();
}

function set_cart_quantity(int $cid, int $pid, int $qty): void {
    if ($qty < 1) { remove_from_cart($cid, $pid); return; }
    $stmt = db()->prepare('UPDATE cart_item SET quantity = :q WHERE customer_id = :c AND product_id = :p');
    $stmt->execute(['q' => $qty, 'c' => $cid, 'p' => $pid]);
}

function remove_from_cart(int $cid, int $pid): void {
    $stmt = db()->prepare('DELETE FROM cart_item WHERE customer_id = :c AND product_id = :p');
    $stmt->execute(['c' => $cid, 'p' => $pid]);
}

function log_stock_change(PDO $pdo, int $pid, ?int $empId, ?int $orderId,
                        int $old, int $new, string $event = 'restock'): void {
    
    if (!HISTORY_IN_PHP) return;
    $nextId = next_history_id($pdo);
    $stmt = $pdo->prepare(
        "INSERT INTO product_history (history_id, product_id, event, action, changed_at, employee_id, order_id, old_stock, new_stock)
         VALUES (:hid, :p, :ev, 'UPDATE', NOW(), :e, :o, :old, :new)");
    $stmt->execute([
        'hid' => $nextId,
        'p'   => $pid,
        'ev'  => $event,
        'e'   => $empId,
        'o'   => $orderId,
        'old' => $old,
        'new' => $new,
    ]);
}

// One transaction: verify stock, create order + items, deduct stock, log history, empty the cart.
// returns ['ok' => bool, 'order_id' => ?int, 'problems' => string[]]
function checkout(int $cid): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'SELECT ci.product_id, ci.quantity, p.name, p.price, p.stock_quantity,
                    IF(p.is_discontinued = 1, \'discontinued\', \'active\') AS status
             FROM cart_item ci JOIN product p ON p.product_id = ci.product_id
             WHERE ci.customer_id = :c ORDER BY ci.product_id FOR UPDATE');
        $stmt->execute(['c' => $cid]);
        $items = $stmt->fetchAll();

        $problems = [];
        if (!$items) $problems[] = 'Your cart is empty.';
        foreach ($items as $it) {
            if ($it['status'] !== 'active') {
                $problems[] = "{$it['name']} is no longer available.";
            } elseif ((int) $it['quantity'] > (int) $it['stock_quantity']) {
                $problems[] = "Not enough stock for {$it['name']}: only {$it['stock_quantity']} left.";
            }
        }
        if ($problems) { $pdo->rollBack(); return ['ok' => false, 'order_id' => null, 'problems' => $problems]; }

        $cents = 0;
        foreach ($items as $it) $cents += (int) round((float) $it['price'] * 100) * (int) $it['quantity'];

        // Lock orders within the active checkout transaction so concurrent checkouts do not collide
        $maxOrderId = (int) $pdo->query('SELECT MAX(order_id) FROM orders FOR UPDATE')->fetchColumn();
        if ($maxOrderId <= 0) {
            $orderId = 1;
        } else {
            $maxStr = (string) $maxOrderId;
            if (preg_match('/^9+$/', $maxStr) === 1) {
                $orderId = (int) ('9' . str_repeat('0', strlen($maxStr)));
            } else {
                $orderId = $maxOrderId + 1;
            }
        }

        $pdo->prepare("INSERT INTO orders (order_id, customer_id, order_date, status, total_amount)
                       VALUES (:id, :c, NOW(), 'processing', :t)")
            ->execute([
                'id' => $orderId,
                'c'  => $cid,
                't'  => number_format($cents / 100, 2, '.', ''),
            ]);

        $addItem = $pdo->prepare('INSERT INTO order_item (order_id, line_no, product_id, quantity, unit_price)
                                  VALUES (:o, :l, :p, :q, :u)');
        $line = 0;
        $deduct = $pdo->prepare('UPDATE product SET stock_quantity = stock_quantity - :q WHERE product_id = :p');
        foreach ($items as $it) {
            $addItem->execute([
                'o' => $orderId,
                'l' => ++$line,
                'p' => $it['product_id'],
                'q' => $it['quantity'],
                'u' => $it['price'],
            ]);
            $deduct->execute(['q' => $it['quantity'], 'p' => $it['product_id']]);
            log_stock_change(
                $pdo,
                (int) $it['product_id'],
                null,
                $orderId,
                (int) $it['stock_quantity'],
                (int) $it['stock_quantity'] - (int) $it['quantity']
            );
        }
        $pdo->prepare('DELETE FROM cart_item WHERE customer_id = :c')->execute(['c' => $cid]);
        $pdo->commit();
        return ['ok' => true, 'order_id' => $orderId, 'problems' => []];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// customer orders

// Newest first. Each order gets an 'items' list and 'within_week' (placed in the last 7 days).
function get_orders(int $cid): array {
    $stmt = db()->prepare('SELECT order_id, order_date AS order_time, status, total_amount,
                                  (order_date >= NOW() - INTERVAL 7 DAY) AS within_week
                           FROM orders WHERE customer_id = :c
                           ORDER BY order_date DESC, order_id DESC');
    $stmt->execute(['c' => $cid]);
    $orders = [];
    foreach ($stmt->fetchAll() as $o) { $o['items'] = []; $orders[$o['order_id']] = $o; }

    $stmt = db()->prepare('SELECT oi.order_id, oi.product_id, p.name, oi.unit_price, oi.quantity
                           FROM order_item oi
                           JOIN orders o ON o.order_id = oi.order_id
                           JOIN product p ON p.product_id = oi.product_id
                           WHERE o.customer_id = :c ORDER BY oi.order_id, p.name');
    $stmt->execute(['c' => $cid]);
    foreach ($stmt->fetchAll() as $it) $orders[$it['order_id']]['items'][] = $it;
    return array_values($orders);
}

// Cancel or return an order: one transaction that sets the status, puts the stock back and logs each change.
// $mode is 'cancel' or 'return' (returns only within 7 days). returns [success, message]
function close_order(int $cid, int $orderId, string $mode): array {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT status, (order_date >= NOW() - INTERVAL 7 DAY) AS within_week
                               FROM orders WHERE order_id = :o AND customer_id = :c FOR UPDATE');
        $stmt->execute(['o' => $orderId, 'c' => $cid]);
        $order = $stmt->fetch();
        if (!$order) { $pdo->rollBack(); return [false, 'Order not found.']; }
        $status = strtolower($order['status']);
        if ($mode === 'return') {
            if ($status !== 'delivered') {
                $pdo->rollBack();
                return [false, $status === 'cancelled' ? "Order #{$orderId} is already cancelled."
                                                       : 'Only delivered orders can be returned. You can cancel this order instead.'];
            }
            if (!$order['within_week']) {
                $pdo->rollBack();
                return [false, 'Returns are only accepted within 7 days of the order.'];
            }
        } elseif ($status !== 'processing') {
            $pdo->rollBack();
            return [false, $status === 'cancelled' ? "Order #{$orderId} is already cancelled."
                                                   : 'Delivered orders cannot be cancelled. You can return them within 7 days of ordering.'];
        }

        $stmt = $pdo->prepare('SELECT oi.product_id, oi.quantity, p.stock_quantity
                               FROM order_item oi JOIN product p ON p.product_id = oi.product_id
                               WHERE oi.order_id = :o ORDER BY oi.product_id FOR UPDATE');
        $stmt->execute(['o' => $orderId]);
        $restore = $pdo->prepare('UPDATE product SET stock_quantity = stock_quantity + :q WHERE product_id = :p');
        foreach ($stmt->fetchAll() as $it) {
            $restore->execute(['q' => $it['quantity'], 'p' => $it['product_id']]);
            log_stock_change($pdo, (int) $it['product_id'], null, $orderId,
                (int) $it['stock_quantity'], (int) $it['stock_quantity'] + (int) $it['quantity']);
        }
        $pdo->prepare('UPDATE orders SET status = :s WHERE order_id = :o')
            ->execute(['s' => $mode === 'return' ? RETURNED_STATUS : 'cancelled', 'o' => $orderId]);
        $pdo->commit();
        return [true, "Order #{$orderId} was " . ($mode === 'return' ? 'returned' : 'cancelled') . '.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// History Updates
function next_history_id(PDO $pdo): int {
    $maxId = (int) $pdo->query(
        "SELECT MAX(history_id) FROM product_history WHERE CAST(history_id AS CHAR) LIKE '6%' FOR UPDATE"
    )->fetchColumn();

    if ($maxId <= 0) {
        return 6;
    }

    $maxStr = (string) $maxId;
    if (preg_match('/^69+$/', $maxStr) === 1) {
        // e.g. "69" -> "600", "699" -> "6000", "6999" -> "60000"
        return (int) ('6' . str_repeat('0', strlen($maxStr)));
    }

    return $maxId + 1;
}

// employees: customer orders

// Customers' orders, newest first (optionally one status only), each with its items. Capped at 200 orders.
function get_all_orders(?string $status = null): array {
    $stmt = db()->prepare('SELECT o.order_id, o.order_date AS order_time, o.status, o.total_amount,
                                  c.username, c.first_name, c.last_name
                           FROM orders o JOIN customer c ON c.customer_id = o.customer_id'
                           . ($status ? ' WHERE o.status = :s' : '')
                           . " ORDER BY (LOWER(o.status) = 'delivered') ASC, o.order_date DESC, o.order_id DESC LIMIT 200");
    $stmt->execute($status ? ['s' => $status] : []);
    $orders = [];
    foreach ($stmt->fetchAll() as $o) { $o['items'] = []; $orders[$o['order_id']] = $o; }
    if ($orders) {
        $in = implode(',', array_fill(0, count($orders), '?'));
        $stmt = db()->prepare("SELECT oi.order_id, oi.product_id, p.name, oi.unit_price, oi.quantity
                               FROM order_item oi JOIN product p ON p.product_id = oi.product_id
                               WHERE oi.order_id IN ($in) ORDER BY oi.order_id, oi.line_no");
        $stmt->execute(array_keys($orders));
        foreach ($stmt->fetchAll() as $it) $orders[$it['order_id']]['items'][] = $it;
    }
    return array_values($orders);
}

// A processing order can become 'delivered', or 'cancelled' (which puts its stock back and logs it).
// Delivered and cancelled orders are final here. returns [success, message]
function set_order_status(int $orderId, string $newStatus, int $empId): array {
    if (!in_array($newStatus, ['delivered', 'cancelled'], true)) return [false, 'Unknown status.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT status FROM orders WHERE order_id = :o FOR UPDATE');
        $stmt->execute(['o' => $orderId]);
        $status = $stmt->fetchColumn();
        if ($status === false) { $pdo->rollBack(); return [false, 'Order not found.']; }
        if (strtolower($status) !== 'processing') {
            $pdo->rollBack();
            return [false, "Order #{$orderId} is already {$status}. Only processing orders can be updated."];
        }
        if ($newStatus === 'cancelled') {
            $stmt = $pdo->prepare('SELECT oi.product_id, oi.quantity, p.stock_quantity
                                   FROM order_item oi JOIN product p ON p.product_id = oi.product_id
                                   WHERE oi.order_id = :o ORDER BY oi.product_id FOR UPDATE');
            $stmt->execute(['o' => $orderId]);
            $restore = $pdo->prepare('UPDATE product SET stock_quantity = stock_quantity + :q WHERE product_id = :p');
            foreach ($stmt->fetchAll() as $it) {
                $restore->execute(['q' => $it['quantity'], 'p' => $it['product_id']]);
                log_stock_change($pdo, (int) $it['product_id'], $empId, $orderId,
                    (int) $it['stock_quantity'], (int) $it['stock_quantity'] + (int) $it['quantity']);
            }
        }
        $pdo->prepare('UPDATE orders SET status = :s WHERE order_id = :o')->execute(['s' => $newStatus, 'o' => $orderId]);
        $pdo->commit();
        return [true, $newStatus === 'delivered' ? "Order #{$orderId} marked as delivered."
                                                 : "Order #{$orderId} was cancelled and its stock was restored."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// employees

function get_all_products(): array {
    return db()->query("SELECT product_id, category_name, name, description, price, stock_quantity,
                               restock_thresh AS threshold,
                               IF(is_discontinued = 1, 'discontinued', 'active') AS status
                        FROM product ORDER BY product_id")->fetchAll();
}

// Update stock and write the history row in one transaction. returns [success, message]
function restock_product(int $pid, int $newQty, int $empId): array {
    if ($newQty < 0) return [false, 'Stock cannot be negative.'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT name, stock_quantity FROM product WHERE product_id = :p FOR UPDATE');
        $s->execute(['p' => $pid]);
        $row = $s->fetch();
        if (!$row) { $pdo->rollBack(); return [false, 'Product not found.']; }
        $pdo->prepare('UPDATE product SET stock_quantity = :q WHERE product_id = :p')
            ->execute(['q' => $newQty, 'p' => $pid]);
        log_stock_change($pdo, $pid, $empId, null, (int) $row['stock_quantity'], $newQty);
        $pdo->commit();
        return [true, "{$row['name']} restocked to {$newQty}."];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

// Change a price and write the history row in one transaction. returns [success, message]
function change_price(int $pid, string $newPrice, int $empId): array {
    if (!is_numeric($newPrice) || (float) $newPrice <= 0 || (float) $newPrice > 99999999) {
        return [false, 'Enter a price greater than 0.'];
    }
    $newPrice = number_format((float) $newPrice, 2, '.', '');
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT name, price FROM product WHERE product_id = :p FOR UPDATE');
        $s->execute(['p' => $pid]);
        $row = $s->fetch();
        if (!$row) { $pdo->rollBack(); return [false, 'Product not found.']; }
        if ((float) $row['price'] === (float) $newPrice) { $pdo->rollBack(); return [false, 'That is already the current price.']; }
        $pdo->prepare('UPDATE product SET price = :n WHERE product_id = :p')->execute(['n' => $newPrice, 'p' => $pid]);
        if (HISTORY_IN_PHP) {
            $nextId = next_history_id($pdo);
            $pdo->prepare("INSERT INTO product_history (history_id, product_id, event, action, changed_at, employee_id, old_price, new_price)
                           VALUES (:hid, :p, 'price_change', 'UPDATE', NOW(), :e, :old, :new)")
                ->execute([
                    'hid' => $nextId,
                    'p'   => $pid,
                    'e'   => $empId,
                    'old' => $row['price'],
                    'new' => $newPrice,
                ]);
        }
        $pdo->commit();
        return [true, "{$row['name']} is now \$" . $newPrice . '.'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function get_history(?int $pid = null): array {
    $stmt = db()->prepare('SELECT h.history_id, h.product_id, h.event, h.changed_at, h.employee_id, h.order_id,
                                  h.old_price, h.new_price, h.old_stock, h.new_stock, o.status AS order_status
                           FROM product_history h LEFT JOIN orders o ON o.order_id = h.order_id'
                           . ($pid ? ' WHERE h.product_id = :p' : '') . ' ORDER BY h.changed_at DESC, h.history_id DESC');
    $stmt->execute($pid ? ['p' => $pid] : []);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$r) {
        $r['by'] = $r['employee_id'] ? 'Employee #' . $r['employee_id'] : ($r['order_id'] ? 'Customer' : '—');
    }
    unset($r);
    return [
        'price' => array_values(array_filter($rows, fn($r) => $r['new_price'] !== null)),
        'stock' => array_values(array_filter($rows, fn($r) => $r['new_stock'] !== null)),
    ];
}

// sign up

function username_taken(string $username): bool {
    foreach (['employee', 'customer'] as $table) {   // login checks both tables, so names must be unique across both
        $stmt = db()->prepare("SELECT 1 FROM {$table} WHERE username = :u");
        $stmt->execute(['u' => $username]);
        if ($stmt->fetchColumn()) return true;
    }
    return false;
}

// customer_id is not auto-numbered: next ID is max + 1, except after 3999 the numbering jumps to 30000.
// The transaction + FOR UPDATE keeps two sign-ups at the same moment from picking the same ID.
function create_customer(string $username, string $password, string $first, string $last, string $address): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $max = (int) $pdo->query('SELECT MAX(customer_id) FROM customer FOR UPDATE')->fetchColumn();
        $newId = $max === 3999 ? 30000 : $max + 1;
        $pdo->prepare('INSERT INTO customer (customer_id, username, password_hash, first_name, last_name, shipping_address)
                       VALUES (:id, :u, :h, :f, :l, :a)')
            ->execute(['id' => $newId, 'u' => $username, 'h' => hash('sha256', $password), 'f' => $first,
                       'l' => $last, 'a' => $address]);
        $pdo->commit();
        return $newId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}