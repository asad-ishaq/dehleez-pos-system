<?php
// Copy this file to config/database.php and update credentials for your local MySQL.
$host = "localhost";
$dbname = "dehleez_pos";
$username = "root";
$password = ""; // Set your local MySQL password here.

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    // Do not expose database credentials or detailed errors in production.
    die("Database connection failed. Check config/database.php and MySQL status.");
}
?>
