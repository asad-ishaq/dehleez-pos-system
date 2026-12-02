<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

// AJAX barcode lookup for camera scanner
if ($_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "lookup_barcode") {
    header("Content-Type: application/json");

    $barcode = trim($_POST["barcode"] ?? "");

    if ($barcode === "") {
        echo json_encode(["success" => false, "message" => "No barcode received."]);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT
            pv.variant_id,
            pv.barcode,
            pv.sku,
            pv.size,
            pv.color,
            p.product_name,
            p.selling_price,
            COALESCE(i.stock_quantity, 0) AS stock_quantity
        FROM Product_Variants pv
        INNER JOIN Products p ON pv.product_id = p.product_id
        LEFT JOIN Inventory i ON pv.variant_id = i.variant_id
        WHERE pv.barcode = ? AND p.is_active = 1
        LIMIT 1
    ");

    $stmt->execute([$barcode]);
    $product = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($product) {
        echo json_encode([
            "success" => true,
            "product" => $product
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "message" => "No active product variant found for this barcode."
        ]);
    }

    exit;
}

// Search
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        pv.variant_id,
        pv.barcode,
        pv.sku,
        pv.size,
        pv.color,
        p.product_name,
        p.selling_price,
        COALESCE(i.stock_quantity, 0) AS stock_quantity
    FROM Product_Variants pv
    INNER JOIN Products p ON pv.product_id = p.product_id
    LEFT JOIN Inventory i ON pv.variant_id = i.variant_id
    WHERE p.is_active = 1
";

$params = [];

if ($search !== "") {
    $sql .= "
        AND (
            p.product_name LIKE ?
            OR pv.sku LIKE ?
            OR pv.barcode LIKE ?
            OR pv.size LIKE ?
            OR pv.color LIKE ?
        )
    ";

    $term = "%$search%";
    $params = [$term, $term, $term, $term, $term];
}

$sql .= " ORDER BY p.product_name, pv.color, pv.size";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$variants = $stmt->fetchAll(PDO::FETCH_ASSOC);

$totalVariants = (int)$pdo->query("
    SELECT COUNT(*)
    FROM Product_Variants pv
    INNER JOIN Products p ON pv.product_id = p.product_id
    WHERE p.is_active = 1
")->fetchColumn();

$totalBarcodes = (int)$pdo->query("
    SELECT COUNT(*)
    FROM Product_Variants pv
    INNER JOIN Products p ON pv.product_id = p.product_id
    WHERE p.is_active = 1
    AND pv.barcode IS NOT NULL
    AND pv.barcode <> ''
")->fetchColumn();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Barcodes | DEHLEEZ POS</title>

    <link rel="stylesheet" href="assets/css/style.css">

    <!-- Barcode generation -->
    <script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>

    <!-- Camera barcode scanning -->
    <script src="https://unpkg.com/html5-qrcode"></script>

    <style>
        .page-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            margin-bottom: 25px;
        }

        .page-heading h1 {
            font-size: 27px;
            margin-top: 7px;
        }

        .panel {
            margin-bottom: 25px;
        }

        .barcode-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-bottom: 20px;
        }

        .primary-btn,
        .secondary-btn {
            padding: 11px 17px;
            border-radius: 6px;
            border: none;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
        }

        .primary-btn {
            background: #d4b477;
            color: #101216;
        }

        .secondary-btn {
            background: #252a32;
            color: #f1f2f4;
        }

        .primary-btn:hover {
            background: #e5c994;
        }

        .secondary-btn:hover {
            background: #343a44;
        }

        .barcode-cell {
            min-width: 155px;
        }

        .barcode-cell svg {
            max-width: 145px;
            height: 43px;
        }

        .sku-text {
            color: #858b98;
            font-size: 10px;
            margin-top: 3px;
        }

        .scanner-panel {
            display: grid;
            grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
            gap: 25px;
        }

        #reader {
            width: 100%;
            max-width: 440px;
            overflow: hidden;
            border: 1px solid #252a32 !important;
            border-radius: 9px;
            background: #0b0d10;
        }

        #reader video {
            border-radius: 8px;
        }

        .scanner-controls {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
        }

        .scanner-result {
            background: #0b0d10;
            border: 1px solid #252a32;
            border-radius: 9px;
            padding: 20px;
            min-height: 180px;
        }

        .scanner-result h3 {
            margin-bottom: 15px;
        }

        .result-row {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            padding: 10px 0;
            border-bottom: 1px solid #252a32;
            font-size: 12px;
        }

        .result-row span:first-child {
            color: #858b98;
        }

        .scanner-message {
            color: #858b98;
            font-size: 12px;
            margin-top: 12px;
        }

        .scanner-success {
            color: #65c995;
        }

        .scanner-error {
            color: #f07878;
        }

        .stock-label {
            color: #65c995;
        }

        .print-note {
            color: #858b98;
            font-size: 12px;
            margin-top: 12px;
        }

        .empty-state {
            text-align: center;
            padding: 30px;
            color: #858b98;
        }

        @media(max-width: 850px) {
            .scanner-panel {
                grid-template-columns: 1fr;
            }
        }

        @media(max-width: 700px) {
            .page-heading {
                align-items: flex-start;
                flex-direction: column;
            }
        }

        /* Printing */
        @media print {
            @page {
                size: A4;
                margin: 8mm;
            }

            body {
                background: white !important;
                color: black !important;
            }

            body * {
                visibility: hidden;
            }

            #print-area,
            #print-area * {
                visibility: visible;
            }

            #print-area {
                position: absolute;
                left: 0;
                top: 0;
                width: 100%;
                display: grid;
                grid-template-columns: repeat(3, 1fr);
                gap: 4mm;
            }

            .print-label {
                width: 100%;
                height: 25mm;
                border: 1px dashed #ccc;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                overflow: hidden;
                break-inside: avoid;
                color: black !important;
                padding: 1mm;
                box-sizing: border-box;
            }

            .print-label strong {
                font-size: 8pt;
                text-align: center;
                max-width: 100%;
                overflow: hidden;
                white-space: nowrap;
            }

            .print-label svg {
                width: 90%;
                height: 13mm;
            }

            .print-label small {
                font-size: 7pt;
            }

            body.single-label-print #print-area {
                display: block;
            }

            body.single-label-print .print-label {
                width: 50mm;
                height: 25mm;
                border: none;
                break-after: avoid;
            }
        }
    </style>
</head>

<body>

<div class="dashboard">

    <?php
    $activePage = "barcodes";
    include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <div class="page-heading">
            <div>
                <p class="eyebrow">PRODUCT IDENTIFICATION</p>
                <h1>Barcode Management</h1>
            </div>
        </div>

        <section class="stats-grid">

            <div class="stat-card">
                <p>Active Variants</p>
                <h2><?= number_format($totalVariants) ?></h2>
                <small>Registered product variants</small>
            </div>

            <div class="stat-card">
                <p>Generated Barcodes</p>
                <h2><?= number_format($totalBarcodes) ?></h2>
                <small>Variants with barcode values</small>
            </div>

            <div class="stat-card">
                <p>Matching Results</p>
                <h2><?= number_format(count($variants)) ?></h2>
                <small>Current search results</small>
            </div>

        </section>

        <!-- Camera Scanner -->

        <section class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">CAMERA SCANNER</p>
                    <h3>Scan a Product Barcode</h3>
                </div>
            </div>

            <div class="scanner-panel">

                <div>
                    <div id="reader"></div>

                    <div class="scanner-controls">
                        <button type="button" class="primary-btn"
                                id="start-scanner">
                            Start Camera
                        </button>

                        <button type="button" class="secondary-btn"
                                id="stop-scanner" disabled>
                            Stop Camera
                        </button>
                    </div>

                    <p class="print-note">
                        Allow camera access when your browser requests permission.
                        Camera scanning requires HTTPS or localhost.
                    </p>

                    <p id="scanner-message" class="scanner-message">
                        Camera scanner is currently stopped.
                    </p>
                </div>

                <div class="scanner-result" id="scanner-result">

                    <h3>Scan Result</h3>

                    <p class="muted">
                        Scan a product barcode to display its information here.
                    </p>

                </div>

            </div>

        </section>

        <!-- Barcode Generator -->

        <section class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">BARCODE GENERATOR</p>
                    <h3>Product Variant Barcodes</h3>
                </div>

                <span class="muted">
                    <?= count($variants) ?> variants
                </span>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search product, SKU, colour, size or barcode..."
                    value="<?= e($search) ?>"
                >

                <button type="submit">Search</button>

                <?php if ($search !== ""): ?>
                    <a href="barcodes.php">Clear</a>
                <?php endif; ?>

            </form>

            <div class="barcode-actions">

                <button type="button" class="primary-btn"
                        onclick="printAllLabels()">
                    Print A4 Labels
                </button>

                <button type="button" class="secondary-btn"
                        onclick="printSelectedLabels()">
                    Print Selected Labels
                </button>

                <button type="button" class="secondary-btn"
                        onclick="toggleAllCheckboxes(true)">
                    Select All
                </button>

                <button type="button" class="secondary-btn"
                        onclick="toggleAllCheckboxes(false)">
                    Deselect All
                </button>

            </div>

            <p class="print-note">
                A4 layout: 3 columns of 50 × 25 mm labels.
                Select individual variants to print only those labels.
            </p>

            <div class="table-wrapper">

                <table>

                    <thead>
                        <tr>
                            <th>SELECT</th>
                            <th>PRODUCT</th>
                            <th>VARIANT</th>
                            <th>SKU</th>
                            <th>BARCODE</th>
                            <th>STOCK</th>
                            <th>PRINT</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if ($variants): ?>

                        <?php foreach ($variants as $variant): ?>

                            <tr>

                                <td>
                                    <input
                                        type="checkbox"
                                        class="barcode-checkbox"
                                        value="<?= (int)$variant["variant_id"] ?>"
                                    >
                                </td>

                                <td>
                                    <strong><?= e($variant["product_name"]) ?></strong>
                                </td>

                                <td>
                                    <?= e($variant["color"]) ?>
                                    /
                                    <?= e($variant["size"]) ?>
                                </td>

                                <td><?= e($variant["sku"]) ?></td>

                                <td class="barcode-cell">
                                    <svg
                                        class="barcode-svg"
                                        data-barcode="<?= e($variant["barcode"] ?? $variant["sku"]) ?>"
                                    ></svg>

                                    <div class="sku-text">
                                        <?= e($variant["barcode"] ?? $variant["sku"]) ?>
                                    </div>
                                </td>

                                <td>
                                    <span class="stock-label">
                                        <?= (int)$variant["stock_quantity"] ?>
                                    </span>
                                </td>

                                <td>
                                    <button
                                        type="button"
                                        class="secondary-btn"
                                        onclick="printSingleLabel(<?= (int)$variant['variant_id'] ?>)"
                                    >
                                        Print
                                    </button>
                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="7" class="empty-state">
                                No matching product variants found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer>
            DEHLEEZ POS · Barcode Management
        </footer>

    </main>

</div>

<!-- Dedicated printing area -->

<div id="print-area" style="display:none;">

    <?php foreach ($variants as $variant): ?>

        <div
            class="print-label"
            data-variant-id="<?= (int)$variant["variant_id"] ?>"
        >
            <strong><?= e($variant["product_name"]) ?></strong>

            <small>
                <?= e($variant["color"]) ?> /
                <?= e($variant["size"]) ?>
            </small>

            <svg
                class="print-barcode"
                data-barcode="<?= e($variant["barcode"] ?? $variant["sku"]) ?>"
            ></svg>

            <small><?= e($variant["sku"]) ?></small>
        </div>

    <?php endforeach; ?>

</div>

<script>
    // Generate visible Code 128 barcodes
    function generateBarcodes() {
        document.querySelectorAll(".barcode-svg, .print-barcode").forEach(svg => {
            const value = svg.dataset.barcode;

            if (!value) return;

            try {
                JsBarcode(svg, value, {
                    format: "CODE128",
                    displayValue: false,
                    height: 35,
                    margin: 2,
                    width: 1.5,
                    background: "#ffffff",
                    lineColor: "#000000"
                });
            } catch (error) {
                console.error("Barcode generation error:", error);
            }
        });
    }

    generateBarcodes();

    // Printing
    function printAllLabels() {
        document.body.classList.remove("single-label-print");

        document.querySelectorAll(".print-label").forEach(label => {
            label.style.display = "flex";
        });

        window.print();
    }

    function printSelectedLabels() {
        const selected = Array.from(
            document.querySelectorAll(".barcode-checkbox:checked")
        ).map(box => box.value);

        if (!selected.length) {
            alert("Please select at least one product variant.");
            return;
        }

        document.body.classList.remove("single-label-print");

        document.querySelectorAll(".print-label").forEach(label => {
            label.style.display = selected.includes(
                label.dataset.variantId
            ) ? "flex" : "none";
        });

        window.print();
    }

    function printSingleLabel(id) {
        document.body.classList.add("single-label-print");

        document.querySelectorAll(".print-label").forEach(label => {
            label.style.display =
                label.dataset.variantId === String(id)
                ? "flex"
                : "none";
        });

        window.print();
    }

    function toggleAllCheckboxes(checked) {
        document.querySelectorAll(".barcode-checkbox").forEach(box => {
            box.checked = checked;
        });
    }

    window.addEventListener("afterprint", () => {
        document.body.classList.remove("single-label-print");

        document.querySelectorAll(".print-label").forEach(label => {
            label.style.display = "flex";
        });
    });

    // Camera scanner
    let html5QrCode = null;
    let scannerRunning = false;
    let lastScannedCode = "";
    let lastScannedTime = 0;

    const startButton = document.getElementById("start-scanner");
    const stopButton = document.getElementById("stop-scanner");
    const scannerMessage = document.getElementById("scanner-message");
    const scannerResult = document.getElementById("scanner-result");

    async function lookupBarcode(barcode) {

        scannerResult.innerHTML = `
            <h3>Looking up product...</h3>
            <p class="muted">${escapeHtml(barcode)}</p>
        `;

        try {
            const response = await fetch("barcodes.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded"
                },
                body: new URLSearchParams({
                    action: "lookup_barcode",
                    barcode: barcode
                })
            });

            const result = await response.json();

            if (!result.success) {
                scannerResult.innerHTML = `
                    <h3>Product Not Found</h3>
                    <p class="scanner-error">${escapeHtml(result.message)}</p>
                    <p class="muted">Barcode: ${escapeHtml(barcode)}</p>
                `;
                return;
            }

            const p = result.product;

            scannerResult.innerHTML = `
                <h3 class="scanner-success">Product Found</h3>

                <div class="result-row">
                    <span>Product</span>
                    <strong>${escapeHtml(p.product_name)}</strong>
                </div>

                <div class="result-row">
                    <span>Colour</span>
                    <strong>${escapeHtml(p.color)}</strong>
                </div>

                <div class="result-row">
                    <span>Size</span>
                    <strong>${escapeHtml(p.size)}</strong>
                </div>

                <div class="result-row">
                    <span>SKU</span>
                    <strong>${escapeHtml(p.sku)}</strong>
                </div>

                <div class="result-row">
                    <span>Barcode</span>
                    <strong>${escapeHtml(p.barcode)}</strong>
                </div>

                <div class="result-row">
                    <span>Selling Price</span>
                    <strong>Rs. ${Number(p.selling_price).toLocaleString()}</strong>
                </div>

                <div class="result-row">
                    <span>Available Stock</span>
                    <strong>${Number(p.stock_quantity)}</strong>
                </div>
            `;

        } catch (error) {
            scannerResult.innerHTML = `
                <h3 class="scanner-error">Lookup Failed</h3>
                <p>Please check your connection and try again.</p>
            `;
        }
    }

    function escapeHtml(value) {
        return String(value ?? "").replace(/[&<>"']/g, char => ({
            "&": "&amp;",
            "<": "&lt;",
            ">": "&gt;",
            '"': "&quot;",
            "'": "&#039;"
        })[char]);
    }

    async function startScanner() {

        if (scannerRunning) return;

        if (typeof Html5Qrcode === "undefined") {
            scannerMessage.textContent =
                "Scanner library could not load. Check your internet connection.";
            scannerMessage.className = "scanner-message scanner-error";
            return;
        }

        html5QrCode = new Html5Qrcode("reader");

        scannerMessage.textContent = "Requesting camera access...";
        scannerMessage.className = "scanner-message";

        try {
            await html5QrCode.start(
                { facingMode: "environment" },
                {
                    fps: 10,
                    qrbox: { width: 250, height: 120 },
                    formatsToSupport: [
                        Html5QrcodeSupportedFormats.CODE_128,
                        Html5QrcodeSupportedFormats.CODE_39,
                        Html5QrcodeSupportedFormats.EAN_13,
                        Html5QrcodeSupportedFormats.EAN_8,
                        Html5QrcodeSupportedFormats.UPC_A,
                        Html5QrcodeSupportedFormats.UPC_E
                    ]
                },
                async decodedText => {

                    const now = Date.now();

                    if (
                        decodedText === lastScannedCode &&
                        now - lastScannedTime < 2500
                    ) {
                        return;
                    }

                    lastScannedCode = decodedText;
                    lastScannedTime = now;

                    scannerMessage.textContent =
                        "Barcode detected: " + decodedText;

                    scannerMessage.className =
                        "scanner-message scanner-success";

                    await lookupBarcode(decodedText);
                },
                () => {}
            );

            scannerRunning = true;
            startButton.disabled = true;
            stopButton.disabled = false;

            scannerMessage.textContent = "Camera scanner is running.";
        } catch (error) {
            scannerMessage.textContent =
                "Unable to access camera. Check browser permissions.";
            scannerMessage.className =
                "scanner-message scanner-error";
        }
    }

    async function stopScanner() {

        if (!html5QrCode || !scannerRunning) return;

        try {
            await html5QrCode.stop();
            await html5QrCode.clear();
        } catch (error) {
            console.error(error);
        }

        scannerRunning = false;
        startButton.disabled = false;
        stopButton.disabled = true;

        scannerMessage.textContent = "Camera scanner stopped.";
        scannerMessage.className = "scanner-message";
    }

    startButton.addEventListener("click", startScanner);
    stopButton.addEventListener("click", stopScanner);
</script>

</body>
</html>
