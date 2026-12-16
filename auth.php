<?php
declare(strict_types=1);

require_once __DIR__ . '/session.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['message' => 'Method not allowed.']);
    exit;
}

function verifySha256Hex(string $password, string $storedHash): bool {
    $actualHex = hash('sha256', $password);
    return hash_equals(strtolower(trim($storedHash)), strtolower($actualHex));
}

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput ?: '', true);

$username = is_array($data) && isset($data['username']) ? (string) $data['username'] : '';
$password = is_array($data) && isset($data['password']) ? (string) $data['password'] : '';
// Only change-password.php sends newPassword
$isChange = is_array($data) && array_key_exists('newPassword', $data);
$newPassword = $isChange ? (string) $data['newPassword'] : '';

// A password change requires a login, and only applies to the logged-in account
if ($isChange) {
    if (empty($_SESSION['username'])) {
        http_response_code(401);
        echo json_encode(['message' => 'Please log in again.']);
        exit;
    }
    $username = (string) $_SESSION['username'];
}

if ($username === '' || $password === '') {
    http_response_code(400);
    echo json_encode(['message' => 'Username and password are required.']);
    exit;
}

if ($isChange && strlen($newPassword) < 8) {
    http_response_code(400);
    echo json_encode(['message' => 'The new password must be at least 8 characters.']);
    exit;
}

if ($isChange && $newPassword === '') {
    http_response_code(400);
    echo json_encode(['message' => 'Enter a new password.']);
    exit;
}

if ($isChange && $newPassword === $password) {
    http_response_code(400);
    echo json_encode(['message' => 'New password must be different from the old password.']);
    exit;
}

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

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // 1. Check employee table
    $stmtEmp = $pdo->prepare('SELECT * FROM employee WHERE username = :username');
    $stmtEmp->execute(['username' => $username]);
    $employee = $stmtEmp->fetch();

    // 2. Check customer table
    $stmtCus = $pdo->prepare('SELECT * FROM customer WHERE username = :username');
    $stmtCus->execute(['username' => $username]);
    $customer = $stmtCus->fetch();

    // 3. Verify passwords safely if the account exists
    $matchEmp = $employee ? verifySha256Hex($password, (string) $employee['password_hash']) : false;
    $matchCus = $customer ? verifySha256Hex($password, (string) $customer['password_hash']) : false;

    // When changing a password, only the logged-in role's account counts
    if ($isChange) {
        $matchEmp = $matchEmp && $_SESSION['role'] === 'employee';
        $matchCus = $matchCus && $_SESSION['role'] === 'customer';
    }

    if (!$matchEmp && !$matchCus) {
        http_response_code(401);
        echo json_encode(['message' => 'Invalid username or password.']);
        exit;
    }

    $role = $matchEmp ? 'employee' : 'customer';
    $name = $matchEmp ? $employee['username'] : $customer['username'];
    $mustChange = false;

    if ($isChange) {
        // $role is one of two fixed strings, so it is safe to use as the table name
        $extra = $role === 'employee' ? ', must_change_password = 0' : '';
        $update = $pdo->prepare("UPDATE {$role} SET password_hash = :hash{$extra} WHERE username = :username");
        $update->execute(['hash' => hash('sha256', $newPassword), 'username' => $name]);
        $message = 'Password changed.';
    } else {
        if ($role === 'employee') {
            $stmtMust = $pdo->prepare('SELECT must_change_password FROM employee WHERE username = :username');
            $stmtMust->execute(['username' => $name]);
            $mustChange = (bool) $stmtMust->fetchColumn();
        }
        $message = 'Welcome, ' . $name . '!';
    }

    // New session ID on login or password change; drop anything left from before
    session_regenerate_id(true);
    $_SESSION = [];
    if ($role === 'employee') {
        $_SESSION['employee_id'] = $employee['employee_id'] ?? null;
    } else {
        $_SESSION['customer_id'] = $customer['customer_id'] ?? null;
    }
    $_SESSION['username'] = $name;
    $_SESSION['role'] = $role;
    $_SESSION['must_change_password'] = $mustChange;

    echo json_encode([
        'message' => $message,
        'role' => $role,
        'mustChangePassword' => $mustChange,
    ]);
} catch (Throwable $err) {
    error_log($err->getMessage());
    http_response_code(500);
    echo json_encode(['message' => 'Database connection error.']);
}?>