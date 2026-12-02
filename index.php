<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

// Dashboard statistics
$totalProducts = $pdo->query(
    "SELECT COUNT(*) FROM Products"
)->fetchColumn();

$totalCustomers = $pdo->query(
    "SELECT COUNT(*) FROM Customers"
)->fetchColumn();

$totalOrders = $pdo->query(
    "SELECT COUNT(*) FROM Sales"
)->fetchColumn();

$totalRevenue = $pdo->query(
    "SELECT COALESCE(SUM(total_amount), 0) FROM Sales"
)->fetchColumn();

$lowStock = $pdo->query(
    "SELECT COUNT(*) FROM Inventory
     WHERE stock_quantity <= reorder_level"
)->fetchColumn();

// Recent orders
$recentOrders = $pdo->query(
    "SELECT s.sale_id, s.sale_date,
            s.order_status, s.order_type,
            s.total_amount,
            c.customer_name
     FROM Sales s
     LEFT JOIN Customers c
        ON s.customer_id = c.customer_id
     ORDER BY s.sale_date DESC
     LIMIT 5"
)->fetchAll(PDO::FETCH_ASSOC);

// Low stock products
$lowStockProducts = $pdo->query(
    "SELECT p.product_name, pv.color,
            pv.size, i.stock_quantity
     FROM Inventory i
     JOIN Product_Variants pv
        ON i.variant_id = pv.variant_id
     JOIN Products p
        ON pv.product_id = p.product_id
     WHERE i.stock_quantity <= i.reorder_level
     ORDER BY i.stock_quantity ASC
     LIMIT 5"
)->fetchAll(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dehleez | Dashboard</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="dashboard">

    <?php
$activePage = "dashboard";
include "includes/sidebar.php";
?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <p class="eyebrow">OVERVIEW</p>
                <h1>Dashboard</h1>
            </div>

            <div class="admin">
                <div class="avatar">A</div>
                <div>
                    <strong><?= htmlspecialchars($_SESSION['auth_user']['full_name'] ?? 'Administrator', ENT_QUOTES, 'UTF-8') ?></strong>
                    <small>Store Management</small>
                </div>
            </div>
        </header>

        <section class="welcome">
            <div>
                <p class="eyebrow">DEHLEEZ MANAGEMENT</p>
                <h2>Welcome back.</h2>
                <p>Here's what's happening with your store today.</p>
            </div>
            <span class="status">SYSTEM ONLINE</span>
        </section>

        <section class="stats-grid">

            <div class="stat-card">
                <p>Total Revenue</p>
                <h2>Rs. <?= number_format((float)$totalRevenue, 0) ?></h2>
                <small>Across all recorded sales</small>
            </div>

            <div class="stat-card">
                <p>Total Orders</p>
                <h2><?= number_format((int)$totalOrders) ?></h2>
                <small>Recorded transactions</small>
            </div>

            <div class="stat-card">
                <p>Total Customers</p>
                <h2><?= number_format((int)$totalCustomers) ?></h2>
                <small>Registered customers</small>
            </div>

            <div class="stat-card">
                <p>Low Stock Variants</p>
                <h2><?= number_format((int)$lowStock) ?></h2>
                <small>Require stock attention</small>
            </div>

        </section>

        <section class="content-grid">

            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">TRANSACTIONS</p>
                        <h3>Recent Orders</h3>
                    </div>
                    <span class="muted">Latest 5</span>
                </div>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Customer</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Amount</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($recentOrders as $order): ?>
                            <tr>
                                <td>#<?= e($order['sale_id']) ?></td>
                                <td><?= e($order['customer_name'] ?? 'Guest') ?></td>
                                <td><?= e($order['order_type']) ?></td>
                                <td>
                                    <span class="order-status">
                                        <?= e($order['order_status']) ?>
                                    </span>
                                </td>
                                <td>Rs. <?= number_format((float)$order['total_amount'], 0) ?></td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$recentOrders): ?>
                            <tr>
                                <td colspan="5">No orders found.</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="panel">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">INVENTORY</p>
                        <h3>Stock Alerts</h3>
                    </div>
                    <span class="alert-count"><?= (int)$lowStock ?> alerts</span>
                </div>

                <?php if ($lowStockProducts): ?>
                    <?php foreach ($lowStockProducts as $item): ?>
                        <div class="stock-item">
                            <div>
                                <strong><?= e($item['product_name']) ?></strong>
                                <small>
                                    <?= e($item['color']) ?> /
                                    <?= e($item['size']) ?>
                                </small>
                            </div>
                            <span class="stock-number">
                                <?= (int)$item['stock_quantity'] ?> left
                            </span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="empty-state">All variants are sufficiently stocked.</p>
                <?php endif; ?>
            </div>

        </section>

        <footer>
            DEHLEEZ POS &nbsp;·&nbsp; Inventory and Sales Management
        </footer>

    </main>
</div>

</body>
</html>
