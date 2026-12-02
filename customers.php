<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

// --------------------------------------------------
// ADD NEW CUSTOMER
// --------------------------------------------------

$customerMessage = "";
$customerMessageType = "error";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_customer'])) {

    $name = trim($_POST['customer_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');

    try {

        if ($name === '') {
            throw new Exception("Customer name is required.");
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Please enter a valid email address.");
        }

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

        header("Location: customers.php?customer_added=1");
        exit;

    } catch (Throwable $error) {

        $customerMessage = $error->getMessage();
        $customerMessageType = "error";
    }
}

if (isset($_GET['customer_added'])) {
    $customerMessage = "Customer successfully registered!";
    $customerMessageType = "success";
}


// --------------------------------------------------
// EDIT EXISTING CUSTOMER
// --------------------------------------------------

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_customer'])) {

    $customerId = (int)($_POST['customer_id'] ?? 0);
    $name = trim($_POST['edit_customer_name'] ?? '');
    $phone = trim($_POST['edit_phone'] ?? '');
    $email = trim($_POST['edit_email'] ?? '');

    try {

        if ($customerId < 1 || $name === '') {
            throw new Exception("Customer ID and name are required.");
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("Please enter a valid email address.");
        }

        $stmt = $pdo->prepare("
            UPDATE Customers
            SET customer_name = ?,
                phone = ?,
                email = ?
            WHERE customer_id = ?
        ");

        $stmt->execute([
            $name,
            $phone !== '' ? $phone : null,
            $email !== '' ? $email : null,
            $customerId
        ]);

        header("Location: customers.php?customer_updated=1");
        exit;

    } catch (Throwable $error) {

        $customerMessage = $error->getMessage();
        $customerMessageType = "error";
    }
}

if (isset($_GET['customer_updated'])) {
    $customerMessage = "Customer details successfully updated!";
    $customerMessageType = "success";
}


// Search customers
$search = trim($_GET['search'] ?? '');

$sql = "
    SELECT
        c.customer_id,
        c.customer_name,
        c.phone,
        c.email,
        c.registration_date,
        COUNT(s.sale_id) AS total_orders,
        COALESCE(SUM(s.total_amount), 0) AS total_spent
    FROM Customers c
    LEFT JOIN Sales s
        ON c.customer_id = s.customer_id
    WHERE (
        c.customer_name LIKE ?
        OR c.phone LIKE ?
        OR c.email LIKE ?
    )
    GROUP BY
        c.customer_id,
        c.customer_name,
        c.phone,
        c.email,
        c.registration_date
    ORDER BY c.customer_id DESC
";

$term = "%$search%";

$stmt = $pdo->prepare($sql);
$stmt->execute([$term, $term, $term]);

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------------
// EXPORT CUSTOMERS TO CSV
// --------------------------------------------------

if (isset($_GET['export']) && $_GET['export'] === 'csv') {

    // Protect against CSV formula injection
    function csvSafe($value) {
        $value = (string)$value;

        if (preg_match('/^[=\+\-@\t\r]/', $value)) {
            return "'" . $value;
        }

        return $value;
    }

    $exportSql = "
        SELECT
            c.customer_id,
            c.customer_name,
            c.phone,
            c.email,
            c.registration_date,
            COUNT(s.sale_id) AS total_orders,
            COALESCE(SUM(s.total_amount), 0) AS total_spent
        FROM Customers c
        LEFT JOIN Sales s
            ON c.customer_id = s.customer_id
        WHERE (
            c.customer_name LIKE ?
            OR c.phone LIKE ?
            OR c.email LIKE ?
        )
        GROUP BY
            c.customer_id,
            c.customer_name,
            c.phone,
            c.email,
            c.registration_date
        ORDER BY c.customer_id DESC
    ";

    $exportStmt = $pdo->prepare($exportSql);

    $exportStmt->execute([
        $term,
        $term,
        $term
    ]);

    $exportCustomers = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    $filename = 'dehleez_customers_' . date('Y-m-d') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');

    $output = fopen('php://output', 'w');

    // Excel UTF-8 compatibility
    fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

    // CSV headings
    fputcsv($output, [
        'Customer ID',
        'Customer Name',
        'Phone',
        'Email',
        'Registration Date',
        'Total Orders',
        'Total Spent (PKR)'
    ]);

    foreach ($exportCustomers as $customer) {

        fputcsv($output, [
            (int)$customer['customer_id'],
            csvSafe($customer['customer_name']),
            csvSafe($customer['phone']),
            csvSafe($customer['email']),
            $customer['registration_date'],
            (int)$customer['total_orders'],
            (float)$customer['total_spent']
        ]);
    }

    fclose($output);
    exit;
}

$totalCustomers = (int)$pdo->query("
    SELECT COUNT(*) FROM Customers
")->fetchColumn();

$totalOrders = (int)$pdo->query("
    SELECT COUNT(*) FROM Sales
")->fetchColumn();

$totalCustomerRevenue = (float)$pdo->query("
    SELECT COALESCE(SUM(total_amount), 0)
    FROM Sales
    WHERE customer_id IS NOT NULL
")->fetchColumn();

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers | Dehleez</title>
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        .customer-stats {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 16px;
            margin-bottom: 22px;
        }

        .customer-card {
            background: #14171c;
            border: 1px solid #252a32;
            border-radius: 9px;
            padding: 20px;
        }

        .customer-card p {
            color: #858b98;
            font-size: 12px;
        }

        .customer-card h2 {
            margin-top: 12px;
            font-size: 25px;
        }

        .customer-search {
            display: flex;
            gap: 10px;
            margin-bottom: 20px;
        }

        .customer-search input {
            flex: 1;
            min-width: 150px;
            padding: 11px;
            background: #0b0d10;
            border: 1px solid #252a32;
            border-radius: 6px;
            color: #fff;
        }

        .customer-search button {
            padding: 11px 18px;
            background: #d4b477;
            color: #101216;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
        }

        .customer-name {
            font-weight: 600;
        }

        @media(max-width: 700px) {
            .customer-stats {
                grid-template-columns: 1fr;
            }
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
}

.stock-alert.error {
    background: #3a2020;
    color: #ffaaaa;
}
    </style>
</head>

<body>

<div class="dashboard">

    <?php
        $activePage = "customers";
        include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <header class="topbar">
            <div>
                <h2>Customer Management</h2>
                <p>Manage your Dehleez customers and their purchases</p>
            </div>
        </header>

        <!-- SUMMARY CARDS -->

        <div class="customer-stats">

            <div class="customer-card">
                <p>Total Customers</p>
                <h2><?= number_format($totalCustomers) ?></h2>
            </div>

            <div class="customer-card">
                <p>Total Orders</p>
                <h2><?= number_format($totalOrders) ?></h2>
            </div>

            <div class="customer-card">
                <p>Customer Sales Revenue</p>
                <h2>Rs. <?= number_format($totalCustomerRevenue, 0) ?></h2>
            </div>

        </div>




<!-- ADD CUSTOMER FORM -->

<section class="panel" style="margin-bottom:22px;">

    <div class="panel-header">
        <h3>Register New Customer</h3>
        <span>Add a customer to your database</span>
    </div>

    <?php if ($customerMessage !== ''): ?>

        <div class="stock-alert <?= e($customerMessageType) ?>">
            <?= e($customerMessage) ?>
        </div>

    <?php endif; ?>

    <form method="POST" class="stock-form">

        <div class="pos-form-group">
            <label>Customer Name</label>
            <input
                type="text"
                name="customer_name"
                placeholder="Enter customer name"
                maxlength="100"
                required
            >
        </div>

        <div class="pos-form-group">
            <label>Phone Number</label>
            <input
                type="text"
                name="phone"
                placeholder="Enter phone number"
                maxlength="20"
            >
        </div>

        <div class="pos-form-group">
            <label>Email Address</label>
            <input
                type="email"
                name="email"
                placeholder="Enter email address"
                maxlength="100"
            >
        </div>

        <button
            type="submit"
            name="add_customer"
            class="checkout-button"
            style="max-width:220px;"
        >
            + Register Customer
        </button>

    </form>

</section>


        <!-- CUSTOMER TABLE -->

        <section class="panel">

            <div class="panel-header">
                <h3>All Customers</h3>
                <span><?= count($customers) ?> records found</span>
            </div>

            <form method="GET" class="customer-search">

                <input
                    type="text"
                    name="search"
                    placeholder="Search by name, phone or email..."
                    value="<?= e($search) ?>"
                >

                <button type="submit">Search</button>

                <a href="customers.php" class="back-link">Reset</a>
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
                            <th>ID</th>
                            <th>CUSTOMER</th>
                            <th>PHONE</th>
                            <th>EMAIL</th>
                            <th>ORDERS</th>
                            <th>TOTAL SPENT</th>
                            <th>REGISTERED</th>
                            <th>ACTIONS</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (empty($customers)): ?>

                            <tr>
                                <td colspan="7" style="text-align:center;padding:30px;">
                                    No customers found.
                                </td>
                            </tr>

                        <?php else: ?>

                            <?php foreach ($customers as $customer): ?>

                               
<tr>
    <td>#<?= (int)$customer['customer_id'] ?></td>

    <td class="customer-name">
        <?= e($customer['customer_name']) ?>
    </td>

    <td><?= e($customer['phone'] ?: '—') ?></td>

    <td><?= e($customer['email'] ?: '—') ?></td>

    <td><?= (int)$customer['total_orders'] ?></td>

    <td>
        Rs. <?= number_format((float)$customer['total_spent'], 0) ?>
    </td>

    <td>
        <?= e(date('d M Y', strtotime($customer['registration_date']))) ?>
    </td>

    <td>
        <details>
            <summary style="cursor:pointer;color:#d4b477;">
                Edit
            </summary>

            <form method="POST" style="min-width:220px;padding:12px;">

                <input
                    type="hidden"
                    name="customer_id"
                    value="<?= (int)$customer['customer_id'] ?>"
                >

                <div class="pos-form-group">
                    <label>Name</label>
                    <input
                        type="text"
                        name="edit_customer_name"
                        value="<?= e($customer['customer_name']) ?>"
                        required
                    >
                </div>

                <div class="pos-form-group">
                    <label>Phone</label>
                    <input
                        type="text"
                        name="edit_phone"
                        value="<?= e($customer['phone']) ?>"
                    >
                </div>

                <div class="pos-form-group">
                    <label>Email</label>
                    <input
                        type="email"
                        name="edit_email"
                        value="<?= e($customer['email']) ?>"
                    >
                </div>

                <button
                    type="submit"
                    name="update_customer"
                    class="checkout-button"
                >
                    Save Changes
                </button>

            </form>
        </details>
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
