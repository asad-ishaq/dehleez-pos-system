<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$success = "";
$error = "";

// Available order statuses
$orderStatuses = [
    "Pending",
    "Processing",
    "Shipped",
    "Delivered",
    "Completed"
];

// Update order status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_status"])) {

    $saleId = (int)($_POST["sale_id"] ?? 0);
    $newStatus = $_POST["order_status"] ?? "";

    if (
        $saleId <= 0 ||
        !in_array($newStatus, $orderStatuses, true)
    ) {
        $error = "Invalid order status.";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE Sales
                SET order_status = ?
                WHERE sale_id = ?
            ");

            $stmt->execute([$newStatus, $saleId]);

            header("Location: sales.php?success=status_updated");
            exit;

        } catch (PDOException $e) {
            $error = "Unable to update order status.";
        }
    }
}

// Success message
if (isset($_GET["success"]) && $_GET["success"] === "status_updated") {
    $success = "Order status updated successfully.";
}

// Search and filter
$search = trim($_GET["search"] ?? "");
$status = $_GET["status"] ?? "all";

$sql = "
    SELECT
        s.sale_id,
        s.sale_date,
        s.order_type,
        s.order_status,
        s.subtotal,
        s.discount_amount,
        s.shipping_fee,
        s.total_amount,
        c.customer_name
    FROM Sales s
    LEFT JOIN Customers c
        ON s.customer_id = c.customer_id
    WHERE (
        CAST(s.sale_id AS CHAR) LIKE :search
        OR c.customer_name LIKE :search
    )
";

$params = [
    "search" => "%$search%"
];

if (in_array($status, $orderStatuses, true)) {
    $sql .= " AND s.order_status = :status";
    $params["status"] = $status;
} else {
    $status = "all";
}

$sql .= " ORDER BY s.sale_date DESC, s.sale_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$sales = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// EXPORT SALES TO CSV
// ==========================================

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Protect text fields against CSV formula injection
    function csvSafe($value) {
        $value = (string)$value;

        if (preg_match('/^[=\+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    $exportSql = "
        SELECT
            s.sale_id,
            s.sale_date,
            s.order_type,
            s.order_status,
            s.shipping_address,
            s.subtotal,
            s.discount_amount,
            s.shipping_fee,
            s.total_amount,
            c.customer_name,
            c.phone,
            c.email,
            pay.payment_method,
            pay.payment_status,
            pay.payment_amount,
            pay.payment_date
        FROM Sales s
        LEFT JOIN Customers c
            ON s.customer_id = c.customer_id
        LEFT JOIN Payments pay
            ON s.sale_id = pay.sale_id
        WHERE (
            CAST(s.sale_id AS CHAR) LIKE :search
            OR c.customer_name LIKE :search
        )
    ";

    $exportParams = [
        "search" => "%$search%"
    ];

    if (in_array($status, $orderStatuses, true)) {
        $exportSql .= " AND s.order_status = :status";
        $exportParams["status"] = $status;
    }

    $exportSql .= " ORDER BY s.sale_date DESC, s.sale_id DESC";

    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($exportParams);

    $exportSales = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'dehleez_sales_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // CSV headings
    fputcsv($output, [
        'Order ID',
        'Order Date',
        'Customer Name',
        'Customer Phone',
        'Customer Email',
        'Order Type',
        'Order Status',
        'Payment Method',
        'Payment Status',
        'Subtotal (PKR)',
        'Discount (PKR)',
        'Shipping Fee (PKR)',
        'Total Amount (PKR)',
        'Payment Amount (PKR)',
        'Payment Date',
        'Shipping Address'
    ]);

    foreach ($exportSales as $sale) {

        fputcsv($output, [
            (int)$sale['sale_id'],
            $sale['sale_date'],
            csvSafe($sale['customer_name'] ?? 'Guest'),
            csvSafe($sale['phone'] ?? ''),
            csvSafe($sale['email'] ?? ''),
            csvSafe($sale['order_type']),
            csvSafe($sale['order_status']),
            csvSafe($sale['payment_method'] ?? ''),
            csvSafe($sale['payment_status'] ?? ''),
            (float)$sale['subtotal'],
            (float)$sale['discount_amount'],
            (float)$sale['shipping_fee'],
            (float)$sale['total_amount'],
            (float)($sale['payment_amount'] ?? 0),
            $sale['payment_date'] ?? '',
            csvSafe($sale['shipping_address'] ?? '')
        ]);
    }

    fclose($output);
    exit;
}

// Statistics
$totalOrders = $pdo->query(
    "SELECT COUNT(*) FROM Sales"
)->fetchColumn();

$totalRevenue = $pdo->query(
    "SELECT COALESCE(SUM(total_amount), 0) FROM Sales"
)->fetchColumn();

$onlineOrders = $pdo->query(
    "SELECT COUNT(*) FROM Sales WHERE order_type = 'Online'"
)->fetchColumn();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function orderStatusClass($status) {
    switch ($status) {
        case "Delivered":
        case "Completed":
            return "status-completed";

        case "Shipped":
            return "status-shipped";

        case "Processing":
            return "status-processing";

        case "Pending":
            return "status-pending";

        default:
            return "";
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dehleez | Sales</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .message {
            padding: 13px 16px;
            border-radius: 7px;
            margin-bottom: 20px;
            font-size: 13px;
        }

        .success-message {
            color: #65c995;
            background: #14261e;
            border: 1px solid #28513f;
        }

        .error-message {
            color: #f07878;
            background: #321d20;
            border: 1px solid #633239;
        }

        .order-status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 5px;
            font-size: 10px;
            white-space: nowrap;
        }

        .status-pending {
            color: #e5b76b;
            background: #302719;
        }

        .status-processing {
            color: #83b7ef;
            background: #192b40;
        }

        .status-shipped {
            color: #b6a1f0;
            background: #29223f;
        }

        .status-completed {
            color: #65c995;
            background: #17291f;
        }

        .status-update-form {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .status-update-form select {
            background: #0b0d10;
            color: #f1f2f4;
            border: 1px solid #252a32;
            border-radius: 5px;
            padding: 8px 6px;
            font-size: 11px;
            max-width: 125px;
        }

        .status-update-form button {
            background: #d4b477;
            color: #101216;
            border: none;
            border-radius: 5px;
            padding: 8px 10px;
            font-size: 10px;
            font-weight: 700;
            cursor: pointer;
        }

        .status-update-form button:hover {
            background: #e5c994;
        }

        .view-link {
            white-space: nowrap;
        }
    </style>
</head>

<body>

<div class="dashboard">

    <?php
    $activePage = "sales";
    include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <p class="eyebrow">TRANSACTION MANAGEMENT</p>
                <h1>Sales</h1>
            </div>
        </header>

        <section class="welcome">
            <div>
                <p class="eyebrow">DEHLEEZ POS</p>
                <h2>Sales Overview</h2>
                <p>Manage orders, transactions and customer purchases.</p>
            </div>

            <span class="status">SALES ACTIVE</span>
        </section>

        <?php if ($success): ?>
            <div class="message success-message">
                <?= e($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error-message">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <section class="stats-grid">

            <div class="stat-card">
                <p>Total Orders</p>
                <h2><?= number_format((int)$totalOrders) ?></h2>
                <small>All recorded transactions</small>
            </div>

            <div class="stat-card">
                <p>Total Revenue</p>
                <h2>Rs. <?= number_format((float)$totalRevenue, 0) ?></h2>
                <small>Recorded sales value</small>
            </div>

            <div class="stat-card">
                <p>Online Orders</p>
                <h2><?= number_format((int)$onlineOrders) ?></h2>
                <small>Online transactions</small>
            </div>

        </section>

        <section class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">ORDER REGISTER</p>
                    <h3>All Sales</h3>
                </div>

                <span class="muted">
                    <?= count($sales) ?> records found
                </span>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search order ID or customer..."
                    value="<?= e($search) ?>"
                >

                <select name="status" class="filter-select">

                    <option value="all">All Statuses</option>

                    <?php foreach ($orderStatuses as $option): ?>
                        <option value="<?= e($option) ?>"
                            <?= $status === $option ? "selected" : "" ?>>
                            <?= e($option) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <button type="submit">Apply</button>

                <a href="sales.php">Reset</a>
<button
    type="submit"
    name="export"
    value="csv"
    style="background:#193328;color:#a5e4bf;border:1px solid #285640;"
>
    Export CSV
</button>
            </form>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>ORDER ID</th>
                            <th>CUSTOMER</th>
                            <th>DATE</th>
                            <th>TYPE</th>
                            <th>STATUS</th>
                            <th>TOTAL</th>
                            <th>UPDATE STATUS</th>
                            <th>INVOICE</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($sales as $sale): ?>

                        <tr>

                            <td>
                                #<?= (int)$sale["sale_id"] ?>
                            </td>

                            <td>
                                <?= e($sale["customer_name"] ?? "Guest") ?>
                            </td>

                            <td>
                                <?= e(date(
                                    "d M Y",
                                    strtotime($sale["sale_date"])
                                )) ?>
                            </td>

                            <td>
                                <?= e($sale["order_type"]) ?>
                            </td>

                            <td>
                                <span class="order-status <?= e(orderStatusClass($sale["order_status"])) ?>">
                                    <?= e($sale["order_status"]) ?>
                                </span>
                            </td>

                            <td>
                                Rs. <?= number_format(
                                    (float)$sale["total_amount"], 0
                                ) ?>
                            </td>

                            <td>

                                <form method="POST" class="status-update-form">

                                    <input
                                        type="hidden"
                                        name="sale_id"
                                        value="<?= (int)$sale["sale_id"] ?>"
                                    >

                                    <select name="order_status" required>

                                        <?php foreach ($orderStatuses as $option): ?>

                                            <option value="<?= e($option) ?>"
                                                <?= $sale["order_status"] === $option ? "selected" : "" ?>>
                                                <?= e($option) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button type="submit" name="update_status">
                                        Save
                                    </button>

                                </form>

                            </td>

                            <td>
                                <a
                                    class="view-link"
                                    href="invoice.php?id=<?= (int)$sale["sale_id"] ?>"
                                >
                                    View / Print
                                </a>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$sales): ?>

                        <tr>
                            <td colspan="8">No sales records found.</td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>DEHLEEZ POS · Sales Management</footer>

    </main>

</div>

</body>
</html>
