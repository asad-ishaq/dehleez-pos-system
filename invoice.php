<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    die("Invalid invoice ID.");
}

// Get sale and customer information
$stmt = $pdo->prepare("
    SELECT
        s.*,
        c.customer_name,
        c.phone,
        c.email,
        p.payment_method,
        p.payment_status,
        p.payment_amount
    FROM Sales s
    LEFT JOIN Customers c
        ON s.customer_id = c.customer_id
    LEFT JOIN Payments p
        ON s.sale_id = p.sale_id
    WHERE s.sale_id = ?
");

$stmt->execute([$id]);
$sale = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$sale) {
    die("Invoice not found.");
}

// Get purchased products
$stmt = $pdo->prepare("
    SELECT
        pr.product_name,
        pv.color,
        pv.size,
        sd.quantity,
        sd.unit_price,
        (sd.quantity * sd.unit_price) AS line_total
    FROM Sale_Details sd
    JOIN Product_Variants pv
        ON sd.variant_id = pv.variant_id
    JOIN Products pr
        ON pv.product_id = pr.product_id
    WHERE sd.sale_id = ?
");

$stmt->execute([$id]);
$items = $stmt->fetchAll(PDO::FETCH_ASSOC);

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Invoice #<?= (int)$sale['sale_id'] ?> | Dehleez</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .invoice-wrapper {
            max-width: 950px;
            margin: 0 auto;
        }

        .invoice-actions {
            display: flex;
            justify-content: flex-end;
            gap: 12px;
            margin-bottom: 20px;
        }

        .print-button,
        .back-button {
            padding: 11px 20px;
            border-radius: 6px;
            border: none;
            text-decoration: none;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
        }

        .print-button {
            background: #d4b477;
            color: #101216;
        }

        .back-button {
            background: #252a32;
            color: #f1f2f4;
        }

        .invoice-sheet {
            background: #14171c;
            border: 1px solid #252a32;
            border-radius: 10px;
            padding: 45px;
        }

        .invoice-top {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding-bottom: 30px;
            border-bottom: 1px solid #252a32;
        }

        .invoice-brand h2 {
            font-size: 30px;
            letter-spacing: 4px;
        }

        .invoice-brand span {
            color: #d4b477;
        }

        .invoice-brand p,
        .invoice-meta p,
        .invoice-info p {
            color: #858b98;
            font-size: 12px;
            margin-top: 8px;
        }

        .invoice-meta {
            text-align: right;
        }

        .invoice-meta h2 {
            font-size: 23px;
            margin-bottom: 12px;
        }

        .invoice-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            padding: 30px 0;
        }

        .invoice-info h3 {
            font-size: 13px;
            margin: 10px 0;
        }

        .invoice-info strong {
            color: #f1f2f4;
        }

        .invoice-total {
            width: 330px;
            max-width: 100%;
            margin: 25px 0 0 auto;
        }

        .invoice-total div {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #252a32;
            font-size: 13px;
        }

        .invoice-total .grand-total {
            font-size: 18px;
            font-weight: 700;
            color: #d4b477;
            border-bottom: none;
        }

        .invoice-footer {
            text-align: center;
            margin-top: 50px;
            padding-top: 20px;
            border-top: 1px solid #252a32;
            color: #858b98;
            font-size: 11px;
        }

        @media print {
            @page {
                size: A4;
                margin: 15mm;
            }

            body {
                background: white !important;
                color: #222 !important;
                font-family: Arial, sans-serif;
            }

            .sidebar,
            .topbar,
            .invoice-actions,
            footer {
                display: none !important;
            }

            .dashboard,
            .main-content {
                display: block;
                width: 100%;
                margin: 0;
                padding: 0;
            }

            .invoice-wrapper {
                max-width: none;
            }

            .invoice-sheet {
                background: white !important;
                color: #222 !important;
                border: none;
                padding: 0;
            }

            .invoice-brand h2,
            .invoice-meta h2,
            .invoice-info h3,
            .invoice-info strong,
            .invoice-total div {
                color: #222 !important;
            }

            .invoice-brand span,
            .invoice-total .grand-total {
                color: #96743a !important;
            }

            .invoice-brand p,
            .invoice-meta p,
            .invoice-info p,
            .invoice-footer {
                color: #666 !important;
            }

            th {
                color: #555 !important;
            }

            td {
                color: #222 !important;
            }

            th, td {
                border-bottom: 1px solid #ddd !important;
            }

            .invoice-total div {
                border-bottom: 1px solid #ddd !important;
            }

            .invoice-footer {
                border-top: 1px solid #ddd !important;
            }
        }

        @media (max-width: 600px) {
            .invoice-sheet {
                padding: 20px;
            }

            .invoice-top {
                flex-direction: column;
            }

            .invoice-meta {
                text-align: left;
            }

            .invoice-info {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>

<body>

<div class="dashboard">

    <main class="main-content" style="margin-left:0;width:100%">

        <div class="invoice-wrapper">

            <div class="invoice-actions">
                <a href="sales.php" class="back-button">
                    Back to Sales
                </a>

                <button class="print-button" onclick="window.print()">
                    Print Invoice
                </button>
            </div>

            <div class="invoice-sheet">

                <div class="invoice-top">

                    <div class="invoice-brand">
                        <h2>DEHLEEZ<span>.</span></h2>
                        <p>CLOTHING & APPAREL</p>
                        <p>Official Sales Invoice</p>
                    </div>

                    <div class="invoice-meta">
                        <h2>INVOICE</h2>
                        <p>
                            Invoice No:
                            <strong>#DH-<?= (int)$sale['sale_id'] ?></strong>
                        </p>
                        <p>
                            Order Date:
                            <strong>
                                <?= e(date(
                                    'd M Y',
                                    strtotime($sale['sale_date'])
                                )) ?>
                            </strong>
                        </p>
                        <p>
                            Order Status:
                            <strong><?= e($sale['order_status']) ?></strong>
                        </p>
                    </div>

                </div>

                <div class="invoice-info">

                    <div>
                        <p class="eyebrow">BILL TO</p>

                        <h3>
                            <?= e($sale['customer_name'] ?? 'Guest Customer') ?>
                        </h3>

                        <p>
                            <?= e($sale['phone'] ?? 'No phone provided') ?>
                        </p>

                        <p>
                            <?= e($sale['email'] ?? 'No email provided') ?>
                        </p>
                    </div>

                    <div>
                        <p class="eyebrow">ORDER INFORMATION</p>

                        <h3>
                            <?= e($sale['order_type']) ?> Order
                        </h3>

                        <p>
                            Shipping:
                            <?= e($sale['shipping_address'] ?? 'Store Purchase') ?>
                        </p>

                        <p>
                            Payment:
                            <?= e($sale['payment_method'] ?? 'Not recorded') ?>
                        </p>

                        <p>
                            Payment Status:
                            <?= e($sale['payment_status'] ?? 'Not recorded') ?>
                        </p>
                    </div>

                </div>

                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>PRODUCT</th>
                                <th>COLOUR</th>
                                <th>SIZE</th>
                                <th>QTY</th>
                                <th>UNIT PRICE</th>
                                <th>TOTAL</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($items as $item): ?>
                            <tr>
                                <td><?= e($item['product_name']) ?></td>
                                <td><?= e($item['color']) ?></td>
                                <td><?= e($item['size']) ?></td>
                                <td><?= (int)$item['quantity'] ?></td>
                                <td>
                                    Rs. <?= number_format(
                                        (float)$item['unit_price'], 2
                                    ) ?>
                                </td>
                                <td>
                                    Rs. <?= number_format(
                                        (float)$item['line_total'], 2
                                    ) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$items): ?>
                            <tr>
                                <td colspan="6">No items found.</td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="invoice-total">

                    <div>
                        <span>Subtotal</span>
                        <strong>
                            Rs. <?= number_format(
                                (float)$sale['subtotal'], 2
                            ) ?>
                        </strong>
                    </div>

                    <div>
                        <span>Discount</span>
                        <strong>
                            - Rs. <?= number_format(
                                (float)$sale['discount_amount'], 2
                            ) ?>
                        </strong>
                    </div>

                    <div>
                        <span>Shipping Fee</span>
                        <strong>
                            Rs. <?= number_format(
                                (float)$sale['shipping_fee'], 2
                            ) ?>
                        </strong>
                    </div>

                    <div class="grand-total">
                        <span>Grand Total</span>
                        <strong>
                            Rs. <?= number_format(
                                (float)$sale['total_amount'], 2
                            ) ?>
                        </strong>
                    </div>

                </div>

                <div class="invoice-footer">
                    <strong>Thank you for shopping with Dehleez.</strong>
                    <p>We appreciate your business.</p>
                </div>

            </div>

        </div>

    </main>

</div>

</body>
</html>
