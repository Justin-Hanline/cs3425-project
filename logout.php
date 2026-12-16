<?php
require_once __DIR__ . '/helpers.php';

// End the session completely, then start a clean one just to carry the message
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
}
session_destroy();
session_start();
session_regenerate_id(true);
flash_set('ok', 'You have been logged out.');
header('Location: ./common.php');
exit;