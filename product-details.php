<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    die("Invalid product ID.");
}

// Fetch product information
$stmt = $pdo->prepare("
    SELECT p.*, c.category_name
    FROM Products p
    LEFT JOIN Categories c
        ON p.category_id = c.category_id
    WHERE p.product_id = ?
");

$stmt->execute([$id]);
$product = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$product) {
    die("Product not found.");
}

// Fetch variants and stock
$stmt = $pdo->prepare("
    SELECT
        pv.variant_id,
        pv.sku,
        pv.color,
        pv.size,
        i.stock_quantity,
        i.reorder_level
    FROM Product_Variants pv
    LEFT JOIN Inventory i
        ON pv.variant_id = i.variant_id
    WHERE pv.product_id = ?
    ORDER BY pv.color,
        FIELD(pv.size, 'S', 'M', 'L', 'XL')
");

$stmt->execute([$id]);
$variants = $stmt->fetchAll(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$totalStock = array_sum(array_map(
    fn($v) => (int)($v['stock_quantity'] ?? 0),
    $variants
));
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dehleez | <?= e($product['product_name']) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>

<div class="dashboard">

    <aside class="sidebar">
        <div class="brand">
            <h2>DEHLEEZ<span>.</span></h2>
            <p>MANAGEMENT SYSTEM</p>
        </div>

        <nav>
            <a href="index.php">Dashboard</a>
            <a href="products.php" class="active">Products</a>
            <a href="#">Inventory</a>
            <a href="#">Sales</a>
            <a href="#">Customers</a>
            <a href="#">Employees</a>
            <a href="#">Vouchers</a>
            <a href="#">Payments</a>
        </nav>

        <div class="sidebar-footer">
            <span>DEHLEEZ POS</span>
            <small>Version 1.0</small>
        </div>
    </aside>

    <main class="main-content">

        <header class="topbar">
            <div>
                <p class="eyebrow">CATALOGUE MANAGEMENT</p>
                <h1>Product Details</h1>
            </div>
        </header>

        <p style="margin-bottom:20px">
            <a class="back-link" href="products.php">
                ← Back to Products
            </a>
        </p>

        <section class="welcome">
            <div>
                <p class="eyebrow">PRODUCT #<?= (int)$product['product_id'] ?></p>
                <h2><?= e($product['product_name']) ?></h2>
                <p><?= e($product['category_name'] ?? 'Uncategorized') ?></p>
            </div>

            <span class="status">
                <?= $product['is_active'] ? 'ACTIVE' : 'INACTIVE' ?>
            </span>
        </section>

        <section class="stats-grid">

            <div class="stat-card">
                <p>Cost Price</p>
                <h2>Rs. <?= number_format((float)$product['cost_price'], 0) ?></h2>
            </div>

            <div class="stat-card">
                <p>Selling Price</p>
                <h2>Rs. <?= number_format((float)$product['selling_price'], 0) ?></h2>
            </div>

            <div class="stat-card">
                <p>Total Variants</p>
                <h2><?= count($variants) ?></h2>
            </div>

            <div class="stat-card">
                <p>Total Stock</p>
                <h2><?= $totalStock ?></h2>
            </div>

        </section>

        <section class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">SIZE & COLOUR BREAKDOWN</p>
                    <h3>Product Variants</h3>
                </div>
                <span class="muted">
                    <?= count($variants) ?> variants
                </span>
            </div>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>SKU</th>
                            <th>COLOUR</th>
                            <th>SIZE</th>
                            <th>STOCK</th>
                            <th>REORDER LEVEL</th>
                            <th>STATUS</th>
                        </tr>
                    </thead>

                    <tbody>
                    <?php foreach ($variants as $variant): ?>
                        <?php
                        $stock = $variant['stock_quantity'];
                        $isLow = $stock === null ||
                            $stock <= $variant['reorder_level'];
                        ?>
                        <tr>
                            <td><?= e($variant['sku']) ?></td>
                            <td><?= e($variant['color']) ?></td>
                            <td><?= e($variant['size']) ?></td>
                            <td><?= $stock === null ? 'N/A' : (int)$stock ?></td>
                            <td><?= $variant['reorder_level'] === null
                                ? 'N/A'
                                : (int)$variant['reorder_level'] ?></td>
                            <td>
                                <span class="<?= $isLow ? 'stock-low' : 'order-status' ?>">
                                    <?= $isLow ? 'Low Stock' : 'In Stock' ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (!$variants): ?>
                        <tr>
                            <td colspan="6">No variants found.</td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

        </section>

        <footer>DEHLEEZ POS · Product Details</footer>

    </main>
</div>

</body>
</html>
