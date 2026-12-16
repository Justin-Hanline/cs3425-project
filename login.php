<?php
// Visiting the login page (including via "Log Out") ends any existing session
session_start();
$_SESSION = [];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login</title>
    <link rel="icon" type="image/jpeg" href="image_79856949.jpg">
    <link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="login-card">
    <h2>Sign In</h2>
    <?php if (!empty($_GET['registered'])): ?>
        <p class="success">Your account was created. Please log in.</p>
    <?php endif; ?>
    <form id="loginForm">
        <div class="form-group">
            <label for="username">Username</label>
            <input type="text" id="username" required autocomplete="username">
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <div class="password-wrapper">
                <input type="password" id="password" required autocomplete="current-password">
                <button type="button" class="toggle-btn" id="togglePassword">Show</button>
            </div>
        </div>
        <button type="submit">Log In</button>
        <a class="cancel" href="common.php">Cancel</a>
    </form>
    <div id="message"></div>
    <p class="note">New customer? <a href="signup.php">Create an account</a></p>
</div>

<script>
    // Show/Hide Password Toggle
    const passwordInput = document.getElementById('password');
    const toggleBtn = document.getElementById('togglePassword');

    toggleBtn.addEventListener('click', () => {
        const isPassword = passwordInput.type === 'password';
        passwordInput.type = isPassword ? 'text' : 'password';
        toggleBtn.textContent = isPassword ? 'Hide' : 'Show';
    });

    // Handle Login Submission
    document.getElementById('loginForm').addEventListener('submit', async (e) => {
        e.preventDefault();
        const username = document.getElementById('username').value;
        const password = passwordInput.value;
        const messageEl = document.getElementById('message');

        messageEl.style.color = '#6b7280';
        messageEl.textContent = 'Signing in...';

        try {
            const response = await fetch('./auth.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ username, password })
            });

            const data = await response.json();
            messageEl.style.color = response.ok ? '#16a34a' : '#dc2626';
            messageEl.textContent = data.message;

            if (response.ok && data.mustChangePassword) {
                setTimeout(() => {
                    window.location.href = './change-password.php';
                }, 600);
                return;
            }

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
            console.error('Login request failed:', err);
            messageEl.style.color = '#dc2626';
            messageEl.textContent = 'Request failed—check server logs or connection.';
        }
    });
</script>

</body>
</html>