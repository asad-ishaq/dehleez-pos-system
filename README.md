# Dehleez POS & Inventory Management System

A PHP and MySQL Point of Sale (POS) and inventory management project developed for Dehleez Clothing. The application is designed to manage products and variants, stock, customers, sales, payments, vouchers, and inventory history.

> **Project note:** This repository is based on the existing student project. It is a local-development project and has not been independently security-audited or tested on a fresh installation. Review the database script and local configuration before deploying or making the repository public.

## Features

- Product and product-variant management (size, colour, SKU/barcode fields)
- Inventory and stock history
- Customer and employee records
- Sales and sale details
- Payments, vouchers and invoice pages
- Login system with first-time Root Admin setup
- PHP session authentication for protected pages
- MySQL database accessed through PDO prepared queries in the application

## Technology

- PHP
- MySQL / MariaDB
- HTML, CSS, JavaScript
- Apache and XAMPP for local development
- PDO for PHP–MySQL connectivity

## Run locally with XAMPP

1. Install XAMPP with Apache, PHP and MySQL/MariaDB.
2. Copy the repository folder into `C:\xampp\htdocs\dehleez`.
3. Start **Apache** and **MySQL** from the XAMPP Control Panel.
4. Open phpMyAdmin at `http://localhost/phpmyadmin`.
5. Create/import the database using `database/dehleez_pos_setup.sql` (review the SQL first; it contains demonstration seed data).
6. Copy `config/database.example.php` to `config/database.php`.
7. Edit `config/database.php` with your local database name, username and password.
8. Visit `http://localhost/dehleez/setup-admin.php` and create the first Root Admin account.
9. Sign in at `http://localhost/dehleez/login.php`.
10. Open the dashboard at `http://localhost/dehleez/`.

## Database

The database setup script creates the `dehleez_pos` database and the related POS/inventory tables. The login page's first-run setup creates the `Users` table if it does not exist and stores passwords as PHP password hashes. Do not commit real user passwords or customer information.

## Application flow

`Browser → Apache (XAMPP) → PHP page/handler → PDO connection → MySQL → PHP response → Browser`

HTML forms submit values to PHP. PHP validates the submitted data and communicates with MySQL through PDO. The PHP pages return HTML for the browser to display.

## Repository contents

- PHP application pages and shared includes
- `config/database.example.php` — safe connection template
- `database/dehleez_pos_setup.sql` — database setup/demo seed script
- `docs/ERD.png` — database ERD
- `docs/Semester_Project_Report.docx` — project report

## Important before publishing

- Keep `config/database.php` untracked; it is excluded by `.gitignore`.
- Remove or anonymize any real customer, employee or business-sensitive data before publishing.
- Never commit passwords, API keys, session files, or private exports.
- Use a strong password and HTTPS if deploying outside localhost.
- This project is for educational/demo use; review access control and database validation before production use.

## Author

Dehleez POS — SQL / PHP / MySQL semester project.
