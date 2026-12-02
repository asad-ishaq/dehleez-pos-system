<?php
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['auth_user']['user_id'])) {
    $requested = basename($_SERVER['PHP_SELF'] ?? 'index.php');
    header('Location: login.php?next=' . urlencode($requested));
    exit;
}
