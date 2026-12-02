<?php
require_once __DIR__ . "/includes/auth.php";
require_once "config/database.php";

$success = "";
$error = "";
$editEmployee = null;

// Handle Add Employee
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["add_employee"])) {

    $name = trim($_POST["employee_name"] ?? "");
    $jobTitle = trim($_POST["job_title"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $hireDate = $_POST["hire_date"] ?? "";

    if ($name === "" || $jobTitle === "" || $hireDate === "") {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO Employees
                (employee_name, job_title, phone, hire_date)
                VALUES (?, ?, ?, ?)
            ");

            $stmt->execute([
                $name,
                $jobTitle,
                $phone ?: null,
                $hireDate
            ]);

            header("Location: employees.php?success=added");
            exit;

        } catch (PDOException $e) {
            $error = "Unable to add employee: " . $e->getMessage();
        }
    }
}

// Handle Edit Employee
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST["update_employee"])) {

    $id = (int)($_POST["employee_id"] ?? 0);
    $name = trim($_POST["employee_name"] ?? "");
    $jobTitle = trim($_POST["job_title"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $hireDate = $_POST["hire_date"] ?? "";

    if ($id <= 0 || $name === "" || $jobTitle === "" || $hireDate === "") {
        $error = "Please fill in all required fields.";
    } else {
        try {
            $stmt = $pdo->prepare("
                UPDATE Employees
                SET employee_name = ?,
                    job_title = ?,
                    phone = ?,
                    hire_date = ?
                WHERE employee_id = ?
            ");

            $stmt->execute([
                $name,
                $jobTitle,
                $phone ?: null,
                $hireDate,
                $id
            ]);

            header("Location: employees.php?success=updated");
            exit;

        } catch (PDOException $e) {
            $error = "Unable to update employee: " . $e->getMessage();
        }
    }
}

// Success messages
if (isset($_GET["success"])) {
    if ($_GET["success"] === "added") {
        $success = "Employee added successfully.";
    } elseif ($_GET["success"] === "updated") {
        $success = "Employee updated successfully.";
    }
}

// Search
$search = trim($_GET["search"] ?? "");

$sql = "
    SELECT
        e.employee_id,
        e.employee_name,
        e.job_title,
        e.phone,
        e.hire_date,
        COUNT(s.sale_id) AS total_sales
    FROM Employees e
    LEFT JOIN Sales s ON e.employee_id = s.employee_id
";

$params = [];

if ($search !== "") {
    $sql .= "
        WHERE e.employee_name LIKE ?
        OR e.job_title LIKE ?
        OR e.phone LIKE ?
    ";

    $term = "%$search%";
    $params = [$term, $term, $term];
}

$sql .= "
    GROUP BY
        e.employee_id,
        e.employee_name,
        e.job_title,
        e.phone,
        e.hire_date
    ORDER BY e.employee_id DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Export Employees to CSV
if (isset($_GET["export"]) && $_GET["export"] === "csv") {

    $exportSql = "
        SELECT
            e.employee_id,
            e.employee_name,
            e.job_title,
            e.phone,
            e.hire_date,
            COUNT(s.sale_id) AS total_sales
        FROM Employees e
        LEFT JOIN Sales s ON e.employee_id = s.employee_id
    ";

    $exportParams = [];

    if ($search !== "") {
        $exportSql .= "
            WHERE e.employee_name LIKE ?
            OR e.job_title LIKE ?
            OR e.phone LIKE ?
        ";

        $term = "%$search%";
        $exportParams = [$term, $term, $term];
    }

    $exportSql .= "
        GROUP BY
            e.employee_id,
            e.employee_name,
            e.job_title,
            e.phone,
            e.hire_date
        ORDER BY e.employee_id DESC
    ";

    $exportStmt = $pdo->prepare($exportSql);
    $exportStmt->execute($exportParams);
    $exportEmployees = $exportStmt->fetchAll(PDO::FETCH_ASSOC);

    header("Content-Type: text/csv; charset=UTF-8");
    header('Content-Disposition: attachment; filename="dehleez_employees.csv"');

    $output = fopen("php://output", "w");

    // UTF-8 BOM for Excel compatibility
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));

    fputcsv($output, [
        "Employee ID",
        "Employee Name",
        "Job Title",
        "Phone",
        "Hire Date",
        "Sales Handled"
    ]);

    foreach ($exportEmployees as $employee) {
        $row = [
            $employee["employee_id"],
            $employee["employee_name"],
            $employee["job_title"],
            $employee["phone"],
            $employee["hire_date"],
            $employee["total_sales"]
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

// Dashboard statistics
$totalEmployees = $pdo->query("
    SELECT COUNT(*) FROM Employees
")->fetchColumn();

$totalSales = $pdo->query("
    SELECT COUNT(*) FROM Sales WHERE employee_id IS NOT NULL
")->fetchColumn();

$averageSales = $totalEmployees > 0
    ? round($totalSales / $totalEmployees, 1)
    : 0;

// Load employee for editing
if (isset($_GET["edit"])) {
    $editId = (int)$_GET["edit"];

    $stmt = $pdo->prepare("
        SELECT * FROM Employees WHERE employee_id = ?
    ");
    $stmt->execute([$editId]);
    $editEmployee = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$editEmployee) {
        $error = "Employee not found.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employees | DEHLEEZ POS</title>
    <link rel="stylesheet" href="assets/css/style.css">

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

        .primary-btn {
            background: #d4b477;
            color: #101216;
            border: none;
            border-radius: 6px;
            padding: 12px 18px;
            font-weight: 700;
            cursor: pointer;
            text-decoration: none;
            font-size: 12px;
        }

        .primary-btn:hover {
            background: #e5c994;
        }

        .stats-grid {
            margin-bottom: 25px;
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
            font-size: 17px;
        }

        .employee-form {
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

        .form-group input {
            background: #0b0d10;
            color: #f1f2f4;
            border: 1px solid #252a32;
            border-radius: 6px;
            padding: 12px;
            outline: none;
        }

        .form-group input:focus {
            border-color: #d4b477;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
            align-items: center;
        }

        .secondary-btn {
            background: #252a32;
            color: #f1f2f4;
            border: none;
            border-radius: 6px;
            padding: 12px 18px;
            text-decoration: none;
            cursor: pointer;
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

        .employee-name {
            font-weight: 600;
            color: #f1f2f4;
        }

        .employee-id {
            color: #858b98;
            font-size: 11px;
            margin-top: 5px;
        }

        .edit-link {
            color: #d4b477;
            text-decoration: none;
            font-weight: 600;
        }

        .edit-link:hover {
            color: #f1d59f;
        }

        .empty-state {
            text-align: center;
            padding: 35px;
            color: #858b98;
        }

        @media(max-width: 700px) {
            .employee-form {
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
    $activePage = "employees";
    include "includes/sidebar.php";
    ?>

    <main class="main-content">

        <div class="page-heading">
            <div>
                <p class="eyebrow">STAFF MANAGEMENT</p>
                <h1>Employees</h1>
            </div>

            <a href="#employee-form" class="primary-btn">
                + Add Employee
            </a>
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

        <div class="stats-grid">

            <div class="stat-card">
                <p>Total Employees</p>
                <h2><?= number_format($totalEmployees) ?></h2>
                <small>Registered staff members</small>
            </div>

            <div class="stat-card">
                <p>Sales Handled</p>
                <h2><?= number_format($totalSales) ?></h2>
                <small>Sales assigned to employees</small>
            </div>

            <div class="stat-card">
                <p>Average Sales</p>
                <h2><?= number_format($averageSales, 1) ?></h2>
                <small>Sales per employee</small>
            </div>

            <div class="stat-card">
                <p>Staff Records</p>
                <h2><?= count($employees) ?></h2>
                <small>Matching search results</small>
            </div>

        </div>

        <div class="form-panel" id="employee-form">

            <h3>
                <?= $editEmployee ? "Edit Employee" : "Add New Employee" ?>
            </h3>

            <form method="POST" class="employee-form">

                <?php if ($editEmployee): ?>
                    <input type="hidden" name="employee_id"
                           value="<?= (int)$editEmployee["employee_id"] ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Employee Name *</label>
                    <input
                        type="text"
                        name="employee_name"
                        placeholder="Enter full name"
                        value="<?= htmlspecialchars($editEmployee["employee_name"] ?? "") ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Job Title *</label>
                    <input
                        type="text"
                        name="job_title"
                        placeholder="e.g. Sales Representative"
                        value="<?= htmlspecialchars($editEmployee["job_title"] ?? "") ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label>Phone Number</label>
                    <input
                        type="text"
                        name="phone"
                        placeholder="03XXXXXXXXX"
                        value="<?= htmlspecialchars($editEmployee["phone"] ?? "") ?>"
                    >
                </div>

                <div class="form-group">
                    <label>Hire Date *</label>
                    <input
                        type="date"
                        name="hire_date"
                        value="<?= htmlspecialchars($editEmployee["hire_date"] ?? date("Y-m-d")) ?>"
                        required
                    >
                </div>

                <div class="form-actions">

                    <button
                        type="submit"
                        name="<?= $editEmployee ? "update_employee" : "add_employee" ?>"
                        class="primary-btn"
                    >
                        <?= $editEmployee ? "Update Employee" : "Save Employee" ?>
                    </button>

                    <?php if ($editEmployee): ?>
                        <a href="employees.php" class="secondary-btn">
                            Cancel
                        </a>
                    <?php endif; ?>

                </div>

            </form>

        </div>

        <div class="panel">

            <div class="panel-heading">
                <div>
                    <p class="eyebrow">STAFF DIRECTORY</p>
                    <h3>All Employees</h3>
                </div>

                <span class="muted">
                    <?= count($employees) ?> records
                </span>
            </div>

            <form method="GET" class="search-form">

                <input
                    type="text"
                    name="search"
                    placeholder="Search name, job title or phone..."
                    value="<?= htmlspecialchars($search) ?>"
                >

                <button type="submit">Search</button><button type="submit">Search</button>

<button
    type="submit"
    name="export"
    value="csv"
    style="background:#193328;color:#a5e4bf;border:1px solid #285640;"
>
    Export CSV
</button>
                <?php if ($search !== ""): ?>
                    <a href="employees.php">Clear</a>
                <?php endif; ?>

            </form>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>EMPLOYEE</th>
                            <th>JOB TITLE</th>
                            <th>PHONE</th>
                            <th>HIRE DATE</th>
                            <th>SALES HANDLED</th>
                            <th>ACTION</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($employees) > 0): ?>

                        <?php foreach ($employees as $employee): ?>

                            <tr>
                                <td>
                                    <div class="employee-name">
                                        <?= htmlspecialchars($employee["employee_name"]) ?>
                                    </div>
                                    <div class="employee-id">
                                        EMP #<?= (int)$employee["employee_id"] ?>
                                    </div>
                                </td>

                                <td>
                                    <?= htmlspecialchars($employee["job_title"]) ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($employee["phone"] ?? "—") ?>
                                </td>

                                <td>
                                    <?= htmlspecialchars($employee["hire_date"]) ?>
                                </td>

                                <td>
                                    <?= number_format((int)$employee["total_sales"]) ?>
                                </td>

                                <td>
                                    <a
                                        class="edit-link"
                                        href="employees.php?edit=<?= (int)$employee["employee_id"] ?>#employee-form"
                                    >
                                        Edit
                                    </a>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="6" class="empty-state">
                                No employees found.
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

        </div>

        <footer>
            DEHLEEZ POS · Employee Management
        </footer>

    </main>

</div>

</body>
</html>
