<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$message = "";
$messageType = "error";

// ==========================================
// HELPER
// ==========================================

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

// ==========================================
// BARCODE LOOKUP - CAMERA AND USB
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['lookup_barcode'])
) {
    header('Content-Type: application/json');

    $barcode = trim($_POST['barcode'] ?? '');

    if ($barcode === '') {
        echo json_encode([
            'success' => false,
            'message' => 'Please scan or enter a barcode.'
        ]);
        exit;
    }

    try {
        $stmt = $pdo->prepare("
            SELECT
                i.inventory_id,
                i.variant_id,
                i.stock_quantity,
                i.reorder_level,
                pv.barcode,
                pv.sku,
                pv.color,
                pv.size,
                p.product_name
            FROM Product_Variants pv
            JOIN Products p
                ON pv.product_id = p.product_id
            JOIN Inventory i
                ON pv.variant_id = i.variant_id
            WHERE pv.barcode = ?
              AND p.is_active = 1
            LIMIT 1
        ");

        $stmt->execute([$barcode]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            echo json_encode([
                'success' => false,
                'message' => 'No active product found for barcode: ' . $barcode
            ]);
            exit;
        }

        echo json_encode([
            'success' => true,
            'product' => $product
        ]);

    } catch (Throwable $error) {
        echo json_encode([
            'success' => false,
            'message' => 'Barcode lookup failed.'
        ]);
    }

    exit;
}

// ==========================================
// STOCK MOVEMENT HANDLER
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['update_stock'])
) {
    $variantId = (int)($_POST['variant_id'] ?? 0);
    $movementType = $_POST['movement_type'] ?? '';
    $quantity = (int)($_POST['quantity'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    try {
        if ($variantId < 1) {
            throw new Exception("Invalid product variant.");
        }

        if (!in_array(
            $movementType,
            ['Stock In', 'Adjustment'],
            true
        )) {
            throw new Exception("Invalid stock operation.");
        }

        if ($quantity < 0) {
            throw new Exception("Quantity cannot be negative.");
        }

        $pdo->beginTransaction();

        // Lock the inventory record while updating.
        $stmt = $pdo->prepare("
            SELECT
                i.inventory_id,
                i.stock_quantity,
                pv.sku,
                pv.color,
                pv.size,
                p.product_name
            FROM Inventory i
            JOIN Product_Variants pv
                ON i.variant_id = pv.variant_id
            JOIN Products p
                ON pv.product_id = p.product_id
            WHERE i.variant_id = ?
            FOR UPDATE
        ");

        $stmt->execute([$variantId]);
        $product = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$product) {
            throw new Exception("Inventory record not found.");
        }

        $stockBefore = (int)$product['stock_quantity'];

        if ($movementType === 'Stock In') {

            if ($quantity < 1) {
                throw new Exception(
                    "Enter a quantity greater than zero."
                );
            }

            $stockAfter = $stockBefore + $quantity;
            $transactionQuantity = $quantity;

            $defaultNote = "New stock received";

        } else {

            // Adjustment means entering the actual physical stock count.
            $stockAfter = $quantity;

            $transactionQuantity = abs(
                $stockAfter - $stockBefore
            );

            $defaultNote = "Physical stock count adjustment";
        }

        $updateStmt = $pdo->prepare("
            UPDATE Inventory
            SET stock_quantity = ?,
                last_updated = CURRENT_TIMESTAMP
            WHERE variant_id = ?
        ");

        $updateStmt->execute([
            $stockAfter,
            $variantId
        ]);

        $finalNotes = $notes !== ''
            ? $notes
            : $defaultNote;

        $transactionStmt = $pdo->prepare("
            INSERT INTO Inventory_Transactions (
                variant_id,
                transaction_type,
                quantity,
                stock_before,
                stock_after,
                reference_id,
                notes,
                transaction_date
            )
            VALUES (?, ?, ?, ?, ?, NULL, ?, NOW())
        ");

        $transactionStmt->execute([
            $variantId,
            $movementType,
            $transactionQuantity,
            $stockBefore,
            $stockAfter,
            $finalNotes
        ]);

        $pdo->commit();

        header(
            "Location: inventory.php?updated=1&variant_id=" .
            $variantId
        );
        exit;

    } catch (Throwable $error) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        $message = $error->getMessage();
        $messageType = "error";
    }
}

// ==========================================
// SUCCESS MESSAGE
// ==========================================

if (isset($_GET['updated'])) {
    $message = "Inventory updated successfully. Transaction recorded.";
    $messageType = "success";
}

// ==========================================
// SEARCH AND FILTER
// ==========================================

$search = trim($_GET['search'] ?? '');
$filter = $_GET['filter'] ?? 'all';

$allowedFilters = ['all', 'low', 'healthy'];

if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

$sql = "
    SELECT
        i.inventory_id,
        i.variant_id,
        i.stock_quantity,
        i.reorder_level,
        p.product_name,
        pv.color,
        pv.size,
        pv.sku,
        pv.barcode
    FROM Inventory i
    JOIN Product_Variants pv
        ON i.variant_id = pv.variant_id
    JOIN Products p
        ON pv.product_id = p.product_id
    WHERE (
        p.product_name LIKE :search
        OR pv.color LIKE :search
        OR pv.sku LIKE :search
        OR pv.barcode LIKE :search
        OR pv.size LIKE :search
    )
";

if ($filter === 'low') {
    $sql .= " AND i.stock_quantity <= i.reorder_level";
} elseif ($filter === 'healthy') {
    $sql .= " AND i.stock_quantity > i.reorder_level";
}

$sql .= " ORDER BY i.stock_quantity ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute([
    'search' => "%$search%"
]);

$inventory = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// EXPORT INVENTORY TO CSV
// ==========================================

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Protect CSV text fields from formula injection
    function csvSafe($value) {
        $value = (string)$value;

        if (preg_match('/^[=\+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    // Reuse the same search and stock filters
    $exportSql = "
        SELECT
            i.inventory_id,
            i.variant_id,
            i.stock_quantity,
            i.reorder_level,
            i.last_updated,
            p.product_name,
            pv.color,
            pv.size,
            pv.sku,
            pv.barcode
        FROM Inventory i
        JOIN Product_Variants pv
            ON i.variant_id = pv.variant_id
        JOIN Products p
            ON pv.product_id = p.product_id
        WHERE (
            p.product_name LIKE :search
            OR pv.color LIKE :search
            OR pv.sku LIKE :search
            OR pv.barcode LIKE :search
            OR pv.size LIKE :search
        )
    ";

    if ($filter === 'low') {
        $exportSql .= " AND i.stock_quantity <= i.reorder_level";
    } elseif ($filter === 'healthy') {
        $exportSql .= " AND i.stock_quantity > i.reorder_level";
    }

    $exportSql .= " ORDER BY i.stock_quantity ASC";

    $exportStmt = $pdo->prepare($exportSql);

    $exportStmt->execute([
        'search' => "%$search%"
    ]);

    $exportInventory = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'dehleez_inventory_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // CSV headings
    fputcsv($output, [
        'Inventory ID',
        'Variant ID',
        'Product Name',
        'SKU',
        'Barcode',
        'Colour',
        'Size',
        'Stock Quantity',
        'Reorder Level',
        'Stock Status',
        'Last Updated'
    ]);

    // Export records
    foreach ($exportInventory as $item) {

        $isLow = (int)$item['stock_quantity']
            <= (int)$item['reorder_level'];

        fputcsv($output, [
            (int)$item['inventory_id'],
            (int)$item['variant_id'],
            csvSafe($item['product_name']),
            csvSafe($item['sku']),
            csvSafe($item['barcode']),
            csvSafe($item['color']),
            csvSafe($item['size']),
            (int)$item['stock_quantity'],
            (int)$item['reorder_level'],
            $isLow ? 'Low Stock' : 'Healthy',
            $item['last_updated']
        ]);
    }

    fclose($output);
    exit;
}

// ==========================================
// INVENTORY STATISTICS
// ==========================================

$totalStock = $pdo->query("
    SELECT COALESCE(SUM(stock_quantity), 0)
    FROM Inventory
")->fetchColumn();

$lowStock = $pdo->query("
    SELECT COUNT(*)
    FROM Inventory
    WHERE stock_quantity <= reorder_level
")->fetchColumn();

$totalVariants = $pdo->query("
    SELECT COUNT(*)
    FROM Inventory
")->fetchColumn();

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dehleez | Inventory</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        .inventory-scanner {
            background: #15191f;
            border: 1px solid #303640;
            border-radius: 9px;
            padding: 20px;
            margin-bottom: 22px;
        }

        .scanner-description {
            color: #858b98;
            font-size: 12px;
            margin-top: 5px;
        }

        .scanner-input {
            width: 100%;
            padding: 13px;
            background: #0b0d10;
            border: 1px solid #d4b477;
            border-radius: 6px;
            color: white;
            font-size: 14px;
            box-sizing: border-box;
        }

        .scanner-help {
            color: #858b98;
            font-size: 11px;
            margin-top: 6px;
        }

        .scanner-status {
            color: #858b98;
            font-size: 12px;
            margin: 12px 0;
            overflow-wrap: anywhere;
        }

        .scanner-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 12px;
        }

        .scanner-buttons button,
        .stock-action-button {
            cursor: pointer;
            padding: 10px 14px;
            border: none;
            border-radius: 5px;
            font-size: 12px;
            font-weight: 600;
        }

        .scanner-start,
        .stock-action-button {
            background: #d4b477;
            color: #101216;
        }

        .scanner-stop {
            background: #252a32;
            color: #f1f2f4;
        }

        #inventoryBarcodeReader {
            width: 100%;
            max-width: 430px;
            margin: 15px auto;
            overflow: hidden;
            border-radius: 8px;
        }

        #inventoryBarcodeReader video {
            width: 100% !important;
        }

        .selected-product {
            display: none;
            background: #101419;
            border: 1px solid #303640;
            border-radius: 8px;
            padding: 18px;
            margin-top: 18px;
        }

        .selected-product h3 {
            margin-bottom: 12px;
        }

        .product-info-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin: 15px 0;
        }

        .product-info-item {
            background: #191e25;
            border-radius: 6px;
            padding: 10px;
        }

        .product-info-item small {
            display: block;
            color: #858b98;
            margin-bottom: 5px;
            font-size: 11px;
        }

        .product-info-item strong {
            font-size: 14px;
            overflow-wrap: anywhere;
        }

        .stock-update-form {
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #303640;
        }

        .stock-update-form label {
            display: block;
            font-size: 12px;
            color: #858b98;
            margin-bottom: 7px;
        }

        .stock-update-form input,
        .stock-update-form select,
        .stock-update-form textarea {
            width: 100%;
            padding: 11px;
            margin-bottom: 14px;
            background: #0b0d10;
            border: 1px solid #303640;
            border-radius: 6px;
            color: white;
            box-sizing: border-box;
        }

        .stock-update-form textarea {
            min-height: 65px;
            resize: vertical;
        }

        .inventory-message {
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .inventory-message.success {
            background: #193328;
            color: #a5e4bf;
        }

        .inventory-message.error {
            background: #3a2020;
            color: #ffaaaa;
        }

        .inventory-table-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }

        .inventory-table-actions button {
            padding: 7px 10px;
            border: 1px solid #d4b477;
            color: #d4b477;
            background: transparent;
            border-radius: 5px;
            cursor: pointer;
            font-size: 11px;
        }

        @media (max-width: 600px) {
            .product-info-grid {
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

        <header class="topbar">
            <div>
                <p class="eyebrow">STOCK CONTROL</p>
                <h1>Inventory</h1>
            </div>
        </header>

        <?php if ($message): ?>

            <div class="inventory-message <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>

        <?php endif; ?>

        <!-- ================================= -->
        <!-- INVENTORY OVERVIEW -->
        <!-- ================================= -->

        <section class="welcome">

            <div>
                <p class="eyebrow">DEHLEEZ WAREHOUSE</p>

                <h2>Inventory Overview</h2>

                <p>
                    Monitor stock levels across all sizes and colours.
                </p>
            </div>

            <span class="status">LIVE INVENTORY</span>

        </section>

        <!-- ================================= -->
        <!-- INVENTORY STATISTICS -->
        <!-- ================================= -->

        <section class="stats-grid">

            <div class="stat-card">
                <p>Total Stock Units</p>

                <h2>
                    <?= number_format((int)$totalStock) ?>
                </h2>

                <small>Units across all variants</small>
            </div>

            <div class="stat-card">
                <p>Total Variants</p>

                <h2>
                    <?= number_format((int)$totalVariants) ?>
                </h2>

                <small>Size and colour combinations</small>
            </div>

            <div class="stat-card">
                <p>Low Stock</p>

                <h2>
                    <?= number_format((int)$lowStock) ?>
                </h2>

                <small>At or below reorder level</small>
            </div>

        </section>

        <!-- ================================= -->
        <!-- BARCODE SCANNER AND STOCK CONTROL -->
        <!-- ================================= -->

        <section class="inventory-scanner">

            <div>
                <h3>Inventory Barcode Scanner</h3>

                <p class="scanner-description">
                    Scan a product to find its variant and manage its stock.
                </p>
            </div>

            <!-- USB SCANNER -->

            <div style="margin-top:18px;">

                <label
                    for="inventoryUsbInput"
                    style="display:block;color:#858b98;font-size:12px;margin-bottom:7px;"
                >
                    USB Barcode Scanner
                </label>

                <form id="inventoryUsbForm">

                    <input
                        type="text"
                        id="inventoryUsbInput"
                        class="scanner-input"
                        placeholder="Click here and scan a barcode..."
                        autocomplete="off"
                    >

                </form>

                <p class="scanner-help">
                    Connect your USB scanner, click the field and scan. Press Enter to search.
                </p>

            </div>

            <!-- CAMERA -->

            <div id="inventoryBarcodeReader" style="display:none;"></div>

            <div id="inventoryScannerStatus" class="scanner-status">
                Camera is currently off.
            </div>

            <div class="scanner-buttons">

                <button
                    type="button"
                    id="inventoryStartScanner"
                    class="scanner-start"
                >
                    Start Camera Scanner
                </button>

                <button
                    type="button"
                    id="inventoryStopScanner"
                    class="scanner-stop"
                    style="display:none;"
                >
                    Stop Scanner
                </button>

            </div>

            <!-- SELECTED PRODUCT -->

            <div id="selectedProduct" class="selected-product">

                <h3>Selected Product</h3>

                <strong id="selectedProductName"></strong>

                <div class="product-info-grid">

                    <div class="product-info-item">
                        <small>SKU</small>
                        <strong id="selectedSKU">-</strong>
                    </div>

                    <div class="product-info-item">
                        <small>Barcode</small>
                        <strong id="selectedBarcode">-</strong>
                    </div>

                    <div class="product-info-item">
                        <small>Colour / Size</small>
                        <strong id="selectedVariant">-</strong>
                    </div>

                    <div class="product-info-item">
                        <small>Current Stock</small>
                        <strong id="selectedStock">-</strong>
                    </div>

                    <div class="product-info-item">
                        <small>Reorder Level</small>
                        <strong id="selectedReorder">-</strong>
                    </div>

                    <div class="product-info-item">
                        <small>Stock Status</small>
                        <strong id="selectedStockStatus">-</strong>
                    </div>

                </div>

                <!-- STOCK UPDATE FORM -->

                <form
                    method="POST"
                    class="stock-update-form"
                    id="stockUpdateForm"
                >

                    <input
                        type="hidden"
                        name="variant_id"
                        id="selectedVariantId"
                    >

                    <label for="movementType">
                        Stock Operation
                    </label>

                    <select
                        name="movement_type"
                        id="movementType"
                        required
                    >
                        <option value="Stock In">
                            Stock In — Add incoming units
                        </option>

                        <option value="Adjustment">
                            Adjustment — Set actual physical count
                        </option>
                    </select>

                    <label id="quantityLabel" for="stockQuantity">
                        Quantity to Add
                    </label>

                    <input
                        type="number"
                        name="quantity"
                        id="stockQuantity"
                        min="0"
                        step="1"
                        required
                    >

                    <p
                        id="adjustmentHelp"
                        class="scanner-help"
                        style="margin-top:-8px;margin-bottom:14px;"
                    >
                        For adjustment, enter the actual number of units physically present.
                    </p>

                    <label for="stockNotes">
                        Notes (Optional)
                    </label>

                    <textarea
                        name="notes"
                        id="stockNotes"
                        placeholder="Example: New winter stock received"
                    ></textarea>

                    <button
                        type="submit"
                        name="update_stock"
                        class="stock-action-button"
                        onclick="return confirm('Confirm this inventory update?')"
                    >
                        Save Stock Update
                    </button>

                </form>

            </div>

        </section>

        <!-- ================================= -->
        <!-- INVENTORY RECORDS -->
        <!-- ================================= -->

        <section class="panel">

            <div class="panel-heading">

                <div>
                    <p class="eyebrow">STOCK REGISTER</p>
                    <h3>Inventory Records</h3>
                </div>

                <span class="muted">
                    <?= count($inventory) ?> records found
                </span>

            </div>

            <!-- SEARCH AND FILTER -->

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search product, colour, SKU or barcode..."
                    value="<?= e($search) ?>"
                >

                <select name="filter" class="filter-select">

                    <option
                        value="all"
                        <?= $filter === 'all' ? 'selected' : '' ?>
                    >
                        All Stock
                    </option>

                    <option
                        value="low"
                        <?= $filter === 'low' ? 'selected' : '' ?>
                    >
                        Low Stock
                    </option>

                    <option
                        value="healthy"
                        <?= $filter === 'healthy' ? 'selected' : '' ?>
                    >
                        Healthy Stock
                    </option>

                </select>

                <button type="submit">
                    Apply
                </button>

                <a href="inventory.php">
                    Reset
                </a>
<button
    type="submit"
    name="export"
    value="csv"
    style="background:#193328;color:#a5e4bf;border:1px solid #285640;"
>
    Export CSV
</button>
            </form>

            <!-- INVENTORY TABLE -->

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>PRODUCT</th>
                            <th>SKU</th>
                            <th>COLOUR</th>
                            <th>SIZE</th>
                            <th>QUANTITY</th>
                            <th>REORDER LEVEL</th>
                            <th>STATUS</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php foreach ($inventory as $item): ?>

                        <?php
                        $isLow =
                            $item['stock_quantity'] <=
                            $item['reorder_level'];
                        ?>

                        <tr>

                            <td>
                                <strong>
                                    <?= e($item['product_name']) ?>
                                </strong>
                            </td>

                            <td>
                                <?= e($item['sku']) ?>
                            </td>

                            <td>
                                <?= e($item['color']) ?>
                            </td>

                            <td>
                                <?= e($item['size']) ?>
                            </td>

                            <td>
                                <?= (int)$item['stock_quantity'] ?>
                            </td>

                            <td>
                                <?= (int)$item['reorder_level'] ?>
                            </td>

                            <td>

                                <span class="<?= $isLow ? 'stock-low' : 'order-status' ?>">

                                    <?= $isLow ? 'Low Stock' : 'In Stock' ?>

                                </span>

                            </td>

                            <td>

                                <div class="inventory-table-actions">

                                    <button
                                        type="button"
                                        class="select-inventory-product"
                                        data-variant-id="<?= (int)$item['variant_id'] ?>"
                                        data-product="<?= e($item['product_name']) ?>"
                                        data-sku="<?= e($item['sku']) ?>"
                                        data-barcode="<?= e($item['barcode']) ?>"
                                        data-color="<?= e($item['color']) ?>"
                                        data-size="<?= e($item['size']) ?>"
                                        data-stock="<?= (int)$item['stock_quantity'] ?>"
                                        data-reorder="<?= (int)$item['reorder_level'] ?>"
                                    >
                                        Manage
                                    </button>

                                </div>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <?php if (!$inventory): ?>

                        <tr>
                            <td colspan="8">
                                No inventory records found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>
            DEHLEEZ POS · Inventory Management
        </footer>

    </main>

</div>

<!-- CAMERA SCANNER LIBRARY -->

<script src="https://unpkg.com/html5-qrcode"></script>

<script>

// ==========================================
// ELEMENTS
// ==========================================

const inventoryUsbForm =
    document.getElementById('inventoryUsbForm');

const inventoryUsbInput =
    document.getElementById('inventoryUsbInput');

const inventoryStartScanner =
    document.getElementById('inventoryStartScanner');

const inventoryStopScanner =
    document.getElementById('inventoryStopScanner');

const inventoryBarcodeReader =
    document.getElementById('inventoryBarcodeReader');

const inventoryScannerStatus =
    document.getElementById('inventoryScannerStatus');

const selectedProduct =
    document.getElementById('selectedProduct');

const movementType =
    document.getElementById('movementType');

const quantityLabel =
    document.getElementById('quantityLabel');

const adjustmentHelp =
    document.getElementById('adjustmentHelp');

let inventoryScanner = null;
let inventoryScannerRunning = false;
let inventoryScannerBusy = false;


// ==========================================
// STATUS
// ==========================================

function inventoryScannerMessage(message, color = '#858b98') {

    inventoryScannerStatus.textContent = message;
    inventoryScannerStatus.style.color = color;

}


// ==========================================
// DISPLAY PRODUCT
// ==========================================

function displayInventoryProduct(product) {

    selectedProduct.style.display = 'block';

    document.getElementById('selectedProductName').textContent =
        product.product_name;

    document.getElementById('selectedSKU').textContent =
        product.sku || '-';

    document.getElementById('selectedBarcode').textContent =
        product.barcode || '-';

    document.getElementById('selectedVariant').textContent =
        product.color + ' / ' + product.size;

    document.getElementById('selectedStock').textContent =
        product.stock_quantity;

    document.getElementById('selectedReorder').textContent =
        product.reorder_level;

    const isLow =
        Number(product.stock_quantity) <=
        Number(product.reorder_level);

    document.getElementById('selectedStockStatus').textContent =
        isLow ? 'Low Stock' : 'In Stock';

    document.getElementById('selectedStockStatus').style.color =
        isLow ? '#ff8888' : '#a5e4bf';

    document.getElementById('selectedVariantId').value =
        product.variant_id;

    // Reset operation and quantity.
    movementType.value = 'Stock In';
    document.getElementById('stockQuantity').value = '';
    document.getElementById('stockNotes').value = '';

    updateInventoryQuantityLabel();

    selectedProduct.scrollIntoView({
        behavior: 'smooth',
        block: 'nearest'
    });

}


// ==========================================
// MANUAL TABLE PRODUCT SELECTION
// ==========================================

document.querySelectorAll('.select-inventory-product').forEach(button => {

    button.addEventListener('click', function() {

        const product = {
            variant_id: this.dataset.variantId,
            product_name: this.dataset.product,
            sku: this.dataset.sku,
            barcode: this.dataset.barcode,
            color: this.dataset.color,
            size: this.dataset.size,
            stock_quantity: this.dataset.stock,
            reorder_level: this.dataset.reorder
        };

        displayInventoryProduct(product);

    });

});


// ==========================================
// STOCK OPERATION LABEL
// ==========================================

function updateInventoryQuantityLabel() {

    if (movementType.value === 'Stock In') {

        quantityLabel.textContent = 'Quantity to Add';

        adjustmentHelp.textContent =
            'Enter how many incoming units you are adding.';

    } else {

        quantityLabel.textContent = 'Actual Physical Stock Count';

        adjustmentHelp.textContent =
            'Enter the total number of units physically present. This replaces the recorded stock balance.';

    }

}

movementType.addEventListener(
    'change',
    updateInventoryQuantityLabel
);


// ==========================================
// BARCODE LOOKUP
// ==========================================

async function lookupInventoryBarcode(barcode) {

    barcode = String(barcode || '').trim();

    if (!barcode || inventoryScannerBusy) {
        return;
    }

    inventoryScannerBusy = true;

    inventoryScannerMessage(
        'Looking up barcode: ' + barcode,
        '#d4b477'
    );

    try {

        const formData = new FormData();

        formData.append('lookup_barcode', '1');
        formData.append('barcode', barcode);

        const response = await fetch('inventory.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) {
            throw new Error('Server error: ' + response.status);
        }

        const result = await response.json();

        if (!result.success) {

            inventoryScannerMessage(
                result.message,
                '#ff8888'
            );

            inventoryScannerBusy = false;

            inventoryUsbInput.value = '';
            inventoryUsbInput.focus();

            return;
        }

        displayInventoryProduct(result.product);

        inventoryScannerMessage(
            'Product found: ' +
            result.product.product_name +
            ' — ' +
            result.product.color +
            ' / ' +
            result.product.size,
            '#a5e4bf'
        );

        inventoryUsbInput.value = '';

    } catch (error) {

        console.error(error);

        inventoryScannerMessage(
            'Barcode lookup failed. Please try again.',
            '#ff8888'
        );

    }

    inventoryScannerBusy = false;

}


// ==========================================
// USB SCANNER
// ==========================================

inventoryUsbForm.addEventListener('submit', function(event) {

    event.preventDefault();

    const barcode = inventoryUsbInput.value.trim();

    if (!barcode) {
        return;
    }

    lookupInventoryBarcode(barcode);

});


// ==========================================
// CAMERA SCANNER START
// ==========================================

async function startInventoryScanner() {

    if (inventoryScannerRunning || inventoryScannerBusy) {
        return;
    }

    if (typeof Html5Qrcode === 'undefined') {

        inventoryScannerMessage(
            'Scanner library could not load. Check your internet connection.',
            '#ff8888'
        );

        return;
    }

    try {

        inventoryBarcodeReader.style.display = 'block';

        inventoryScannerMessage(
            'Requesting camera access...',
            '#d4b477'
        );

        inventoryScanner = new Html5Qrcode(
            'inventoryBarcodeReader'
        );

        const formats = [
            Html5QrcodeSupportedFormats.CODE_128,
            Html5QrcodeSupportedFormats.CODE_39,
            Html5QrcodeSupportedFormats.EAN_13,
            Html5QrcodeSupportedFormats.EAN_8,
            Html5QrcodeSupportedFormats.UPC_A,
            Html5QrcodeSupportedFormats.UPC_E
        ];

        await inventoryScanner.start(
            { facingMode: 'environment' },
            {
                fps: 10,
                qrbox: {
                    width: 280,
                    height: 130
                },
                formatsToSupport: formats,
                aspectRatio: 1.5
            },
            function(decodedText) {

                if (inventoryScannerBusy) {
                    return;
                }

                stopInventoryScanner().then(function() {
                    lookupInventoryBarcode(decodedText);
                });

            },
            function() {
                // Ignore unsuccessful camera frame reads.
            }
        );

        inventoryScannerRunning = true;

        inventoryStartScanner.style.display = 'none';
        inventoryStopScanner.style.display = 'inline-block';

        inventoryScannerMessage(
            'Camera active. Point it at a product barcode.',
            '#a5e4bf'
        );

    } catch (error) {

        console.error('Inventory camera error:', error);

        inventoryBarcodeReader.style.display = 'none';

        inventoryScannerRunning = false;

        inventoryScannerMessage(
            'Could not start camera. Check camera permissions. ' +
            (error.message || error),
            '#ff8888'
        );

    }

}


// ==========================================
// CAMERA SCANNER STOP
// ==========================================

async function stopInventoryScanner() {

    if (!inventoryScanner || !inventoryScannerRunning) {
        return;
    }

    try {

        await inventoryScanner.stop();
        await inventoryScanner.clear();

    } catch (error) {

        console.error('Camera stop error:', error);

    }

    inventoryScannerRunning = false;

    inventoryBarcodeReader.style.display = 'none';

    inventoryStartScanner.style.display = 'inline-block';
    inventoryStopScanner.style.display = 'none';

}


// ==========================================
// CAMERA BUTTONS
// ==========================================

inventoryStartScanner.addEventListener(
    'click',
    startInventoryScanner
);

inventoryStopScanner.addEventListener(
    'click',
    stopInventoryScanner
);


// ==========================================
// CLEANUP
// ==========================================

window.addEventListener('beforeunload', function() {

    if (inventoryScanner && inventoryScannerRunning) {

        inventoryScanner.stop().catch(function() {});

    }

});

</script>

</body>
</html>
