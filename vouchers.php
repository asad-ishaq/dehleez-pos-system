<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$success = "";
$error = "";
$editVoucher = null;

// Add voucher
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_voucher"])) {
    $code = strtoupper(trim($_POST["voucher_code"] ?? ""));
    $type = $_POST["discount_type"] ?? "";
    $value = (float)($_POST["discount_value"] ?? 0);
    $minimum = (float)($_POST["minimum_order"] ?? 0);
    $maxDiscount = $_POST["max_discount"] !== "" ? (float)$_POST["max_discount"] : null;
    $start = $_POST["start_date"] ?? "";
    $end = $_POST["end_date"] ?? "";
    $active = isset($_POST["is_active"]) ? 1 : 0;

    if ($code === "" || !in_array($type, ["Percentage", "Fixed"], true)
        || $value <= 0 || $minimum < 0 || !$start || !$end || $end < $start
        || ($type === "Percentage" && $value > 100)
        || ($maxDiscount !== null && $maxDiscount < 0)) {
        $error = "Please enter valid voucher details.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO Vouchers
                (voucher_code, discount_type, discount_value, minimum_order,
                 max_discount, start_date, end_date, is_active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $code, $type, $value, $minimum,
                $maxDiscount, $start, $end, $active
            ]);

            header("Location: vouchers.php?success=added");
            exit;
        } catch (PDOException $e) {
            $error = "Could not add voucher. The code may already exist.";
        }
    }
}

// Update voucher
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_voucher"])) {
    $id = (int)($_POST["voucher_id"] ?? 0);
    $code = strtoupper(trim($_POST["voucher_code"] ?? ""));
    $type = $_POST["discount_type"] ?? "";
    $value = (float)($_POST["discount_value"] ?? 0);
    $minimum = (float)($_POST["minimum_order"] ?? 0);
    $maxDiscount = $_POST["max_discount"] !== "" ? (float)$_POST["max_discount"] : null;
    $start = $_POST["start_date"] ?? "";
    $end = $_POST["end_date"] ?? "";
    $active = isset($_POST["is_active"]) ? 1 : 0;

    if ($id <= 0 || $code === "" || !in_array($type, ["Percentage", "Fixed"], true)
        || $value <= 0 || $minimum < 0 || !$start || !$end || $end < $start
        || ($type === "Percentage" && $value > 100)
        || ($maxDiscount !== null && $maxDiscount < 0)) {
        $error = "Please enter valid voucher details.";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE Vouchers
                SET voucher_code = ?,
                    discount_type = ?,
                    discount_value = ?,
                    minimum_order = ?,
                    max_discount = ?,
                    start_date = ?,
                    end_date = ?,
                    is_active = ?
                WHERE voucher_id = ?
            ");

            $stmt->execute([
                $code, $type, $value, $minimum,
                $maxDiscount, $start, $end, $active, $id
            ]);

            header("Location: vouchers.php?success=updated");
            exit;
        } catch (PDOException $e) {
            $error = "Could not update voucher. Check whether the code already exists.";
        }
    }
}

// Toggle voucher status
if (isset($_GET["toggle"])) {
    $id = (int)$_GET["toggle"];

    if ($id > 0) {
        $stmt = $pdo->prepare("
            UPDATE Vouchers
            SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
            WHERE voucher_id = ?
        ");
        $stmt->execute([$id]);
    }

    header("Location: vouchers.php?success=toggled");
    exit;
}

// Messages
if (isset($_GET["success"])) {
    $messages = [
        "added" => "Voucher created successfully.",
        "updated" => "Voucher updated successfully.",
        "toggled" => "Voucher status updated."
    ];

    $success = $messages[$_GET["success"]] ?? "";
}

// Search
$search = trim($_GET["search"] ?? "");

$sql = "SELECT * FROM Vouchers";
$params = [];

if ($search !== "") {
    $sql .= " WHERE voucher_code LIKE ? OR discount_type LIKE ?";
    $term = "%$search%";
    $params = [$term, $term];
}

$sql .= " ORDER BY voucher_id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$vouchers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Statistics
$totalVouchers = (int)$pdo->query(
    "SELECT COUNT(*) FROM Vouchers"
)->fetchColumn();

$activeVouchers = (int)$pdo->query(
    "SELECT COUNT(*) FROM Vouchers WHERE is_active = 1"
)->fetchColumn();

$expiredVouchers = (int)$pdo->query(
    "SELECT COUNT(*) FROM Vouchers WHERE end_date < CURDATE()"
)->fetchColumn();

$usedVouchers = (int)$pdo->query(
    "SELECT COUNT(DISTINCT voucher_id) FROM Sales WHERE voucher_id IS NOT NULL"
)->fetchColumn();

// Edit
if (isset($_GET["edit"])) {
    $id = (int)$_GET["edit"];

    $stmt = $pdo->prepare("SELECT * FROM Vouchers WHERE voucher_id = ?");
    $stmt->execute([$id]);
    $editVoucher = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editVoucher) {
        $error = "Voucher not found.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vouchers | DEHLEEZ POS</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .page-heading {
            display:flex;
            justify-content:space-between;
            align-items:center;
            gap:15px;
            margin-bottom:25px;
        }

        .page-heading h1 { font-size:27px; margin-top:7px; }

        .primary-btn {
            background:#d4b477;
            color:#101216;
            border:0;
            border-radius:6px;
            padding:12px 18px;
            font-weight:700;
            cursor:pointer;
            text-decoration:none;
            font-size:12px;
        }

        .form-panel {
            background:#14171c;
            border:1px solid #252a32;
            border-radius:10px;
            padding:25px;
            margin-bottom:25px;
        }

        .form-panel h3 { margin-bottom:20px; }

        .voucher-form {
            display:grid;
            grid-template-columns:repeat(2,minmax(0,1fr));
            gap:18px;
        }

        .form-group {
            display:flex;
            flex-direction:column;
            gap:8px;
        }

        .form-group label {
            color:#929baa;
            font-size:12px;
        }

        .form-group input,
        .form-group select {
            background:#0b0d10;
            color:#f1f2f4;
            border:1px solid #252a32;
            border-radius:6px;
            padding:12px;
            outline:none;
        }

        .form-group input:focus,
        .form-group select:focus { border-color:#d4b477; }

        .form-actions {
            grid-column:1/-1;
            display:flex;
            gap:12px;
            align-items:center;
        }

        .secondary-btn {
            background:#252a32;
            color:#f1f2f4;
            border:0;
            border-radius:6px;
            padding:12px 18px;
            text-decoration:none;
            cursor:pointer;
            font-size:12px;
        }

        .check-row {
            display:flex;
            align-items:center;
            gap:10px;
            color:#929baa;
            font-size:12px;
        }

        .message {
            padding:13px 16px;
            border-radius:7px;
            margin-bottom:20px;
            font-size:13px;
        }

        .success-message {
            color:#65c995;
            background:#14261e;
            border:1px solid #28513f;
        }

        .error-message {
            color:#f07878;
            background:#321d20;
            border:1px solid #633239;
        }

        .status-pill {
            display:inline-block;
            padding:6px 9px;
            border-radius:5px;
            font-size:10px;
        }

        .status-active {
            color:#65c995;
            background:#17291f;
        }

        .status-inactive {
            color:#f07878;
            background:#321d20;
        }

        .status-expired {
            color:#e5b76b;
            background:#302719;
        }

        .action-links {
            display:flex;
            gap:12px;
            white-space:nowrap;
        }

        .action-links a {
            color:#d4b477;
            text-decoration:none;
            font-weight:600;
            font-size:12px;
        }

        .action-links a:hover { color:#f1d59f; }

        @media(max-width:700px) {
            .voucher-form { grid-template-columns:1fr; }
            .page-heading { align-items:flex-start; flex-direction:column; }
        }
    </style>
</head>

<body>
<div class="dashboard">

    <?php
    $activePage = "vouchers";
    include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <div class="page-heading">
            <div>
                <p class="eyebrow">PROMOTIONS MANAGEMENT</p>
                <h1>Vouchers</h1>
            </div>
            <a href="#voucher-form" class="primary-btn">+ Create Voucher</a>
        </div>

        <?php if ($success): ?>
            <div class="message success-message"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="message error-message"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <p>Total Vouchers</p>
                <h2><?= number_format($totalVouchers) ?></h2>
                <small>All created vouchers</small>
            </div>

            <div class="stat-card">
                <p>Active Vouchers</p>
                <h2><?= number_format($activeVouchers) ?></h2>
                <small>Marked as active</small>
            </div>

            <div class="stat-card">
                <p>Expired Vouchers</p>
                <h2><?= number_format($expiredVouchers) ?></h2>
                <small>Past their end date</small>
            </div>

            <div class="stat-card">
                <p>Vouchers Used</p>
                <h2><?= number_format($usedVouchers) ?></h2>
                <small>Used in at least one sale</small>
            </div>
        </div>

        <div class="form-panel" id="voucher-form">
            <h3><?= $editVoucher ? "Edit Voucher" : "Create New Voucher" ?></h3>

            <form method="POST" class="voucher-form">

                <?php if ($editVoucher): ?>
                    <input type="hidden" name="voucher_id"
                           value="<?= (int)$editVoucher["voucher_id"] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Voucher Code *</label>
                    <input type="text" name="voucher_code"
                           placeholder="e.g. WINTER20"
                           value="<?= htmlspecialchars($editVoucher["voucher_code"] ?? "") ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Discount Type *</label>
                    <select name="discount_type" required>
                        <option value="Percentage"
                            <?= ($editVoucher["discount_type"] ?? "") === "Percentage" ? "selected" : "" ?>>
                            Percentage (%)
                        </option>
                        <option value="Fixed"
                            <?= ($editVoucher["discount_type"] ?? "") === "Fixed" ? "selected" : "" ?>>
                            Fixed Amount (PKR)
                        </option>
                    </select>
                </div>

                <div class="form-group">
                    <label>Discount Value *</label>
                    <input type="number" name="discount_value"
                           min="0.01" step="0.01"
                           value="<?= htmlspecialchars((string)($editVoucher["discount_value"] ?? "")) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Minimum Order (PKR)</label>
                    <input type="number" name="minimum_order"
                           min="0" step="0.01"
                           value="<?= htmlspecialchars((string)($editVoucher["minimum_order"] ?? "0")) ?>">
                </div>

                <div class="form-group">
                    <label>Maximum Discount (PKR, optional)</label>
                    <input type="number" name="max_discount"
                           min="0" step="0.01"
                           value="<?= htmlspecialchars((string)($editVoucher["max_discount"] ?? "")) ?>"
                           placeholder="Leave blank for no limit">
                </div>

                <div class="form-group">
                    <label>Start Date *</label>
                    <input type="date" name="start_date"
                           value="<?= htmlspecialchars($editVoucher["start_date"] ?? date("Y-m-d")) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>End Date *</label>
                    <input type="date" name="end_date"
                           value="<?= htmlspecialchars($editVoucher["end_date"] ?? date("Y-m-d", strtotime("+30 days"))) ?>"
                           required>
                </div>

                <div class="form-group">
                    <label>Voucher Status</label>
                    <label class="check-row">
                        <input type="checkbox" name="is_active" value="1"
                            <?= !isset($editVoucher) || (int)($editVoucher["is_active"] ?? 0) === 1 ? "checked" : "" ?>>
                        Active
                    </label>
                </div>

                <div class="form-actions">
                    <button type="submit" class="primary-btn"
                            name="<?= $editVoucher ? "update_voucher" : "add_voucher" ?>">
                        <?= $editVoucher ? "Update Voucher" : "Save Voucher" ?>
                    </button>

                    <?php if ($editVoucher): ?>
                        <a href="vouchers.php" class="secondary-btn">Cancel</a>
                    <?php endif; ?>
                </div>

            </form>
        </div>

        <div class="panel">
            <div class="panel-heading">
                <div>
                    <p class="eyebrow">DISCOUNT DIRECTORY</p>
                    <h3>All Vouchers</h3>
                </div>
                <span class="muted"><?= count($vouchers) ?> records</span>
            </div>

            <form method="GET" class="search-form">
                <input type="text" name="search"
                       placeholder="Search voucher code or discount type..."
                       value="<?= htmlspecialchars($search) ?>">
                <button type="submit">Search</button>

                <?php if ($search !== ""): ?>
                    <a href="vouchers.php">Clear</a>
                <?php endif; ?>
            </form>

            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>VOUCHER</th>
                            <th>DISCOUNT</th>
                            <th>MIN. ORDER</th>
                            <th>MAX. DISCOUNT</th>
                            <th>VALIDITY</th>
                            <th>STATUS</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>
                    <tbody>

                    <?php if ($vouchers): ?>
                        <?php foreach ($vouchers as $voucher): ?>
                            <?php
                            $expired = $voucher["end_date"] < date("Y-m-d");
                            $notStarted = $voucher["start_date"] > date("Y-m-d");
                            $active = (int)$voucher["is_active"] === 1;

                            if ($expired) {
                                $status = "Expired";
                                $statusClass = "status-expired";
                            } elseif ($notStarted) {
                                $status = "Scheduled";
                                $statusClass = "status-inactive";
                            } elseif ($active) {
                                $status = "Active";
                                $statusClass = "status-active";
                            } else {
                                $status = "Inactive";
                                $statusClass = "status-inactive";
                            }
                            ?>
                            <tr>
                                <td>
                                    <strong><?= htmlspecialchars($voucher["voucher_code"]) ?></strong>
                                    <div class="employee-id">#<?= (int)$voucher["voucher_id"] ?></div>
                                </td>

                                <td>
                                    <?php if ($voucher["discount_type"] === "Percentage"): ?>
                                        <?= number_format((float)$voucher["discount_value"], 2) ?>%
                                    <?php else: ?>
                                        Rs. <?= number_format((float)$voucher["discount_value"], 2) ?>
                                    <?php endif; ?>
                                </td>

                                <td>Rs. <?= number_format((float)$voucher["minimum_order"], 2) ?></td>

                                <td>
                                    <?= $voucher["max_discount"] === null
                                        ? "No limit"
                                        : "Rs. " . number_format((float)$voucher["max_discount"], 2) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($voucher["start_date"]) ?>
                                    <br>
                                    <small class="muted">to <?= htmlspecialchars($voucher["end_date"]) ?></small>
                                </td>

                                <td>
                                    <span class="status-pill <?= $statusClass ?>">
                                        <?= $status ?>
                                    </span>
                                </td>

                                <td>
                                    <div class="action-links">
                                        <a href="vouchers.php?edit=<?= (int)$voucher["voucher_id"] ?>#voucher-form">Edit</a>

                                        <a href="vouchers.php?toggle=<?= (int)$voucher["voucher_id"] ?>"
                                           onclick="return confirm('Change this voucher status?')">
                                            <?= $active ? "Deactivate" : "Activate" ?>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="empty-state">No vouchers found.</td>
                        </tr>
                    <?php endif; ?>

                    </tbody>
                </table>
            </div>
        </div>

        <footer>DEHLEEZ POS · Voucher Management</footer>

    </main>
</div>
</body>
</html>
