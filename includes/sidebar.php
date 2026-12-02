
<?php
$currentPage = $activePage ?? 'dashboard';

$menuItems = [
    'dashboard' => [
        'label' => 'Dashboard',
        'url' => 'index.php'
    ],
    'products' => [
        'label' => 'Products',
        'url' => 'products.php'
    ],
    'barcodes' => [
    'label' => 'Barcodes',
    'url' => 'barcodes.php'
],
    'inventory' => [
        'label' => 'Inventory',
        'url' => 'inventory.php'
    ],
    'inventory-history' => [
        'label' => 'Inventory History',
        'url' => 'inventory-history.php'
    ],
    'sales' => [
        'label' => 'Sales',
        'url' => 'sales.php'
    ],
    'new-sale' => [
        'label' => 'New Sale',
        'url' => 'new-sale.php'
    ],
    'customers' => [
        'label' => 'Customers',
        'url' => 'customers.php'
    ],
    'employees' => [
        'label' => 'Employees',
        'url' => 'employees.php'
    ],
    'vouchers' => [
        'label' => 'Vouchers',
        'url' => 'vouchers.php'
    ],
    'payments' => [
        'label' => 'Payments',
        'url' => 'payments.php'
    ]
];
?>

<style>
.sidebar {
    position: fixed;
    top: 0;
    left: 0;
    height: 100vh;
    overflow-y: auto;
    z-index: 1000;

    width: 280px;
    min-width: 280px;
    background: #101216;
    border-right: 1px solid #252a32;
    display: flex;
    flex-direction: column;
    padding: 35px 28px 22px;
    box-sizing: border-box;
}

.sidebar-brand {
    margin: 0 16px 55px;
}

.sidebar-brand h1 {
    font-size: 29px;
    letter-spacing: 3px;
    font-weight: 800;
    margin: 0;
    color: #f1f2f4;
}

.sidebar-brand h1 span {
    color: #d4b477;
}

.sidebar-brand p {
    font-size: 12px;
    letter-spacing: 2px;
    color: #858b98;
    margin-top: 9px;
    font-weight: 600;
}

.sidebar-nav {
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.sidebar-nav a {
    display: block;
    text-decoration: none;
    color: #929baa;
    padding: 15px 18px;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 500;
    border-left: 4px solid transparent;
    transition: 0.2s ease;
}

.sidebar-nav a:hover {
    background: #1b1f25;
    color: #fff;
}

.sidebar-nav a.active {
    background: #20242b;
    color: #fff;
    border-left-color: #d4b477;
}

.sidebar-footer {
    margin-top: auto;
    padding: 20px 16px 0;
    border-top: 1px solid #252a32;
    color: #858b98;
    font-size: 12px;
    line-height: 1.8;
}

@media(max-width: 900px) {
    .sidebar {
        width: 220px;
        min-width: 220px;
        padding: 25px 15px;
    }

    .sidebar-brand h1 {
        font-size: 23px;
    }

    .sidebar-nav a {
        padding: 13px;
        font-size: 14px;
    }
}
</style>

<aside class="sidebar">

    <div class="sidebar-brand">
        <h1>DEHLEEZ<span>.</span></h1>
        <p>MANAGEMENT SYSTEM</p>
    </div>

    <nav class="sidebar-nav">

        <?php foreach ($menuItems as $page => $item): ?>

            <a
                href="<?= htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8') ?>"
                class="<?= $currentPage === $page ? 'active' : '' ?>"
            >
                <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>

        <?php endforeach; ?>

    </nav>

    <div class="sidebar-footer">
        DEHLEEZ POS<br>
        Version 1.0<br><br>
        <a href="logout.php" style="color:#d4b477;text-decoration:none">Sign out</a>
    </div>

</aside>
