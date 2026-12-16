<?php
require_once __DIR__ . '/helpers.php';
// Visiting this page ends any existing session
$_SESSION = [];

$f = ['username' => '', 'first_name' => '', 'last_name' => '', 'email' => '', 'shipping_address' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($f as $k => $_) $f[$k] = trim((string) ($_POST[$k] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    foreach ($f as $v) if ($v === '') { $errors[] = 'Please fill in every field.'; break; }
    if (strlen($password) < 8) $errors[] = 'The password must be at least 8 characters.';
    if ($password !== $confirm) $errors[] = 'The two passwords do not match.';
    if ($f['email'] !== '' && !filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'Enter a valid email address.';
    if (!$errors && username_taken($f['username'])) $errors[] = 'That username is already taken.';

    if (!$errors) {
        try {
            create_customer($f['username'], $password, $f['first_name'], $f['last_name'], $f['email'], $f['shipping_address']);
            header('Location: ./login.php?registered=1');
            exit;
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') throw $e;     // duplicate key: someone took the name a moment ago
            $errors[] = 'That username is already taken.';
        }
    }
}

function text_field(string $id, string $label, array $f, string $type = 'text'): void { ?>
        <div class="form-group">
            <label for="<?= $id ?>"><?= $label ?></label>
            <input type="<?= $type ?>" id="<?= $id ?>" name="<?= $id ?>" value="<?= h($f[$id]) ?>" required>
        </div>
<?php }

function password_field(string $id, string $label, string $autocomplete = 'new-password'): void { ?>
        <div class="form-group">
            <label for="<?= $id ?>"><?= $label ?></label>
            <div class="password-wrapper">
                <input type="password" id="<?= $id ?>" name="<?= $id ?>" required autocomplete="<?= $autocomplete ?>">
                <button type="button" class="toggle-btn">Show</button>
            </div>
        </div>
<?php } ?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign Up</title>
    <link rel="icon" type="image/jpeg" href="image_79856949.jpg">
    <link rel="stylesheet" href="auth.css">
</head>
<body>
    <div class="login-card">
        <h2>Create an Account</h2>
        <?php foreach (array_unique($errors) as $e): ?><p class="error"><?= h($e) ?></p><?php endforeach; ?>
        <form method="post">
            <?php text_field('username', 'Username', $f); ?>
            <?php password_field('password', 'Password (at least 8 characters)'); ?>
            <?php password_field('confirm', 'Confirm Password'); ?>
            <?php text_field('first_name', 'First Name', $f); ?>
            <?php text_field('last_name', 'Last Name', $f); ?>
            <?php text_field('email', 'Email', $f, 'email'); ?>
            <?php text_field('shipping_address', 'Shipping Address', $f); ?>
            <button type="submit">Sign Up</button>
            <a class="cancel" href="common.php">Cancel</a>
        </form>
        <p class="note">Employees: your account is created by an administrator. Log in with the temporary password you were given and you will be asked to choose a new one.</p>
        <p class="note">Already have an account? <a href="login.php">Log in</a></p>
    </div>
    <script>
        document.querySelectorAll('.toggle-btn').forEach((button) => {
            button.addEventListener('click', () => {
                const input = button.previousElementSibling;
                const hidden = input.type === 'password';
                input.type = hidden ? 'text' : 'password';
                button.textContent = hidden ? 'Hide' : 'Show';
            });
        });
    </script>
</body>
</html>