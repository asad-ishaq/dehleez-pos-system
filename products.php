<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

// HTML escaping helper
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// CSV formula injection protection
function csvSafe($value) {
    $value = (string)$value;

    if (preg_match('/^[=\+\-@\t\r]/', $value)) {
        return "'" . $value;
    }

    return $value;
}

// Search
$search = trim($_GET['search'] ?? '');

// --------------------------------------------------
// PRODUCTS QUERY
// --------------------------------------------------

$sql = "
    SELECT
        p.product_id,
        p.product_name,
        c.category_name,
        p.selling_price,
        p.cost_price,
        p.is_active,
        COUNT(pv.variant_id) AS total_variants
    FROM Products p
    LEFT JOIN Categories c
        ON p.category_id = c.category_id
    LEFT JOIN Product_Variants pv
        ON p.product_id = pv.product_id
    WHERE p.product_name LIKE :search
    GROUP BY
        p.product_id,
        p.product_name,
        c.category_name,
        p.selling_price,
        p.cost_price,
        p.is_active
    ORDER BY p.product_id
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['search' => "%$search%"]);
$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------------
// EXPORT PRODUCTS TO CSV
// --------------------------------------------------

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Fetch complete matching product records
    $exportSql = "
        SELECT
            p.product_id,
            p.product_name,
            c.category_name,
            p.cost_price,
            p.selling_price,
            COUNT(pv.variant_id) AS total_variants,
            p.is_active
        FROM Products p
        LEFT JOIN Categories c
            ON p.category_id = c.category_id
        LEFT JOIN Product_Variants pv
            ON p.product_id = pv.product_id
        WHERE p.product_name LIKE :search
        GROUP BY
            p.product_id,
            p.product_name,
            c.category_name,
            p.cost_price,
            p.selling_price,
            p.is_active
        ORDER BY p.product_id
    ";

    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute(['search' => "%$search%"]);

    $exportProducts = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'dehleez_products_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // Column headings
    fputcsv($output, [
        'Product ID',
        'Product Name',
        'Category',
        'Cost Price (PKR)',
        'Selling Price (PKR)',
        'Total Variants',
        'Status'
    ]);

    // Product records
    foreach ($exportProducts as $product) {

        fputcsv($output, [
            (int)$product['product_id'],
            csvSafe($product['product_name']),
            csvSafe($product['category_name'] ?? ''),
            (float)$product['cost_price'],
            (float)$product['selling_price'],
            (int)$product['total_variants'],
            $product['is_active'] ? 'Active' : 'Inactive'
        ]);
    }

    fclose($output);
    exit;
}

// --------------------------------------------------
// SUMMARY
// --------------------------------------------------

$totalVariants = (int)$pdo->query(
    "SELECT COUNT(*) FROM Product_Variants"
)->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dehleez | Products</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .export-button {
            display: inline-block;
            padding: 11px 18px;
            background: #193328;
            color: #a5e4bf;
            border: 1px solid #285640;
            border-radius: 6px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 600;
        }

        .export-button:hover {
            background: #244735;
        }
    </style>
</head>

<body>

<div class="dashboard">

    <?php
        $activePage = "products";
        include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <p class="eyebrow">CATALOGUE MANAGEMENT</p>
                <h1>Products</h1>
            </div>
        </header>

        <section class="welcome">
            <div>
                <p class="eyebrow">DEHLEEZ COLLECTION</p>
                <h2>Product Catalogue</h2>
                <p>Manage your clothing products and their variants.</p>
            </div>

            <span class="status">DATABASE CONNECTED</span>
        </section>

        <section class="stats-grid">

            <div class="stat-card">
                <p>Total Products</p>
                <h2><?= count($products) ?></h2>
                <small>Matching catalogue entries</small>
            </div>

            <div class="stat-card">
                <p>Total Variants</p>
                <h2><?= number_format($totalVariants) ?></h2>
                <small>Sizes and colours</small>
            </div>

        </section>

        <section class="panel">

            <div class="panel-heading">

                <div>
                    <p class="eyebrow">ALL ITEMS</p>
                    <h3>Products List</h3>
                </div>

                <span class="muted">
                    <?= count($products) ?> products found
                </span>

            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search products..."
                    value="<?= e($search) ?>"
                >

                <button type="submit">Search</button>

                <a href="products.php">Reset</a>

                <button
                    type="submit"
                    name="export"
                    value="csv"
                    class="export-button"
                >
                    Export CSV
                </button>

            </form>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>PRODUCT NAME</th>
                            <th>CATEGORY</th>
                            <th>COST PRICE</th>
                            <th>SELLING PRICE</th>
                            <th>VARIANTS</th>
                            <th>STATUS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($products as $product): ?>

                        <tr>

                            <td>
                                #<?= e($product['product_id']) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= e($product['product_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($product['category_name']) ?>
                            </td>

                            <td>
                                Rs. <?= number_format((float)$product['cost_price'], 0) ?>
                            </td>

                            <td>
                                Rs. <?= number_format((float)$product['selling_price'], 0) ?>
                            </td>

                            <td>
                                <?= e($product['total_variants']) ?>
                            </td>

                            <td>
                                <span class="order-status">
                                    <?= $product['is_active'] ? 'Active' : 'Inactive' ?>
                                </span>
                            </td>

                            <td>
                                <a
                                    class="view-link"
                                    href="product-details.php?id=<?= (int)$product['product_id'] ?>"
                                >
                                    View Details →
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$products): ?>

                        <tr>
                            <td colspan="8" style="text-align:center;padding:25px;">
                                No products found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>
            DEHLEEZ POS · Product Management
        </footer>

    </main>

</div>

</body>
</html>
