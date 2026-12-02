<?php
require_once __DIR__ . "/includes/auth.php";
if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
require_once "config/database.php";

// ==========================================
// INITIAL SETUP
// ==========================================

if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
    $_SESSION['cart'] = [];
}

// Convert older cart format if necessary
foreach ($_SESSION['cart'] as $variantId => $item) {
    if (is_array($item)) {
        $_SESSION['cart'][$variantId] = (int)($item['quantity'] ?? 1);
    } else {
        $_SESSION['cart'][$variantId] = (int)$item;
    }
}

$message = "";
$messageType = "error";

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function redirectToSale() {
    header("Location: new-sale.php");
    exit;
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
                pv.variant_id,
                pv.barcode,
                pv.sku,
                pv.color,
                pv.size,
                p.product_name,
                p.selling_price,
                i.stock_quantity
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
                'message' => 'No product found for barcode: ' . $barcode
            ]);
            exit;
        }

        $currentQuantity = (int)(
            $_SESSION['cart'][$product['variant_id']] ?? 0
        );

        if ((int)$product['stock_quantity'] < 1) {
            echo json_encode([
                'success' => false,
                'message' => 'This product is out of stock.'
            ]);
            exit;
        }

        if (
            $currentQuantity + 1 >
            (int)$product['stock_quantity']
        ) {
            echo json_encode([
                'success' => false,
                'message' => 'Maximum available stock already added to cart.'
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
            'message' => 'Barcode lookup failed. Please try again.'
        ]);
    }

    exit;
}

// ==========================================
// ADD PRODUCT TO CART - MANUAL AND SCANNER
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_to_cart'])
) {
    $variantId = (int)($_POST['variant_id'] ?? 0);
    $quantity = (int)($_POST['quantity'] ?? 1);

    if ($variantId < 1 || $quantity < 1) {
        $message = "Please enter a valid product and quantity.";
    } else {
        $stmt = $pdo->prepare("
            SELECT stock_quantity
            FROM Inventory
            WHERE variant_id = ?
        ");

        $stmt->execute([$variantId]);
        $stock = $stmt->fetchColumn();

        if ($stock === false) {
            $message = "Product variant not found.";
        } else {
            $currentQuantity = (int)(
                $_SESSION['cart'][$variantId] ?? 0
            );

            if ($currentQuantity + $quantity > (int)$stock) {
                $message = "Not enough stock available.";
            } else {
                $_SESSION['cart'][$variantId] =
                    $currentQuantity + $quantity;

                $message = "Product added to cart.";
                $messageType = "success";
            }
        }
    }
}

// ==========================================
// REMOVE PRODUCT FROM CART
// ==========================================

if (isset($_GET['remove'])) {
    $removeId = (int)$_GET['remove'];

    unset($_SESSION['cart'][$removeId]);

    redirectToSale();
}

// ==========================================
// CLEAR CART
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['clear_cart'])
) {
    $_SESSION['cart'] = [];
    redirectToSale();
}

// ==========================================
// ADD CUSTOMER
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['add_customer'])
) {
    $name = trim($_POST['new_customer_name'] ?? '');
    $phone = trim($_POST['new_customer_phone'] ?? '');
    $email = trim($_POST['new_customer_email'] ?? '');

    if ($name === '') {
        $message = "Customer name is required.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO Customers (
                    customer_name,
                    phone,
                    email,
                    registration_date
                )
                VALUES (?, ?, ?, CURDATE())
            ");

            $stmt->execute([
                $name,
                $phone !== '' ? $phone : null,
                $email !== '' ? $email : null
            ]);

            $newCustomerId = (int)$pdo->lastInsertId();

            header(
                "Location: new-sale.php?customer_added=" .
                $newCustomerId
            );
            exit;

        } catch (PDOException $error) {
            $message = "Could not save customer: " .
                $error->getMessage();
        }
    }
}

// ==========================================
// CHECKOUT
// ==========================================

if (
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    isset($_POST['checkout'])
) {
    try {
        if (empty($_SESSION['cart'])) {
            throw new Exception("Your cart is empty.");
        }

        $customerId = !empty($_POST['customer_id'])
            ? (int)$_POST['customer_id']
            : null;

        $employeeId = !empty($_POST['employee_id'])
            ? (int)$_POST['employee_id']
            : null;

        $orderType = $_POST['order_type'] ?? 'In-store';

        $paymentMethod = $_POST['payment_method'] ?? 'Cash';

        $shippingAddress = trim(
            $_POST['shipping_address'] ?? ''
        );

        $shippingFee = max(
            0,
            (float)($_POST['shipping_fee'] ?? 0)
        );

        $voucherId = !empty($_POST['voucher_id'])
            ? (int)$_POST['voucher_id']
            : null;

        if (!in_array(
            $orderType,
            ['Online', 'In-store'],
            true
        )) {
            throw new Exception("Invalid order type.");
        }

        $allowedPayments = [
            'Cash',
            'Cash on Delivery',
            'Bank Transfer',
            'Card'
        ];

        if (!in_array(
            $paymentMethod,
            $allowedPayments,
            true
        )) {
            throw new Exception("Invalid payment method.");
        }

        if (
            $orderType === 'Online' &&
            $shippingAddress === ''
        ) {
            throw new Exception(
                "Please enter the shipping address for an online order."
            );
        }

        if ($customerId !== null) {
            $check = $pdo->prepare("
                SELECT customer_id
                FROM Customers
                WHERE customer_id = ?
            ");
            $check->execute([$customerId]);

            if (!$check->fetchColumn()) {
                throw new Exception("Selected customer does not exist.");
            }
        }

        if ($employeeId !== null) {
            $check = $pdo->prepare("
                SELECT employee_id
                FROM Employees
                WHERE employee_id = ?
            ");
            $check->execute([$employeeId]);

            if (!$check->fetchColumn()) {
                throw new Exception("Selected employee does not exist.");
            }
        }

        $pdo->beginTransaction();

        // ----------------------------------
        // CHECK STOCK AND GET PRICES
        // ----------------------------------

        $cartItems = [];
        $subtotal = 0;

        $stockStmt = $pdo->prepare("
            SELECT
                pv.variant_id,
                pv.sku,
                pv.color,
                pv.size,
                p.product_name,
                p.selling_price,
                i.stock_quantity
            FROM Product_Variants pv
            JOIN Products p
                ON pv.product_id = p.product_id
            JOIN Inventory i
                ON pv.variant_id = i.variant_id
            WHERE pv.variant_id = ?
              AND p.is_active = 1
            FOR UPDATE
        ");

        foreach ($_SESSION['cart'] as $variantId => $quantity) {
            $variantId = (int)$variantId;
            $quantity = (int)$quantity;

            $stockStmt->execute([$variantId]);
            $product = $stockStmt->fetch(PDO::FETCH_ASSOC);

            if (!$product) {
                throw new Exception(
                    "A product in your cart is no longer available."
                );
            }

            if (
                $quantity < 1 ||
                $quantity > (int)$product['stock_quantity']
            ) {
                throw new Exception(
                    "Insufficient stock for " .
                    $product['product_name'] .
                    " (" . $product['color'] .
                    " / " . $product['size'] . ")."
                );
            }

            $product['quantity'] = $quantity;

            $product['line_total'] =
                (float)$product['selling_price'] * $quantity;

            $cartItems[] = $product;

            $subtotal += $product['line_total'];
        }

        // ----------------------------------
        // VALIDATE VOUCHER
        // ----------------------------------

        $discount = 0;

        if ($voucherId) {
            $voucherStmt = $pdo->prepare("
                SELECT *
                FROM Vouchers
                WHERE voucher_id = ?
                  AND is_active = 1
                  AND start_date <= CURDATE()
                  AND end_date >= CURDATE()
                FOR UPDATE
            ");

            $voucherStmt->execute([$voucherId]);

            $voucher = $voucherStmt->fetch(PDO::FETCH_ASSOC);

            if (!$voucher) {
                throw new Exception(
                    "This voucher is invalid or expired."
                );
            }

            if (
                $subtotal <
                (float)$voucher['minimum_order']
            ) {
                throw new Exception(
                    "Minimum order for this voucher is Rs. " .
                    number_format(
                        (float)$voucher['minimum_order']
                    )
                );
            }

            $discountType = strtolower(
                trim($voucher['discount_type'])
            );

            $discountValue = (float)$voucher['discount_value'];

            if (
                in_array(
                    $discountType,
                    ['percentage', 'percent'],
                    true
                )
            ) {
                $discount = $subtotal *
                    ($discountValue / 100);
            } else {
                $discount = $discountValue;
            }

            if ($voucher['max_discount'] !== null) {
                $discount = min(
                    $discount,
                    (float)$voucher['max_discount']
                );
            }

            $discount = min($discount, $subtotal);
        }

        $total = $subtotal - $discount + $shippingFee;

        // ----------------------------------
        // ORDER AND PAYMENT STATUS
        // ----------------------------------

        $orderStatus = $orderType === 'In-store'
            ? 'Completed'
            : 'Processing';

        // COD is pending until the customer pays.
        $paymentStatus = $paymentMethod === 'Cash on Delivery'
            ? 'Pending'
            : 'Paid';

        // ----------------------------------
        // CREATE SALE
        // ----------------------------------

        $saleStmt = $pdo->prepare("
            INSERT INTO Sales (
                customer_id,
                employee_id,
                voucher_id,
                order_type,
                order_status,
                sale_date,
                shipping_address,
                subtotal,
                discount_amount,
                shipping_fee,
                total_amount
            )
            VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?, ?, ?)
        ");

        $saleStmt->execute([
            $customerId,
            $employeeId,
            $voucherId,
            $orderType,
            $orderStatus,
            $shippingAddress,
            $subtotal,
            $discount,
            $shippingFee,
            $total
        ]);

        $saleId = (int)$pdo->lastInsertId();

        // ----------------------------------
        // SAVE SALE DETAILS
        // DEDUCT STOCK
        // RECORD INVENTORY TRANSACTIONS
        // ----------------------------------

        $detailStmt = $pdo->prepare("
            INSERT INTO Sale_Details (
                sale_id,
                variant_id,
                quantity,
                unit_price
            )
            VALUES (?, ?, ?, ?)
        ");

        $updateStock = $pdo->prepare("
            UPDATE Inventory
            SET stock_quantity = stock_quantity - ?,
                last_updated = CURRENT_TIMESTAMP
            WHERE variant_id = ?
              AND stock_quantity >= ?
        ");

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
            VALUES (?, 'Sale', ?, ?, ?, ?, ?, NOW())
        ");

        foreach ($cartItems as $item) {
            $stockBefore = (int)$item['stock_quantity'];
            $quantitySold = (int)$item['quantity'];
            $stockAfter = $stockBefore - $quantitySold;

            $detailStmt->execute([
                $saleId,
                $item['variant_id'],
                $quantitySold,
                $item['selling_price']
            ]);

            $updateStock->execute([
                $quantitySold,
                $item['variant_id'],
                $quantitySold
            ]);

            if ($updateStock->rowCount() !== 1) {
                throw new Exception(
                    "Stock deduction failed. Please try again."
                );
            }

            $transactionStmt->execute([
                $item['variant_id'],
                $quantitySold,
                $stockBefore,
                $stockAfter,
                $saleId,
                "Stock deducted for Sale #" . $saleId
            ]);
        }

        // ----------------------------------
        // SAVE PAYMENT
        // ----------------------------------

        $paymentStmt = $pdo->prepare("
            INSERT INTO Payments (
                sale_id,
                payment_method,
                payment_status,
                payment_amount,
                payment_date
            )
            VALUES (?, ?, ?, ?, NOW())
        ");

        $paymentStmt->execute([
            $saleId,
            $paymentMethod,
            $paymentStatus,
            $total
        ]);

        // ----------------------------------
        // COMMIT
        // ----------------------------------

        $pdo->commit();

        $_SESSION['cart'] = [];

        header("Location: invoice.php?id=" . $saleId);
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
// FETCH PRODUCTS
// ==========================================

$stmt = $pdo->query("
    SELECT
        pv.variant_id,
        pv.sku,
        pv.barcode,
        pv.color,
        pv.size,
        p.product_name,
        p.selling_price,
        i.stock_quantity
    FROM Product_Variants pv
    JOIN Products p
        ON pv.product_id = p.product_id
    JOIN Inventory i
        ON pv.variant_id = i.variant_id
    WHERE i.stock_quantity > 0
      AND p.is_active = 1
    ORDER BY p.product_name, pv.color, pv.size
");

$products = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ==========================================
// FETCH CART DETAILS
// ==========================================

$cartItems = [];
$cartTotal = 0;
$cartCount = 0;

if (!empty($_SESSION['cart'])) {
    $ids = array_map(
        'intval',
        array_keys($_SESSION['cart'])
    );

    $placeholders = implode(
        ',',
        array_fill(0, count($ids), '?')
    );

    $stmt = $pdo->prepare("
        SELECT
            pv.variant_id,
            pv.sku,
            pv.barcode,
            pv.color,
            pv.size,
            p.product_name,
            p.selling_price,
            i.stock_quantity
        FROM Product_Variants pv
        JOIN Products p
            ON pv.product_id = p.product_id
        JOIN Inventory i
            ON pv.variant_id = i.variant_id
        WHERE pv.variant_id IN ($placeholders)
    ");

    $stmt->execute($ids);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as $row) {
        $quantity = (int)(
            $_SESSION['cart'][$row['variant_id']]
        );

        $row['quantity'] = $quantity;

        $row['line_total'] =
            (float)$row['selling_price'] * $quantity;

        $cartItems[] = $row;

        $cartTotal += $row['line_total'];
        $cartCount += $quantity;
    }
}

// ==========================================
// FETCH CUSTOMERS, EMPLOYEES AND VOUCHERS
// ==========================================

$customers = $pdo->query("
    SELECT customer_id, customer_name
    FROM Customers
    ORDER BY customer_name
")->fetchAll(PDO::FETCH_ASSOC);

$employees = $pdo->query("
    SELECT employee_id, employee_name
    FROM Employees
    ORDER BY employee_name
")->fetchAll(PDO::FETCH_ASSOC);

$vouchers = $pdo->query("
    SELECT
        voucher_id,
        voucher_code,
        discount_type,
        discount_value,
        minimum_order,
        max_discount
    FROM Vouchers
    WHERE is_active = 1
      AND start_date <= CURDATE()
      AND end_date >= CURDATE()
    ORDER BY voucher_code
")->fetchAll(PDO::FETCH_ASSOC);

$selectedCustomerId = (int)(
    $_GET['customer_added'] ?? 0
);

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>New Sale | Dehleez</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>

        .pos-layout {
            display: grid;
            grid-template-columns:
                minmax(0, 1.6fr)
                minmax(280px, 1fr);
            gap: 20px;
            align-items: start;
        }

        .pos-panel {
            min-width: 0;
        }

        .pos-form-group {
            margin-bottom: 16px;
        }

        .pos-form-group label {
            display: block;
            font-size: 12px;
            color: #858b98;
            margin-bottom: 7px;
        }

        .pos-form-group input,
        .pos-form-group select,
        .pos-form-group textarea {
            width: 100%;
            padding: 11px;
            background: #0b0d10;
            border: 1px solid #252a32;
            border-radius: 6px;
            color: #f1f2f4;
            font-size: 13px;
        }

        .pos-form-group textarea {
            resize: vertical;
            min-height: 75px;
        }

        .pos-add-form {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px;
        }

        .pos-add-form input {
            width: 55px;
            min-width: 0;
            padding: 7px 4px;
        }

        .pos-add-form button,
        .checkout-button,
        .clear-button {
            padding: 10px 14px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-weight: 600;
            font-size: 12px;
        }

        .pos-add-form button,
        .checkout-button {
            background: #d4b477;
            color: #101216;
        }

        .checkout-button {
            width: 100%;
            padding: 14px;
            margin-top: 12px;
        }

        .clear-button {
            background: #252a32;
            color: #f1f2f4;
        }

        .pos-alert {
            padding: 12px 15px;
            border-radius: 6px;
            margin-bottom: 18px;
            font-size: 13px;
        }

        .pos-alert.error {
            background: #3a2020;
            color: #ffaaaa;
        }

        .pos-alert.success {
            background: #193328;
            color: #a5e4bf;
        }

        .cart-line {
            padding: 14px 0;
            border-bottom: 1px solid #252a32;
        }

        .cart-line small {
            color: #858b98;
        }

        .cart-line-total {
            color: #d4b477;
            margin-top: 5px;
        }

        .cart-remove {
            color: #e07878;
            font-size: 11px;
        }

        .cart-subtotal {
            display: flex;
            justify-content: space-between;
            gap: 10px;
            padding: 15px 0;
            border-top: 1px solid #252a32;
            margin-top: 8px;
        }

        .pos-products-table {
            width: 100%;
            table-layout: fixed;
        }

        .pos-products-table th,
        .pos-products-table td {
            padding: 12px 8px;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .pos-products-table th:nth-child(1) { width: 30%; }
        .pos-products-table th:nth-child(2) { width: 20%; }
        .pos-products-table th:nth-child(3) { width: 15%; }
        .pos-products-table th:nth-child(4) { width: 10%; }
        .pos-products-table th:nth-child(5) { width: 25%; }

        /* BARCODE SCANNER */

        .scanner-panel {
            padding: 18px;
            margin-bottom: 20px;
            background: #15191f;
            border: 1px solid #303640;
            border-radius: 9px;
        }

        .scanner-panel h3 {
            margin-bottom: 6px;
        }

        .scanner-description {
            color: #858b98;
            font-size: 12px;
        }

        #barcodeReader {
            width: 100%;
            max-width: 430px;
            margin: 15px auto;
            overflow: hidden;
            border-radius: 8px;
        }

        #barcodeReader video {
            width: 100% !important;
            border-radius: 8px;
        }

        .scanner-status {
            font-size: 12px;
            color: #858b98;
            margin: 12px 0;
            overflow-wrap: anywhere;
        }

        .scanner-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .scanner-buttons button {
            cursor: pointer;
        }

        .usb-input {
            width: 100%;
            padding: 13px;
            background: #0b0d10;
            border: 1px solid #d4b477;
            border-radius: 6px;
            color: #fff;
            font-size: 14px;
        }

        .scanner-help {
            font-size: 11px;
            color: #858b98;
            margin-top: 6px;
        }

        @media (max-width: 950px) {
            .pos-layout {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 600px) {
            .pos-products-table th,
            .pos-products-table td {
                padding: 9px 5px;
                font-size: 11px;
            }

            .pos-add-form {
                flex-direction: column;
                align-items: stretch;
            }

            .pos-add-form input,
            .pos-add-form button {
                width: 100%;
            }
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
                <h2>New Sale</h2>
                <p>Create a customer order and process payment</p>
            </div>
        </header>

        <?php if ($message): ?>
            <div class="pos-alert <?= e($messageType) ?>">
                <?= e($message) ?>
            </div>
        <?php endif; ?>

        <div class="pos-layout">

            <!-- ================================= -->
            <!-- PRODUCT SELECTION -->
            <!-- ================================= -->

            <section class="panel pos-panel">

                <!-- BARCODE SCANNER PANEL -->

                <div class="scanner-panel">

                    <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">

                        <div>
                            <h3>Barcode Scanner</h3>

                            <p class="scanner-description">
                                Scan a product barcode to add it directly to your cart.
                            </p>
                        </div>

                        <span style="font-size:11px;color:#d4b477;">
                            Camera / USB
                        </span>

                    </div>

                    <div id="barcodeReader" style="display:none;"></div>

                    <div id="barcodeStatus" class="scanner-status">
                        Camera is currently off.
                    </div>

                    <!-- USB SCANNER -->

                    <div style="margin:15px 0;">

                        <label for="usbBarcodeInput"
                               style="display:block;color:#858b98;font-size:12px;margin-bottom:7px;">

                            USB Barcode Scanner

                        </label>

                        <form id="usbBarcodeForm">

                            <input
                                type="text"
                                id="usbBarcodeInput"
                                class="usb-input"
                                placeholder="Click here and scan a barcode..."
                                autocomplete="off"
                            >

                        </form>

                        <p class="scanner-help">
                            Connect your USB scanner, click the field and scan. Press Enter to add.
                        </p>

                    </div>

                    <!-- CAMERA CONTROLS -->

                    <div class="scanner-buttons">

                        <button
                            type="button"
                            id="startScanner"
                            class="checkout-button"
                            style="width:auto;margin:0;"
                        >
                            Start Camera Scanner
                        </button>

                        <button
                            type="button"
                            id="stopScanner"
                            class="clear-button"
                            style="display:none;"
                        >
                            Stop Scanner
                        </button>

                    </div>

                </div>

                <!-- MANUAL PRODUCT SELECTION -->

                <div class="panel-header">

                    <h3>Select Products</h3>

                    <span>
                        <?= count($products) ?> variants available
                    </span>

                </div>

                <div class="table-wrapper">

                    <table class="pos-products-table">

                        <thead>
                            <tr>
                                <th>PRODUCT</th>
                                <th>VARIANT</th>
                                <th>PRICE</th>
                                <th>STOCK</th>
                                <th>ADD</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (empty($products)): ?>

                                <tr>
                                    <td colspan="5">
                                        No available products.
                                    </td>
                                </tr>

                            <?php else: ?>

                                <?php foreach ($products as $product): ?>

                                    <tr>

                                        <td>
                                            <?= e($product['product_name']) ?>
                                        </td>

                                        <td>
                                            <?= e($product['color']) ?>
                                            /
                                            <?= e($product['size']) ?>
                                        </td>

                                        <td>
                                            Rs.
                                            <?= number_format($product['selling_price']) ?>
                                        </td>

                                        <td>
                                            <?= (int)$product['stock_quantity'] ?>
                                        </td>

                                        <td>

                                            <form
                                                method="POST"
                                                class="pos-add-form"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="variant_id"
                                                    value="<?= (int)$product['variant_id'] ?>"
                                                >

                                                <input
                                                    type="number"
                                                    name="quantity"
                                                    value="1"
                                                    min="1"
                                                    max="<?= (int)$product['stock_quantity'] ?>"
                                                    required
                                                >

                                                <button
                                                    type="submit"
                                                    name="add_to_cart"
                                                >
                                                    Add
                                                </button>

                                            </form>

                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </section>

            <!-- ================================= -->
            <!-- CART AND CHECKOUT -->
            <!-- ================================= -->

            <section class="panel pos-panel">

                <div class="panel-header">

                    <h3>Shopping Cart</h3>

                    <span>
                        <?= $cartCount ?> items
                    </span>

                </div>

                <?php if (empty($cartItems)): ?>

                    <p style="color:#858b98;padding:20px 0;">
                        Your cart is empty. Add products to begin.
                    </p>

                <?php else: ?>

                    <?php foreach ($cartItems as $item): ?>

                        <div class="cart-line">

                            <strong>
                                <?= e($item['product_name']) ?>
                            </strong>

                            <br>

                            <small>
                                <?= e($item['color']) ?>
                                /
                                <?= e($item['size']) ?>
                                · <?= e($item['sku']) ?>
                            </small>

                            <p style="font-size:12px;margin-top:7px;">

                                <?= (int)$item['quantity'] ?>
                                ×
                                Rs.
                                <?= number_format($item['selling_price']) ?>

                            </p>

                            <p class="cart-line-total">

                                Rs.
                                <?= number_format($item['line_total']) ?>

                            </p>

                            <a
                                class="cart-remove"
                                href="new-sale.php?remove=<?= (int)$item['variant_id'] ?>"
                            >
                                Remove
                            </a>

                        </div>

                    <?php endforeach; ?>

                    <div class="cart-subtotal">

                        <strong>Cart Subtotal</strong>

                        <strong style="color:#d4b477;">
                            Rs. <?= number_format($cartTotal) ?>
                        </strong>

                    </div>

                    <!-- LIVE TOTALS -->

                    <div style="padding:15px 0;border-top:1px solid #252a32;margin-top:10px;">

                        <div class="cart-subtotal">
                            <span>Subtotal</span>

                            <strong id="liveSubtotal">
                                Rs. <?= number_format($cartTotal, 2) ?>
                            </strong>
                        </div>

                        <div class="cart-subtotal">
                            <span>Discount</span>

                            <strong id="liveDiscount">
                                Rs. 0.00
                            </strong>
                        </div>

                        <div class="cart-subtotal">
                            <span>Shipping</span>

                            <strong id="liveShipping">
                                Rs. 0.00
                            </strong>
                        </div>

                        <div class="cart-subtotal">

                            <strong>Grand Total</strong>

                            <strong
                                id="liveGrandTotal"
                                style="color:#d4b477;font-size:20px;"
                            >
                                Rs. <?= number_format($cartTotal, 2) ?>
                            </strong>

                        </div>

                    </div>

                    <!-- CLEAR CART -->

                    <form method="POST">

                        <button
                            type="submit"
                            name="clear_cart"
                            class="clear-button"
                        >
                            Clear Cart
                        </button>

                    </form>

                    <!-- CHECKOUT DETAILS -->

                    <div style="border-top:1px solid #252a32;margin-top:20px;padding-top:20px;">

                        <h3 style="margin-bottom:20px;">
                            Checkout Details
                        </h3>

                        <form method="POST">

                            <!-- CUSTOMER -->

                            <div class="pos-form-group">

                                <label>Customer</label>

                                <div style="display:flex;gap:8px;">

                                    <select
                                        name="customer_id"
                                        style="flex:1;min-width:0;"
                                    >

                                        <option value="">
                                            Guest Customer
                                        </option>

                                        <?php foreach ($customers as $customer): ?>

                                            <option
                                                value="<?= (int)$customer['customer_id'] ?>"
                                                <?= $selectedCustomerId === (int)$customer['customer_id'] ? 'selected' : '' ?>
                                            >
                                                <?= e($customer['customer_name']) ?>
                                            </option>

                                        <?php endforeach; ?>

                                    </select>

                                    <button
                                        type="button"
                                        onclick="document.getElementById('customerModal').style.display='flex'"
                                        class="clear-button"
                                        style="white-space:nowrap;background:#d4b477;color:#101216;"
                                    >
                                        + Add Customer
                                    </button>

                                </div>

                            </div>

                            <!-- EMPLOYEE -->

                            <div class="pos-form-group">

                                <label>Employee / Salesperson</label>

                                <select name="employee_id">

                                    <option value="">
                                        Not assigned
                                    </option>

                                    <?php foreach ($employees as $employee): ?>

                                        <option value="<?= (int)$employee['employee_id'] ?>">
                                            <?= e($employee['employee_name']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- ORDER TYPE -->

                            <div class="pos-form-group">

                                <label>Order Type</label>

                                <select
                                    name="order_type"
                                    id="order_type"
                                    required
                                >

                                    <option value="In-store">
                                        In-store
                                    </option>

                                    <option value="Online">
                                        Online
                                    </option>

                                </select>

                            </div>

                            <!-- SHIPPING ADDRESS -->

                            <div
                                class="pos-form-group"
                                id="shipping_address_group"
                                style="display:none;"
                            >

                                <label>Shipping Address</label>

                                <textarea
                                    name="shipping_address"
                                    id="shipping_address"
                                    placeholder="Enter customer's delivery address"
                                ></textarea>

                            </div>

                            <!-- SHIPPING FEE -->

                            <div class="pos-form-group">

                                <label>Shipping Fee (Rs.)</label>

                                <input
                                    type="number"
                                    name="shipping_fee"
                                    id="shipping_fee"
                                    min="0"
                                    step="0.01"
                                    value="0"
                                >

                            </div>

                            <!-- VOUCHER -->

                            <div class="pos-form-group">

                                <label>Voucher</label>

                                <select
                                    name="voucher_id"
                                    id="voucher_id"
                                >

                                    <option value="">
                                        No Voucher
                                    </option>

                                    <?php foreach ($vouchers as $voucher): ?>

                                        <option
                                            value="<?= (int)$voucher['voucher_id'] ?>"
                                            data-type="<?= e($voucher['discount_type']) ?>"
                                            data-value="<?= (float)$voucher['discount_value'] ?>"
                                            data-minimum="<?= (float)$voucher['minimum_order'] ?>"
                                            data-max="<?= $voucher['max_discount'] !== null ? (float)$voucher['max_discount'] : '' ?>"
                                        >

                                            <?= e($voucher['voucher_code']) ?>

                                            (<?= e($voucher['discount_type']) ?>
                                            <?= e($voucher['discount_value']) ?>)

                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <!-- PAYMENT METHOD -->

                            <div class="pos-form-group">

                                <label>Payment Method</label>

                                <select name="payment_method" required>

                                    <option value="Cash">
                                        Cash
                                    </option>

                                    <option value="Bank Transfer">
                                        Bank Transfer
                                    </option>

                                    <option value="Card">
                                        Card
                                    </option>

                                    <option value="Cash on Delivery">
                                        Cash on Delivery (COD)
                                    </option>

                                </select>

                            </div>

                            <button
                                type="submit"
                                name="checkout"
                                class="checkout-button"
                                onclick="return confirm('Confirm this sale and deduct inventory?')"
                            >

                                Complete Sale · Rs.
                                <?= number_format($cartTotal) ?>
                                before discounts

                            </button>

                        </form>

                    </div>

                <?php endif; ?>

            </section>

        </div>

        <!-- ================================= -->
        <!-- ADD CUSTOMER MODAL -->
        <!-- ================================= -->

        <div
            id="customerModal"
            style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.75);z-index:9999;align-items:center;justify-content:center;padding:20px;"
        >

            <div
                class="panel"
                style="width:100%;max-width:430px;padding:25px;"
            >

                <div class="panel-header">

                    <h3>Add New Customer</h3>

                    <button
                        type="button"
                        onclick="document.getElementById('customerModal').style.display='none'"
                        class="clear-button"
                    >
                        X
                    </button>

                </div>

                <form method="POST">

                    <div class="pos-form-group">

                        <label>Customer Name *</label>

                        <input
                            type="text"
                            name="new_customer_name"
                            placeholder="Enter full name"
                            required
                        >

                    </div>

                    <div class="pos-form-group">

                        <label>Phone Number</label>

                        <input
                            type="text"
                            name="new_customer_phone"
                            placeholder="03XXXXXXXXX"
                        >

                    </div>

                    <div class="pos-form-group">

                        <label>Email Address</label>

                        <input
                            type="email"
                            name="new_customer_email"
                            placeholder="customer@example.com"
                        >

                    </div>

                    <button
                        type="submit"
                        name="add_customer"
                        class="checkout-button"
                    >
                        Save Customer
                    </button>

                </form>

            </div>

        </div>

    </main>

</div>

<!-- CAMERA SCANNER LIBRARY -->
<script src="https://unpkg.com/html5-qrcode"></script>

<script>

// ==========================================
// SHIPPING ADDRESS
// ==========================================

const orderType = document.getElementById('order_type');
const addressGroup = document.getElementById('shipping_address_group');
const shippingAddress = document.getElementById('shipping_address');

function updateShippingFields() {

    if (!orderType || !addressGroup || !shippingAddress) {
        return;
    }

    const online = orderType.value === 'Online';

    addressGroup.style.display = online ? 'block' : 'none';

    shippingAddress.required = online;
}

if (orderType) {
    orderType.addEventListener('change', updateShippingFields);
    updateShippingFields();
}


// ==========================================
// LIVE CHECKOUT CALCULATIONS
// Only runs when cart and checkout exist.
// ==========================================

const cartSubtotal = <?= json_encode((float)$cartTotal) ?>;

const voucherSelect = document.getElementById('voucher_id');
const shippingInput = document.getElementById('shipping_fee');

const discountDisplay = document.getElementById('liveDiscount');
const shippingDisplay = document.getElementById('liveShipping');
const grandTotalDisplay = document.getElementById('liveGrandTotal');

function calculateCheckoutTotal() {

    if (
        !voucherSelect ||
        !shippingInput ||
        !discountDisplay ||
        !shippingDisplay ||
        !grandTotalDisplay
    ) {
        return;
    }

    let discount = 0;

    const shipping =
        Math.max(0, parseFloat(shippingInput.value) || 0);

    const selectedVoucher =
        voucherSelect.options[voucherSelect.selectedIndex];

    if (selectedVoucher && selectedVoucher.value !== '') {

        const type =
            (selectedVoucher.dataset.type || '').toLowerCase();

        const value =
            parseFloat(selectedVoucher.dataset.value) || 0;

        const minimum =
            parseFloat(selectedVoucher.dataset.minimum) || 0;

        const maximum = selectedVoucher.dataset.max;

        if (cartSubtotal >= minimum) {

            if (type === 'percentage' || type === 'percent') {
                discount = cartSubtotal * (value / 100);
            } else {
                discount = value;
            }

            if (maximum !== '') {
                discount = Math.min(
                    discount,
                    parseFloat(maximum)
                );
            }

            discount = Math.min(discount, cartSubtotal);
        }
    }

    const grandTotal =
        cartSubtotal - discount + shipping;

    const formatMoney = amount =>
        'Rs. ' + amount.toLocaleString('en-PK', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });

    discountDisplay.textContent = formatMoney(discount);
    shippingDisplay.textContent = formatMoney(shipping);
    grandTotalDisplay.textContent = formatMoney(grandTotal);
}

if (voucherSelect) {
    voucherSelect.addEventListener(
        'change',
        calculateCheckoutTotal
    );
}

if (shippingInput) {
    shippingInput.addEventListener(
        'input',
        calculateCheckoutTotal
    );
}

calculateCheckoutTotal();


// ==========================================
// BARCODE SCANNER ELEMENTS
// ==========================================

const startScannerButton =
    document.getElementById('startScanner');

const stopScannerButton =
    document.getElementById('stopScanner');

const barcodeReader =
    document.getElementById('barcodeReader');

const barcodeStatus =
    document.getElementById('barcodeStatus');

const usbBarcodeForm =
    document.getElementById('usbBarcodeForm');

const usbBarcodeInput =
    document.getElementById('usbBarcodeInput');

let barcodeScanner = null;
let scannerRunning = false;
let scannerBusy = false;
let lastScannedBarcode = '';


// ==========================================
// STATUS MESSAGE
// ==========================================

function setScannerStatus(message, color = '#858b98') {

    if (!barcodeStatus) return;

    barcodeStatus.textContent = message;
    barcodeStatus.style.color = color;
}


// ==========================================
// BARCODE LOOKUP
// Shared by USB and camera.
// ==========================================

async function processBarcode(barcode) {

    barcode = String(barcode || '').trim();

    if (!barcode) return;

    if (scannerBusy) return;

    scannerBusy = true;

    setScannerStatus(
        'Barcode detected: ' + barcode + '. Looking up product...',
        '#d4b477'
    );

    try {

        const formData = new FormData();

        formData.append('lookup_barcode', '1');
        formData.append('barcode', barcode);

        const response = await fetch('new-sale.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) {
            throw new Error('Server returned HTTP ' + response.status);
        }

        const result = await response.json();

        if (!result.success) {

            setScannerStatus(
                result.message,
                '#ff8888'
            );

            scannerBusy = false;

            if (usbBarcodeInput) {
                usbBarcodeInput.value = '';
                usbBarcodeInput.focus();
            }

            return;
        }

        const product = result.product;

        setScannerStatus(
            'Found: ' + product.product_name +
            ' | ' + product.color +
            ' / ' + product.size +
            ' | Rs. ' +
            Number(product.selling_price).toLocaleString('en-PK'),
            '#a5e4bf'
        );

        // Add through the existing PHP cart handler.
        // This preserves existing stock validation.

        const addForm = document.createElement('form');

        addForm.method = 'POST';
        addForm.action = 'new-sale.php';

        const fields = {
            variant_id: product.variant_id,
            quantity: 1,
            add_to_cart: 1
        };

        Object.entries(fields).forEach(([name, value]) => {

            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = value;

            addForm.appendChild(input);
        });

        document.body.appendChild(addForm);

        addForm.submit();

    } catch (error) {

        console.error('Barcode error:', error);

        setScannerStatus(
            'Barcode lookup failed. Check your connection and try again.',
            '#ff8888'
        );

        scannerBusy = false;

        if (usbBarcodeInput) {
            usbBarcodeInput.value = '';
            usbBarcodeInput.focus();
        }
    }
}


// ==========================================
// USB BARCODE SCANNER
// ==========================================

if (usbBarcodeForm && usbBarcodeInput) {

    usbBarcodeForm.addEventListener(
        'submit',
        function(event) {

            event.preventDefault();

            const barcode = usbBarcodeInput.value.trim();

            if (!barcode) return;

            processBarcode(barcode);

        }
    );
}


// ==========================================
// START CAMERA SCANNER
// ==========================================

async function startBarcodeScanner() {

    if (scannerRunning || scannerBusy) {
        return;
    }

    if (typeof Html5Qrcode === 'undefined') {

        setScannerStatus(
            'Scanner library could not load. Check your internet connection and refresh the page.',
            '#ff8888'
        );

        return;
    }

    try {

        barcodeReader.style.display = 'block';

        setScannerStatus(
            'Requesting camera access...',
            '#d4b477'
        );

        barcodeScanner = new Html5Qrcode('barcodeReader');

        const formats = [
            Html5QrcodeSupportedFormats.CODE_128,
            Html5QrcodeSupportedFormats.CODE_39,
            Html5QrcodeSupportedFormats.EAN_13,
            Html5QrcodeSupportedFormats.EAN_8,
            Html5QrcodeSupportedFormats.UPC_A,
            Html5QrcodeSupportedFormats.UPC_E
        ];

        await barcodeScanner.start(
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

                if (scannerBusy) return;

                processBarcode(decodedText);

            },
            function() {
                // Ignore unsuccessful frame reads.
            }
        );

        scannerRunning = true;

        startScannerButton.style.display = 'none';
        stopScannerButton.style.display = 'inline-block';

        setScannerStatus(
            'Camera active. Point it at a product barcode.',
            '#a5e4bf'
        );

    } catch (error) {

        console.error('Camera error:', error);

        barcodeReader.style.display = 'none';

        scannerRunning = false;

        setScannerStatus(
            'Could not start camera. Check browser camera permissions and try again. ' +
            (error.message || error),
            '#ff8888'
        );
    }
}


// ==========================================
// STOP CAMERA SCANNER
// ==========================================

async function stopBarcodeScanner() {

    if (!barcodeScanner || !scannerRunning) {
        return;
    }

    try {

        await barcodeScanner.stop();

        await barcodeScanner.clear();

    } catch (error) {

        console.error('Camera stop error:', error);

    }

    scannerRunning = false;

    barcodeReader.style.display = 'none';

    startScannerButton.style.display = 'inline-block';
    stopScannerButton.style.display = 'none';
}


// ==========================================
// CAMERA BUTTON EVENTS
// ==========================================

if (startScannerButton) {

    startScannerButton.addEventListener(
        'click',
        startBarcodeScanner
    );

}

if (stopScannerButton) {

    stopScannerButton.addEventListener(
        'click',
        stopBarcodeScanner
    );

}


// ==========================================
// CLEANUP WHEN LEAVING PAGE
// ==========================================

window.addEventListener('beforeunload', function() {

    if (barcodeScanner && scannerRunning) {
        barcodeScanner.stop().catch(function() {});
    }

});

</script>

</body>
</html>
