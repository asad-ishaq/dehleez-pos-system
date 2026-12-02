<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

// HTML escaping helper
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// --------------------------------------------------
// STOCK IN PROCESSING
// --------------------------------------------------

$stockMessage = "";
$stockMessageType = "error";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_stock'])) {

    $variantId = (int)($_POST['variant_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    try {

        if ($variantId < 1 || $quantity < 1) {
            throw new Exception("Please select a product and enter a valid quantity.");
        }

        $pdo->beginTransaction();

        // Lock and retrieve current stock
        $stmt = $pdo->prepare("
            SELECT stock_quantity
            FROM Inventory
            WHERE variant_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$variantId]);
        $stockBefore = $stmt->fetchColumn();

        if ($stockBefore === false) {
            throw new Exception("Inventory record not found.");
        }

        $stockBefore = (int)$stockBefore;
        $stockAfter = $stockBefore + $quantity;

        // Update inventory
        $updateStmt = $pdo->prepare("
            UPDATE Inventory
            SET stock_quantity = ?,
                last_updated = CURRENT_TIMESTAMP
            WHERE variant_id = ?
        ");

        $updateStmt->execute([$stockAfter, $variantId]);

        // Record inventory transaction
        $transactionStmt = $pdo->prepare("
            INSERT INTO Inventory_Transactions (
                variant_id,
                transaction_type,
                quantity,
                stock_before,
                stock_after,
                reference_id,
                notes
            )
            VALUES (?, 'Stock In', ?, ?, ?, NULL, ?)
        ");

        $transactionStmt->execute([
            $variantId,
            $quantity,
            $stockBefore,
            $stockAfter,
            $notes !== '' ? $notes : 'New stock received'
        ]);

        $pdo->commit();

        // Redirect to prevent duplicate submissions
        header("Location: inventory-history.php?stock_added=1");
        exit;

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $stockMessage = $error->getMessage();
        $stockMessageType = "error";
    }
}

// Success message after redirect
if (isset($_GET['stock_added'])) {
    $stockMessage = "Stock successfully added and inventory updated!";
    $stockMessageType = "success";
}


// --------------------------------------------------
// STOCK ADJUSTMENT PROCESSING
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['adjust_stock'])) {

    $variantId = (int)($_POST['adjust_variant_id'] ?? 0);
    $actualStock = filter_var(
        $_POST['actual_stock'] ?? null,
        FILTER_VALIDATE_INT
    );
    $notes = trim($_POST['adjust_notes'] ?? '');

    try {

        if ($variantId < 1 || $actualStock === false || $actualStock === null || $actualStock < 0) {
            throw new Exception("Please select a product and enter a valid physical stock count.");
        }

        if ($notes === '') {
            throw new Exception("Please enter a reason for this adjustment.");
        }

        $pdo->beginTransaction();

        // Lock and retrieve current stock
        $stmt = $pdo->prepare("
            SELECT stock_quantity
            FROM Inventory
            WHERE variant_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$variantId]);
        $stockBefore = $stmt->fetchColumn();

        if ($stockBefore === false) {
            throw new Exception("Inventory record not found.");
        }

        $stockBefore = (int)$stockBefore;
        $stockAfter = (int)$actualStock;

        // Calculate adjustment difference
        $difference = abs($stockAfter - $stockBefore);

        if ($difference === 0) {
            throw new Exception("Physical stock matches system stock. No adjustment is needed.");
        }

        // Update inventory to physical count
        $updateStmt = $pdo->prepare("
            UPDATE Inventory
            SET stock_quantity = ?,
                last_updated = CURRENT_TIMESTAMP
            WHERE variant_id = ?
        ");

        $updateStmt->execute([$stockAfter, $variantId]);

        // Describe the adjustment
        $direction = $stockAfter > $stockBefore
            ? "Stock increased by "
            : "Stock decreased by ";

        $transactionNotes = $direction . $difference . " units. Reason: " . $notes;

        // Record adjustment history
        $transactionStmt = $pdo->prepare("
            INSERT INTO Inventory_Transactions (
                variant_id,
                transaction_type,
                quantity,
                stock_before,
                stock_after,
                reference_id,
                notes
            )
            VALUES (?, 'Adjustment', ?, ?, ?, NULL, ?)
        ");

        $transactionStmt->execute([
            $variantId,
            $difference,
            $stockBefore,
            $stockAfter,
            $transactionNotes
        ]);

        $pdo->commit();

        header("Location: inventory-history.php?stock_adjusted=1");
        exit;

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $stockMessage = $error->getMessage();
        $stockMessageType = "error";
    }
}

// Success message after adjustment
if (isset($_GET['stock_adjusted'])) {
    $stockMessage = "Inventory successfully adjusted!";
    $stockMessageType = "success";
}

// --------------------------------------------------
// SEARCH AND FILTERS
// --------------------------------------------------

$search = trim($_GET['search'] ?? '');
$type = trim($_GET['type'] ?? 'All');

$allowedTypes = ['All', 'Sale', 'Stock In', 'Adjustment'];

if (!in_array($type, $allowedTypes, true)) {
    $type = 'All';
}

// Build transaction history query
$sql = "
    SELECT
        t.transaction_id,
        t.transaction_type,
        t.quantity,
        t.stock_before,
        t.stock_after,
        t.reference_id,
        t.notes,
        t.transaction_date,
        p.product_name,
        pv.color,
        pv.size,
        pv.sku
    FROM Inventory_Transactions t
    JOIN Product_Variants pv
        ON t.variant_id = pv.variant_id
    JOIN Products p
        ON pv.product_id = p.product_id
    WHERE 1 = 1
";

$params = [];

if ($search !== '') {

    $sql .= "
        AND (
            p.product_name LIKE ?
            OR pv.sku LIKE ?
            OR pv.color LIKE ?
        )
    ";

    $term = "%$search%";

    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

if ($type !== 'All') {
    $sql .= " AND t.transaction_type = ?";
    $params[] = $type;
}

$sql .= " ORDER BY t.transaction_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
// --------------------------------------------------
// EXPORT INVENTORY HISTORY TO CSV
// --------------------------------------------------

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Prevent CSV formula injection in text fields
    function csvSafe($value) {
        $value = (string)$value;

        if (preg_match('/^[\=\+\-\@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    // Fetch complete matching records, including notes
    $exportSql = "
        SELECT
            t.transaction_id,
            p.product_name,
            pv.sku,
            pv.color,
            pv.size,
            t.transaction_type,
            t.quantity,
            t.stock_before,
            t.stock_after,
            t.reference_id,
            t.notes,
            t.transaction_date
        FROM Inventory_Transactions t
        JOIN Product_Variants pv
            ON t.variant_id = pv.variant_id
        JOIN Products p
            ON pv.product_id = p.product_id
        WHERE 1 = 1
    ";

    $exportParams = [];

    if ($search !== '') {
        $exportSql .= "
            AND (
                p.product_name LIKE ?
                OR pv.sku LIKE ?
                OR pv.color LIKE ?
            )
        ";

        $term = "%$search%";

        $exportParams[] = $term;
        $exportParams[] = $term;
        $exportParams[] = $term;
    }

    if ($type !== 'All') {
        $exportSql .= " AND t.transaction_type = ?";
        $exportParams[] = $type;
    }

    $exportSql .= " ORDER BY t.transaction_id DESC";

    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($exportParams);

    $exportRows = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    // CSV download headers
    $filename = 'dehleez_inventory_history_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    // Open output stream
    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    // CSV column headings
    fputcsv($output, [
        'Transaction ID',
        'Product Name',
        'SKU',
        'Colour',
        'Size',
        'Transaction Type',
        'Quantity',
        'Stock Before',
        'Stock After',
        'Reference ID',
        'Notes',
        'Transaction Date'
    ]);

    // Export records
    foreach ($exportRows as $row) {

        fputcsv($output, [
            (int)$row['transaction_id'],
            csvSafe($row['product_name']),
            csvSafe($row['sku']),
            csvSafe($row['color']),
            csvSafe($row['size']),
            csvSafe($row['transaction_type']),
            (int)$row['quantity'],
            (int)$row['stock_before'],
            (int)$row['stock_after'],
            $row['reference_id'] !== null
                ? (int)$row['reference_id']
                : '',
            csvSafe($row['notes']),
            $row['transaction_date']
        ]);
    }

    fclose($output);
    exit;
}
// --------------------------------------------------
// SUMMARY CARDS
// --------------------------------------------------

$totalMovements = (int)$pdo->query("
    SELECT COUNT(*)
    FROM Inventory_Transactions
")->fetchColumn();

$totalSalesMovements = (int)$pdo->query("
    SELECT COUNT(*)
    FROM Inventory_Transactions
    WHERE transaction_type = 'Sale'
")->fetchColumn();

$totalStockIn = (int)$pdo->query("
    SELECT COUNT(*)
    FROM Inventory_Transactions
    WHERE transaction_type = 'Stock In'
")->fetchColumn();

$totalUnitsMoved = (int)$pdo->query("
    SELECT COALESCE(SUM(quantity), 0)
    FROM Inventory_Transactions
")->fetchColumn();

// --------------------------------------------------
// PRODUCT VARIANTS FOR STOCK IN FORM
// --------------------------------------------------

$variants = $pdo->query("
    SELECT
        pv.variant_id,
        pv.sku,
        pv.color,
        pv.size,
        p.product_name,
        i.stock_quantity
    FROM Product_Variants pv
    JOIN Products p
        ON pv.product_id = p.product_id
    JOIN Inventory i
        ON pv.variant_id = i.variant_id
    ORDER BY p.product_name, pv.color, pv.size
")->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Inventory History | Dehleez</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        .history-stats {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .history-card {
            background: #14171c;
            border: 1px solid #252a32;
            border-radius: 9px;
            padding: 20px;
        }

        .history-card p {
            color: #858b98;
            font-size: 12px;
        }

        .history-card h2 {
            margin-top: 12px;
            font-size: 25px;
        }

        .history-filters {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .history-filters input,
        .history-filters select {
            padding: 11px;
            background: #0b0d10;
            border: 1px solid #252a32;
            border-radius: 6px;
            color: #f1f2f4;
        }

        .history-filters input {
            flex: 1;
            min-width: 180px;
        }

        .history-filters button {
            padding: 11px 18px;
            background: #d4b477;
            color: #101216;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
        }

        .transaction-badge {
            display: inline-block;
            padding: 5px 9px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 600;
        }

        .transaction-sale {
            background: #3a2920;
            color: #e8b58b;
        }

        .transaction-stock {
            background: #193328;
            color: #a5e4bf;
        }

        .transaction-adjustment {
            background: #292c40;
            color: #b8b9f5;
        }

        .stock-change {
            font-weight: 600;
            color: #d4b477;
        }

        .stock-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1.5fr;
            gap: 15px;
            align-items: end;
        }

        .stock-form .pos-form-group {
            margin-bottom: 0;
        }

        .stock-form input,
        .stock-form select {
            width: 100%;
        }

        .stock-alert {
            padding: 13px 16px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .stock-alert.success {
            background: #193328;
            color: #a5e4bf;
            border: 1px solid #285640;
        }

        .stock-alert.error {
            background: #3a2020;
            color: #ffaaaa;
            border: 1px solid #633333;
        }

        @media(max-width: 900px) {

            .history-stats {
                grid-template-columns: repeat(2, 1fr);
            }

            .stock-form {
                grid-template-columns: 1fr 1fr;
            }

        }

        @media(max-width: 500px) {

            .history-stats {
                grid-template-columns: 1fr;
            }

            .stock-form {
                grid-template-columns: 1fr;
            }

        }

    </style>

</head>

<body>

<div class="dashboard">

    <?php
        $activePage = "inventory";
        include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <!-- PAGE HEADER -->

        <header class="topbar">

            <div>
                <h2>Inventory Movement History</h2>
                <p>Track every stock movement in your warehouse</p>
            </div>

        </header>

        <!-- SUMMARY CARDS -->

        <div class="history-stats">

            <div class="history-card">
                <p>Total Movements</p>
                <h2><?= number_format($totalMovements) ?></h2>
            </div>

            <div class="history-card">
                <p>Sales Movements</p>
                <h2><?= number_format($totalSalesMovements) ?></h2>
            </div>

            <div class="history-card">
                <p>Stock In Movements</p>
                <h2><?= number_format($totalStockIn) ?></h2>
            </div>

            <div class="history-card">
                <p>Total Units Moved</p>
                <h2><?= number_format($totalUnitsMoved) ?></h2>
            </div>

        </div>

        <!-- RECEIVE NEW STOCK -->

        <section class="panel" style="margin-bottom:22px;">

            <div class="panel-header">
                <h3>Receive New Stock</h3>
                <span>Update warehouse inventory</span>
            </div>

            <?php if ($stockMessage !== ''): ?>

                <div class="stock-alert <?= e($stockMessageType) ?>">
                    <?= e($stockMessage) ?>
                </div>

            <?php endif; ?>

            <form method="POST" class="stock-form">

                <div class="pos-form-group">

                    <label>Product Variant</label>

                    <select name="variant_id" required>

                        <option value="">
                            Select product / colour / size
                        </option>

                        <?php foreach ($variants as $variant): ?>

                            <option value="<?= (int)$variant['variant_id'] ?>">

                                <?= e($variant['product_name']) ?>
                                — <?= e($variant['color']) ?>
                                / <?= e($variant['size']) ?>

                                (Current: <?= (int)$variant['stock_quantity'] ?>)

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="pos-form-group">

                    <label>Quantity Received</label>

                    <input
                        type="number"
                        name="quantity"
                        min="1"
                        step="1"
                        placeholder="Enter quantity"
                        required
                    >

                </div>

                <div class="pos-form-group">

                    <label>Notes (Optional)</label>

                    <input
                        type="text"
                        name="notes"
                        maxlength="255"
                        placeholder="e.g. Winter restock"
                    >

                </div>

                <button
                    type="submit"
                    name="add_stock"
                    class="checkout-button"
                    style="max-width:220px;"
                >
                    + Add Stock
                </button>

            </form>

        </section>

<!-- STOCK ADJUSTMENT FORM -->

<section class="panel" style="margin-bottom:22px;">

    <div class="panel-header">
        <h3>Stock Adjustment</h3>
        <span>Correct inventory using physical stock count</span>
    </div>

    <form method="POST" class="stock-form">

        <div class="pos-form-group">

            <label>Product Variant</label>

            <select name="adjust_variant_id" required>

                <option value="">Select product / colour / size</option>

                <?php foreach ($variants as $variant): ?>

                    <option value="<?= (int)$variant['variant_id'] ?>">

                        <?= e($variant['product_name']) ?>
                        — <?= e($variant['color']) ?>
                        / <?= e($variant['size']) ?>

                        (Current: <?= (int)$variant['stock_quantity'] ?>)

                    </option>

                <?php endforeach; ?>

            </select>

        </div>

        <div class="pos-form-group">

            <label>Actual Physical Stock</label>

            <input
                type="number"
                name="actual_stock"
                min="0"
                step="1"
                placeholder="Enter actual count"
                required
            >

        </div>

        <div class="pos-form-group">

            <label>Reason for Adjustment</label>

            <input
                type="text"
                name="adjust_notes"
                maxlength="200"
                placeholder="e.g. Physical stock count correction"
                required
            >

        </div>

        <button
            type="submit"
            name="adjust_stock"
            class="checkout-button"
            style="max-width:220px;"
        >
            Adjust Inventory
        </button>

    </form>

</section>

        <!-- INVENTORY HISTORY TABLE -->

        <section class="panel">

            <div class="panel-header">

                <h3>Stock Transactions</h3>

                <span>
                    <?= count($transactions) ?> records found
                </span>

            </div>

            <!-- SEARCH AND FILTER -->

            <form method="GET" class="history-filters">
<button
    type="submit"
    name="export"
    value="csv"
    style="background:#193328;color:#a5e4bf;"
>
    Export CSV
</button>
                <input
                    type="text"
                    name="search"
                    placeholder="Search product, SKU or colour..."
                    value="<?= e($search) ?>"
                >

                <select name="type">

                    <?php foreach ($allowedTypes as $transactionType): ?>

                        <option
                            value="<?= e($transactionType) ?>"
                            <?= $type === $transactionType ? 'selected' : '' ?>
                        >
                            <?= e($transactionType) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

                <button type="submit">
                    Filter
                </button>

                <a href="inventory-history.php" class="back-link">
                    Reset
                </a>

            </form>

            <!-- TRANSACTION TABLE -->

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>ID</th>
                            <th>PRODUCT</th>
                            <th>VARIANT</th>
                            <th>TYPE</th>
                            <th>QUANTITY</th>
                            <th>BEFORE</th>
                            <th>AFTER</th>
                            <th>REFERENCE</th>
                            <th>DATE</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (empty($transactions)): ?>

                            <tr>

                                <td colspan="9" style="text-align:center;padding:30px;">
                                    No inventory movements found.
                                </td>

                            </tr>

                        <?php else: ?>

                            <?php foreach ($transactions as $transaction): ?>

                                <tr>

                                    <td>
                                        #<?= (int)$transaction['transaction_id'] ?>
                                    </td>

                                    <td>

                                        <strong>
                                            <?= e($transaction['product_name']) ?>
                                        </strong>

                                        <br>

                                        <small style="color:#858b98;">
                                            <?= e($transaction['sku']) ?>
                                        </small>

                                    </td>

                                    <td>
                                        <?= e($transaction['color']) ?>
                                        / <?= e($transaction['size']) ?>
                                    </td>

                                    <td>

                                        <?php

                                        $badgeClass = match ($transaction['transaction_type']) {
                                            'Sale' => 'transaction-sale',
                                            'Stock In' => 'transaction-stock',
                                            default => 'transaction-adjustment'
                                        };

                                        ?>

                                        <span class="transaction-badge <?= $badgeClass ?>">
                                            <?= e($transaction['transaction_type']) ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= (int)$transaction['quantity'] ?>
                                    </td>

                                    <td>
                                        <?= (int)$transaction['stock_before'] ?>
                                    </td>

                                    <td class="stock-change">
                                        <?= (int)$transaction['stock_after'] ?>
                                    </td>

                                    <td>

                                        <?= $transaction['reference_id']
                                            ? 'Sale #' . (int)$transaction['reference_id']
                                            : '—' ?>

                                    </td>

                                    <td>

                                        <?= e(date(
                                            'd M Y, h:i A',
                                            strtotime($transaction['transaction_date'])
                                        )) ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

    </main>

</div>

</body>
</html>
