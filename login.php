<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . '/config/database.php';

$error = '';
$next = basename($_GET['next'] ?? $_POST['next'] ?? 'index.php');
$allowed = ['index.php','products.php','barcodes.php','inventory.php','inventory-history.php',
    'sales.php','new-sale.php','customers.php','employees.php','vouchers.php','payments.php'];
if (!in_array($next, $allowed, true)) { $next = 'index.php'; }

try {
    $pdo->query("SELECT 1 FROM Users LIMIT 1");
    $usersReady = true;
} catch (PDOException $e) {
    $usersReady = false;
}
if (!$usersReady) {
    header('Location: setup-admin.php');
    exit;
}
if (!empty($_SESSION['auth_user']['user_id'])) {
    header('Location: ' . $next);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } else {
        $stmt = $pdo->prepare("SELECT user_id, full_name, username, password_hash, role, is_active FROM Users WHERE username = ? LIMIT 1");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($user && (int)$user['is_active'] === 1 && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['auth_user'] = [
                'user_id' => (int)$user['user_id'],
                'full_name' => $user['full_name'],
                'username' => $user['username'],
                'role' => $user['role']
            ];
            header('Location: ' . $next);
            exit;
        }
        $error = 'Incorrect username or password, or this account is disabled.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sign in | Dehleez POS</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#101216;color:#f1f2f4;font-family:Arial,sans-serif;display:grid;place-items:center;padding:22px}
.card{width:min(100%,420px);background:#191d23;border:1px solid #2b3038;border-radius:16px;padding:36px;box-shadow:0 18px 55px #0005}
.brand{font-size:28px;font-weight:800;letter-spacing:3px}.brand span{color:#d4b477}.eyebrow{color:#d4b477;font-size:11px;letter-spacing:2px;margin:9px 0 30px}
h1{font-size:25px;margin:0 0 8px}p.sub{color:#929baa;margin:0 0 26px;font-size:14px}
label{display:block;font-size:13px;color:#c5cad2;margin:17px 0 8px}
input{width:100%;padding:13px 14px;border-radius:8px;border:1px solid #343a44;background:#111419;color:#fff;font-size:15px}
button{width:100%;margin-top:24px;padding:14px;border:0;border-radius:8px;background:#d4b477;color:#171717;font-weight:700;font-size:15px;cursor:pointer}
.error{padding:12px;border-radius:8px;background:#49272a;color:#ffd5d8;font-size:13px;margin:16px 0}
</style>
</head>
<body><main class="card">
<div class="brand">DEHLEEZ<span>.</span></div><div class="eyebrow">MANAGEMENT SYSTEM</div>
<h1>Welcome back</h1><p class="sub">Sign in to access your store dashboard.</p>
<?php if ($error): ?><div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<form method="post" autocomplete="on">
<input type="hidden" name="next" value="<?= htmlspecialchars($next, ENT_QUOTES, 'UTF-8') ?>">
<label for="username">Username</label><input id="username" name="username" required autocomplete="username" autofocus>
<label for="password">Password</label><input id="password" name="password" type="password" required autocomplete="current-password">
<button type="submit">Sign in</button>
</form></main></body></html>
