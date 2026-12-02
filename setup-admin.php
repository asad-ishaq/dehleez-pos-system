<?php
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once __DIR__ . '/config/database.php';
$notice = '';
$error = '';
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS Users (
        user_id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(120) NOT NULL,
        username VARCHAR(60) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        role ENUM('Root Admin','Admin','Cashier','Inventory Manager') NOT NULL DEFAULT 'Admin',
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $count = (int)$pdo->query("SELECT COUNT(*) FROM Users")->fetchColumn();
    if ($count > 0) {
        header('Location: login.php');
        exit;
    }
} catch (PDOException $e) {
    $error = 'Could not prepare the user table. Check your database connection.';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {
    $name = trim($_POST['full_name'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    if ($name === '' || $username === '' || strlen($password) < 8) {
        $error = 'Fill all fields. Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        try {
            $stmt = $pdo->prepare("INSERT INTO Users (full_name, username, password_hash, role, is_active) VALUES (?, ?, ?, 'Root Admin', 1)");
            $stmt->execute([$name, $username, password_hash($password, PASSWORD_DEFAULT)]);
            header('Location: login.php?created=1');
            exit;
        } catch (PDOException $e) {
            $error = 'Could not create account. Username may already be in use.';
        }
    }
}
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>First-time setup | Dehleez POS</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#101216;color:#f1f2f4;font-family:Arial,sans-serif;display:grid;place-items:center;padding:22px}.card{width:min(100%,460px);background:#191d23;border:1px solid #2b3038;border-radius:16px;padding:36px}.brand{font-size:28px;font-weight:800;letter-spacing:3px}.brand span{color:#d4b477}.eyebrow{color:#d4b477;font-size:11px;letter-spacing:2px;margin:9px 0 28px}h1{font-size:24px;margin:0 0 8px}p{color:#929baa;font-size:14px;line-height:1.5;margin-bottom:22px}label{display:block;font-size:13px;color:#c5cad2;margin:16px 0 8px}input{width:100%;padding:13px;border-radius:8px;border:1px solid #343a44;background:#111419;color:#fff;font-size:15px}button{width:100%;margin-top:23px;padding:14px;border:0;border-radius:8px;background:#d4b477;color:#171717;font-weight:700;cursor:pointer}.error{padding:12px;border-radius:8px;background:#49272a;color:#ffd5d8;font-size:13px;margin:15px 0}
</style></head><body><main class="card"><div class="brand">DEHLEEZ<span>.</span></div><div class="eyebrow">ONE-TIME ADMIN SETUP</div><h1>Create Root Admin</h1><p>This setup page is available only until the first account is created. Choose a strong password and keep it private.</p>
<?php if ($error): ?><div class="error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
<form method="post"><label>Full name</label><input name="full_name" required maxlength="120"><label>Username</label><input name="username" required maxlength="60" autocomplete="username"><label>Password (8+ characters)</label><input type="password" name="password" required minlength="8" autocomplete="new-password"><label>Confirm password</label><input type="password" name="confirm_password" required minlength="8" autocomplete="new-password"><button type="submit">Create Root Admin</button></form></main></body></html>
