<?php
require_once __DIR__ . '/session.php';
require_login();
$forced = !empty($_SESSION['must_change_password']);
$home = ($_SESSION['role'] ?? '') === 'employee' ? 'emp_main.php' : 'cust_main.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password</title>
    <link rel="icon" type="image/jpeg" href="image_79856949.jpg">
    <link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="pass-card">
    <h2>Change Password</h2>
    <?php if ($forced): ?><p class="note">You must choose a new password before you can continue.</p><?php endif; ?>
    <form id="passChange">
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" value="<?= htmlspecialchars($_SESSION['username']) ?>" readonly autocomplete="username">
        </div>
        <div class="form-group">
            <label for="password">Old Password</label>
            <div class="password-wrapper">
                <input type="password" id="password" required autocomplete="current-password">
                <button type="button" class="toggle-btn" id="togglePassword">Show</button>
            </div>
        </div>
        <div class="form-group">
            <label for="newPassword">New Password</label>
            <div class="password-wrapper">
                <input type="password" id="newPassword" required autocomplete="new-password">
                <button type="button" class="toggle-btn" id="toggleNewPassword">Show</button>
            </div>
        </div>
        <div class="form-group">
            <label for="confirmPassword">Confirm New Password</label>
            <div class="password-wrapper">
                <input type="password" id="confirmPassword" required autocomplete="new-password">
                <button type="button" class="toggle-btn" id="toggleConfirm">Show</button>
            </div>
        </div>
        <button type="submit">Change Password</button>
        <?php if (!$forced): ?><a class="cancel" href="<?= $home ?>">Cancel</a><?php endif; ?>
    </form>
    <div id="message"></div>
</div>

<script>
    // Show/Hide Password Toggles
    const passwordInput = document.getElementById('password');
    const newPasswordInput = document.getElementById('newPassword');
    const confirmInput = document.getElementById('confirmPassword');

    function addToggle(buttonId, input) {
        const button = document.getElementById(buttonId);
        button.addEventListener('click', () => {
            const isPassword = input.type === 'password';
            input.type = isPassword ? 'text' : 'password';
            button.textContent = isPassword ? 'Hide' : 'Show';
        });
    }

    addToggle('togglePassword', passwordInput);
    addToggle('toggleNewPassword', newPasswordInput);
    addToggle('toggleConfirm', confirmInput);

    // Handle Password Change
    document.getElementById('passChange').addEventListener('submit', async (e) => {
        e.preventDefault();
        const username = document.getElementById('username').value;
        const password = passwordInput.value;
        const newPassword = newPasswordInput.value;
        const messageEl = document.getElementById('message');

        const problem = newPassword.length < 8 ? 'The new password must be at least 8 characters.'
            : newPassword !== confirmInput.value ? 'The two new passwords do not match.' : '';
        if (problem) {
            messageEl.style.color = '#dc2626';
            messageEl.textContent = problem;
            return;
        }

        if (newPassword === password) {
            messageEl.style.color = '#dc2626';
            messageEl.textContent = 'New password must be different from the old password.';
            return;
        }

        messageEl.style.color = '#6b7280';
        messageEl.textContent = 'Changing Password...';

        try {
            const response = await fetch('./auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ username, password, newPassword })
            });

            const data = await response.json();
            messageEl.style.color = response.ok ? '#16a34a' : '#dc2626';
            messageEl.textContent = data.message;

            if (response.ok && data.role === 'customer') {
                setTimeout(() => {
                    window.location.href = './cust_main.php';
                }, 600);
            }

            if (response.ok && data.role === 'employee') {
                setTimeout (() => {
                    window.location.href = './emp_main.php';
                }, 600);
            }

        } catch (err) {
            console.error('Password change failed:', err);
            messageEl.style.color = '#dc2626';
            messageEl.textContent = 'Request failed—check server logs or connection.';
        }
    });
</script>

</body>
</html>