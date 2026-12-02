<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$success = "";
$error = "";
$editPayment = null;

// Update payment and linked order status
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_payment"])) {

    $paymentId = (int)($_POST["payment_id"] ?? 0);
    $method = $_POST["payment_method"] ?? "";
    $paymentStatus = $_POST["payment_status"] ?? "";
    $orderStatus = $_POST["order_status"] ?? "";

    $allowedMethods = [
        "Cash",
        "Cash on Delivery",
        "Bank Transfer",
        "Card"
    ];

    $allowedPaymentStatuses = [
        "Pending",
        "Paid",
        "Failed",
        "Refunded"
    ];

    $allowedOrderStatuses = [
        "Pending",
        "Processing",
        "Shipped",
        "Delivered",
        "Completed"
    ];

    if (
        $paymentId <= 0 ||
        !in_array($method, $allowedMethods, true) ||
        !in_array($paymentStatus, $allowedPaymentStatuses, true) ||
        !in_array($orderStatus, $allowedOrderStatuses, true)
    ) {
        $error = "Please select valid payment and order details.";
    } else {
        try {
            $pdo->beginTransaction();

            // Find the sale linked to this payment
            $stmt = $pdo->prepare("
                SELECT sale_id
                FROM Payments
                WHERE payment_id = ?
            ");
            $stmt->execute([$paymentId]);
            $saleId = $stmt->fetchColumn();

            if (!$saleId) {
                throw new Exception("Payment record not found.");
            }

            // Update payment
            $stmt = $pdo->prepare("
                UPDATE Payments
                SET payment_method = ?,
                    payment_status = ?
                WHERE payment_id = ?
            ");

            $stmt->execute([
                $method,
                $paymentStatus,
                $paymentId
            ]);

            // Update linked order
            $stmt = $pdo->prepare("
                UPDATE Sales
                SET order_status = ?
                WHERE sale_id = ?
            ");

            $stmt->execute([
                $orderStatus,
                $saleId
            ]);

            $pdo->commit();

            header("Location: payments.php?success=updated");
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $error = "Unable to update payment and order: " . $e->getMessage();
        }
    }
}

// Success messages
if (isset($_GET["success"]) && $_GET["success"] === "updated") {
    $success = "Payment updated successfully.";
}

// Search and filters
$search = trim($_GET["search"] ?? "");
$statusFilter = $_GET["status"] ?? "";

$allowedStatuses = ["Pending", "Paid", "Failed", "Refunded"];

$sql = "
    SELECT
        p.payment_id,
        p.sale_id,
        p.payment_method,
        p.payment_status,
        p.payment_amount,
        p.payment_date,
        s.customer_id,
        s.order_type,
        s.order_status,
        c.customer_name
    FROM Payments p
    INNER JOIN Sales s ON p.sale_id = s.sale_id
    LEFT JOIN Customers c ON s.customer_id = c.customer_id
    WHERE 1=1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            CAST(p.payment_id AS CHAR) LIKE ?
            OR CAST(p.sale_id AS CHAR) LIKE ?
            OR c.customer_name LIKE ?
            OR p.payment_method LIKE ?
        )
    ";

    $term = "%$search%";
    $params = [$term, $term, $term, $term];
}

if (in_array($statusFilter, $allowedStatuses, true)) {
    $sql .= " AND p.payment_status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY p.payment_date DESC, p.payment_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

 // Export Payments to CSV
if (isset($_GET["export"]) && $_GET["export"] === "csv") {

    $exportSql = "
        SELECT
            p.payment_id,
            p.sale_id,
            p.payment_method,
            p.payment_status,
            p.payment_amount,
            p.payment_date,
            s.order_type,
            s.order_status,
            s.shipping_address,
            c.customer_name,
            c.phone,
            c.email
        FROM Payments p
        INNER JOIN Sales s ON p.sale_id = s.sale_id
        LEFT JOIN Customers c ON s.customer_id = c.customer_id
        WHERE 1=1
    ";

    $exportParams = [];

    if ($search !== "") {
        $exportSql .= "
            AND (
                CAST(p.payment_id AS CHAR) LIKE ?
                OR CAST(p.sale_id AS CHAR) LIKE ?
                OR c.customer_name LIKE ?
                OR p.payment_method LIKE ?
            )
        ";

        $term = "%$search%";
        $exportParams = [$term, $term, $term, $term];
    }

    if (in_array($statusFilter, $allowedStatuses, true)) {
        $exportSql .= " AND p.payment_status = ?";
        $exportParams[] = $statusFilter;
    }

    $exportSql .= " ORDER BY p.payment_date DESC, p.payment_id DESC";

    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($exportParams);
    $exportPayments = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    header("Content-Type: text/csv; charset=UTF-8");
    header('Content-Disposition: attachment; filename="dehleez_payments.csv"');

    $output = fopen("php://output", "w");

    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, [
        "Payment ID",
        "Sale ID",
        "Customer Name",
        "Phone",
        "Email",
        "Payment Method",
        "Payment Status",
        "Payment Amount (PKR)",
        "Payment Date",
        "Order Type",
        "Order Status",
        "Shipping Address"
    ]);

    foreach ($exportPayments as $payment) {
        $row = [
            $payment["payment_id"],
            $payment["sale_id"],
            $payment["customer_name"] ?? "Walk-in Customer",
            $payment["phone"] ?? "",
            $payment["email"] ?? "",
            $payment["payment_method"],
            $payment["payment_status"],
            $payment["payment_amount"],
            $payment["payment_date"],
            $payment["order_type"],
            $payment["order_status"],
            $payment["shipping_address"] ?? ""
        ];

        // Prevent spreadsheet formula injection
        foreach ($row as &$value) {
            $value = (string)($value ?? "");

            if (preg_match('/^[=\+\-@\t\r]/', $value)) {
                $value = "'" . $value;
            }
        }
        unset($value);

        fputcsv($output, $row);
    }

    fclose($output);
    exit;
}

// Payment statistics
$statistics = $pdo->query("
    SELECT
        COUNT(*) AS total_payments,
        COALESCE(SUM(CASE WHEN payment_status = 'Paid'
            THEN payment_amount ELSE 0 END), 0) AS paid_amount,
        COALESCE(SUM(CASE WHEN payment_status = 'Pending'
            THEN payment_amount ELSE 0 END), 0) AS pending_amount,
        COALESCE(SUM(CASE WHEN payment_status = 'Failed'
            THEN 1 ELSE 0 END), 0) AS failed_count,
        COALESCE(SUM(CASE WHEN payment_status = 'Refunded'
            THEN payment_amount ELSE 0 END), 0) AS refunded_amount
    FROM Payments
")->fetch(PDO::FETCH_ASSOC);

// Load payment for editing
if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];

$stmt = $pdo->prepare("
    SELECT
        p.*,
        s.order_status,
        s.order_type
    FROM Payments p
    INNER JOIN Sales s ON p.sale_id = s.sale_id
    WHERE p.payment_id = ?
");

    $stmt->execute([$editId]);
    $editPayment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editPayment) {
        $error = "Payment record not found.";
    }
}

function paymentStatusClass($status) {
    switch ($status) {
        case "Paid":
            return "paid";
        case "Pending":
            return "pending";
        case "Failed":
            return "failed";
        case "Refunded":
            return "refunded";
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

    <title>Payments | DEHLEEZ POS</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
.order-status {
    display: inline-block;
    padding: 6px 9px;
    border-radius: 5px;
    font-size: 10px;
    color: #83b7ef;
    background: #192b40;
    white-space: nowrap;
}
        .page-heading h1 {
            font-size: 27px;
            margin-top: 7px;
        }

        .form-panel {
            background: #14171c;
            border: 1px solid #252a32;
            border-radius: 10px;
            padding: 25px;
            margin-bottom: 25px;
        }

        .form-panel h3 {
            margin-bottom: 20px;
        }

        .payment-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .form-group label {
            color: #929baa;
            font-size: 12px;
        }

        .form-group input,
        .form-group select {
            background: #0b0d10;
            color: #f1f2f4;
            border: 1px solid #252a32;
            border-radius: 6px;
            padding: 12px;
            outline: none;
        }

        .form-group input:focus,
        .form-group select:focus {
            border-color: #d4b477;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
        }

        .primary-btn {
            background: #d4b477;
            color: #101216;
            border: none;
            border-radius: 6px;
            padding: 12px 18px;
            font-weight: 700;
            cursor: pointer;
        }

        .secondary-btn {
            background: #252a32;
            color: #f1f2f4;
            border-radius: 6px;
            padding: 12px 18px;
            text-decoration: none;
            font-size: 12px;
        }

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

        .payment-status {
            display: inline-block;
            padding: 6px 9px;
            border-radius: 5px;
            font-size: 10px;
        }

        .paid {
            color: #65c995;
            background: #17291f;
        }

        .pending {
            color: #e5b76b;
            background: #302719;
        }

        .failed {
            color: #f07878;
            background: #321d20;
        }

        .refunded {
            color: #a8a1e5;
            background: #25223b;
        }

        .action-link {
            color: #d4b477;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
        }

        .action-link:hover {
            color: #f1d59f;
        }

        .sale-link {
            color: #d4b477;
            text-decoration: none;
        }

        .sale-link:hover {
            color: #f1d59f;
        }

        .customer-name {
            font-weight: 600;
        }

        .filter-select {
            min-width: 150px;
        }

        @media(max-width: 700px) {
            .payment-form {
                grid-template-columns: 1fr;
            }

            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
</head>

<body>

<div class="dashboard">

    <?php
    $activePage = "payments";
    include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <div class="page-heading">
            <div>
                <p class="eyebrow">FINANCIAL MANAGEMENT</p>
                <h1>Payments</h1>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="message success-message">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error-message">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->

        <div class="stats-grid">

            <div class="stat-card">
                <p>Total Payments</p>
                <h2><?= number_format((int)$statistics["total_payments"]) ?></h2>
                <small>All payment records</small>
            </div>

            <div class="stat-card">
                <p>Successful Payments</p>
                <h2>Rs. <?= number_format((float)$statistics["paid_amount"], 0) ?></h2>
                <small>Payments marked as paid</small>
            </div>

            <div class="stat-card">
                <p>Pending Amount</p>
                <h2>Rs. <?= number_format((float)$statistics["pending_amount"], 0) ?></h2>
                <small>Awaiting payment</small>
            </div>

            <div class="stat-card">
                <p>Failed Payments</p>
                <h2><?= number_format((int)$statistics["failed_count"]) ?></h2>
                <small>Failed transactions</small>
            </div>

        </div>

        <!-- Edit Payment -->

        <?php if ($editPayment): ?>

            <div class="form-panel" id="edit-payment">

                <h3>Edit Payment #<?= (int)$editPayment["payment_id"] ?></h3>

                <form method="POST" class="payment-form">

                    <input type="hidden" name="payment_id"
                           value="<?= (int)$editPayment["payment_id"] ?>">

                    <div class="form-group">
                        <label>Payment Method</label>

                        <select name="payment_method" required>
                            <?php foreach ([
                                "Cash",
                                "Cash on Delivery",
                                "Bank Transfer",
                                "Card"
                            ] as $method): ?>

                                <option value="<?= htmlspecialchars($method) ?>"
                                    <?= $editPayment["payment_method"] === $method ? "selected" : "" ?>>
                                    <?= htmlspecialchars($method) ?>
                                </option>

                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label>Payment Status</label>

                        <select name="payment_status" required>
                            <?php foreach ([
                                "Pending",
                                "Paid",
                                "Failed",
                                "Refunded"
                            ] as $status): ?>

                                <option value="<?= $status ?>"
                                    <?= $editPayment["payment_status"] === $status ? "selected" : "" ?>>
                                    <?= $status ?>
                                </option>

                            <?php endforeach; ?>
                        </select>
                    </div>
<div class="form-group">
    <label>Order Status</label>

    <select name="order_status" required>
        <?php foreach ([
            "Pending",
            "Processing",
            "Shipped",
            "Delivered",
            "Completed"
        ] as $orderOption): ?>

            <option value="<?= htmlspecialchars($orderOption) ?>"
                <?= $editPayment["order_status"] === $orderOption ? "selected" : "" ?>>
                <?= htmlspecialchars($orderOption) ?>
            </option>

        <?php endforeach; ?>
    </select>
</div>
                    <div class="form-actions">

                        <button type="submit"
                                name="update_payment"
                                class="primary-btn">
                            Update Payment
                        </button>

                        <a href="payments.php" class="secondary-btn">
                            Cancel
                        </a>

                    </div>

                </form>

                <p class="muted" style="margin-top:15px;">
                    Sale #<?= (int)$editPayment["sale_id"] ?>
                    · Amount: Rs. <?= number_format((float)$editPayment["payment_amount"], 2) ?>
                </p>

            </div>

        <?php endif; ?>

        <!-- Payment Records -->

        <div class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">TRANSACTION RECORDS</p>
                    <h3>All Payments</h3>
                </div>

                <span class="muted">
                    <?= count($payments) ?> records
                </span>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search payment, sale or customer..."
                    value="<?= htmlspecialchars($search) ?>"
                >

                <select name="status" class="filter-select">
                    <option value="">All Statuses</option>

                    <?php foreach ($allowedStatuses as $status): ?>
                        <option value="<?= $status ?>"
                            <?= $statusFilter === $status ? "selected" : "" ?>>
                            <?= $status ?>
                        </option>
                    <?php endforeach; ?>

                </select>

<button type="submit">Filter</button>

<button
    type="submit"
    name="export"
    value="csv"
    style="background:#193328;color:#a5e4bf;border:1px solid #285640;"
>
    Export CSV
</button>

                <?php if ($search !== "" || $statusFilter !== ""): ?>
                    <a href="payments.php">Clear</a>
                <?php endif; ?>

            </form>

            <div class="table-wrapper">

                <table>

                   <thead>
    <tr>
        <th>PAYMENT ID</th>
        <th>SALE</th>
        <th>CUSTOMER</th>
        <th>METHOD</th>
        <th>AMOUNT</th>
        <th>PAYMENT STATUS</th>
        <th>ORDER STATUS</th>
        <th>DATE</th>
        <th>ACTION</th>
    </tr>
</thead>

                    <tbody>

                    <?php if ($payments): ?>

                        <?php foreach ($payments as $payment): ?>

                            <tr>

                                <td>
                                    #<?= (int)$payment["payment_id"] ?>
                                </td>

                                <td>
                                    <a class="sale-link"
                                       href="invoice.php?id=<?= (int)$payment["sale_id"] ?>">
                                        #<?= (int)$payment["sale_id"] ?>
                                    </a>
                                </td>

                                <td>
                                    <span class="customer-name">
                                        <?= htmlspecialchars($payment["customer_name"] ?? "Walk-in Customer") ?>
                                    </span>
                                </td>

                                <td>
                                    <?= htmlspecialchars($payment["payment_method"]) ?>
                                </td>

                                <td>
                                    Rs. <?= number_format((float)$payment["payment_amount"], 2) ?>
                                </td>

                                <td>
                                    <span class="payment-status <?= paymentStatusClass($payment["payment_status"]) ?>">
                                        <?= htmlspecialchars($payment["payment_status"]) ?>
                                    </span>
                                </td>
<td>
    <span class="order-status">
        <?= htmlspecialchars($payment["order_status"]) ?>
    </span>
</td>
                                <td>
                                    <?= htmlspecialchars($payment["payment_date"] ?? "—") ?>
                                </td>

                                <td>
                                    <a class="action-link"
                                       href="payments.php?edit=<?= (int)$payment["payment_id"] ?>#edit-payment">
                                        Edit
                                    </a>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                           <td colspan="9" class="empty-state">
                                No payment records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <footer>
            DEHLEEZ POS · Payment Management
        </footer>

    </main>

</div>

</body>
</html>
