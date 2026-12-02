-- Dehleez POS database setup, based on the SQL file you uploaded.
-- Duplicate Payments table removed; Users table added for login/roles.

CREATE DATABASE dehleez_pos
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE dehleez_pos;


-- Application authentication: used by the PHP admin/login and POS access flow.
-- Create the first Root Admin through a PHP setup script using password_hash();
-- never store a plain-text password in this database script.
CREATE TABLE Users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    username VARCHAR(60) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('Root Admin', 'Admin', 'Cashier', 'Inventory Manager') NOT NULL DEFAULT 'Admin',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE Categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(150)
);

CREATE TABLE Products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NOT NULL,
    product_name VARCHAR(100) NOT NULL,
    description VARCHAR(255),
    brand VARCHAR(50) NOT NULL DEFAULT 'Dehleez',
    cost_price DECIMAL(10,2) NOT NULL,
    selling_price DECIMAL(10,2) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,

    FOREIGN KEY (category_id)
    REFERENCES Categories(category_id),

    CHECK (cost_price >= 0),
    CHECK (selling_price >= 0)
);


CREATE TABLE Product_Variants (
    variant_id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    sku VARCHAR(30) NOT NULL UNIQUE,
    size VARCHAR(10) NOT NULL,
    color VARCHAR(30) NOT NULL,

    FOREIGN KEY (product_id)
    REFERENCES Products(product_id),

    UNIQUE (product_id, size, color)
);


SHOW TABLES;

CREATE TABLE Inventory (
    inventory_id INT AUTO_INCREMENT PRIMARY KEY,
    variant_id INT NOT NULL UNIQUE,
    stock_quantity INT NOT NULL DEFAULT 0,
    reorder_level INT NOT NULL DEFAULT 5,
    last_updated DATETIME DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    FOREIGN KEY (variant_id)
    REFERENCES Product_Variants(variant_id),

    CHECK (stock_quantity >= 0),
    CHECK (reorder_level >= 0)
);


SHOW TABLES;


CREATE TABLE Customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_name VARCHAR(100) NOT NULL,
    phone VARCHAR(20),
    email VARCHAR(100) UNIQUE,
    registration_date DATE DEFAULT (CURRENT_DATE)
);

DESCRIBE Customers;

CREATE TABLE Employees (
    employee_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_name VARCHAR(100) NOT NULL,
    job_title VARCHAR(50),
    phone VARCHAR(20),
    hire_date DATE
);


DESCRIBE Employees;

CREATE TABLE Vouchers (
    voucher_id INT AUTO_INCREMENT PRIMARY KEY,
    voucher_code VARCHAR(30) NOT NULL UNIQUE,
    discount_type VARCHAR(20) NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL,
    minimum_order DECIMAL(10,2) DEFAULT 0,
    max_discount DECIMAL(10,2),
    start_date DATE,
    end_date DATE,
    is_active BOOLEAN DEFAULT TRUE,

    CHECK (discount_type IN ('Percentage', 'Fixed')),
    CHECK (discount_value > 0),
    CHECK (minimum_order >= 0),
    CHECK (max_discount IS NULL OR max_discount >= 0)
);


DESCRIBE Vouchers;


CREATE TABLE Sales (
    sale_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NULL,
    employee_id INT NULL,
    voucher_id INT NULL,
    order_type VARCHAR(20) NOT NULL,
    order_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    sale_date DATETIME DEFAULT CURRENT_TIMESTAMP,
    shipping_address VARCHAR(255),
    subtotal DECIMAL(10,2) NOT NULL,
    discount_amount DECIMAL(10,2) DEFAULT 0,
    shipping_fee DECIMAL(10,2) DEFAULT 0,
    total_amount DECIMAL(10,2) NOT NULL,

    FOREIGN KEY (customer_id)
        REFERENCES Customers(customer_id),

    FOREIGN KEY (employee_id)
        REFERENCES Employees(employee_id),

    FOREIGN KEY (voucher_id)
        REFERENCES Vouchers(voucher_id),

    CHECK (order_type IN ('Online', 'In-store')),
    CHECK (subtotal >= 0),
    CHECK (discount_amount >= 0),
    CHECK (shipping_fee >= 0),
    CHECK (total_amount >= 0)
);


DESCRIBE Sales;

CREATE TABLE Sale_Details (
    sale_detail_id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    variant_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,

    FOREIGN KEY (sale_id)
        REFERENCES Sales(sale_id),

    FOREIGN KEY (variant_id)
        REFERENCES Product_Variants(variant_id),

    CHECK (quantity > 0),
    CHECK (unit_price >= 0)
);


DESCRIBE Sale_Details;

CREATE TABLE Payments (
    payment_id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    payment_method VARCHAR(30) NOT NULL,
    payment_status VARCHAR(20) NOT NULL DEFAULT 'Pending',
    payment_amount DECIMAL(10,2) NOT NULL,
    payment_date DATETIME DEFAULT CURRENT_TIMESTAMP,

    FOREIGN KEY (sale_id)
        REFERENCES Sales(sale_id),

    CHECK (payment_method IN (
        'Cash',
        'Cash on Delivery',
        'Bank Transfer',
        'Card'
    )),

    CHECK (payment_status IN (
        'Pending',
        'Paid',
        'Failed',
        'Refunded'
    )),

    CHECK (payment_amount >= 0)
);

SHOW TABLES;






SHOW TABLES;


INSERT INTO Categories (category_name, description)
VALUES
('Polos', 'Casual and smart casual polo shirts'),
('Hoodies', 'Comfortable everyday hoodies'),
('Quarter-Zips', 'Premium quarter zip sweatshirts'),
('Full-Zip Jackets', 'Full zip casual jackets'),
('Button-Down Shirts', 'Casual button down shirts');


SELECT * FROM Categories;

INSERT INTO Products
(category_id, product_name, description, brand, cost_price, selling_price)
VALUES

(4, 'The Heritage Full-Zip Jacket',
 'Full zip jacket - Midnight Navy and Heather Grey',
 'Dehleez', 2500, 3799),

(3, 'The Essential Quarter-Zip',
 'Quarter zip sweatshirt - Powder Blue and Forest Green',
 'Dehleez', 2200, 3099),

(2, 'The Modern Muse Hoodie',
 'Hoodie - Vintage Mauve and Ivory',
 'Dehleez', 2300, 3299),

(5, 'The Legacy Striped Linen Shirt',
 'Striped linen shirt - Charcoal Black and Vintage Burgundy',
 'Dehleez', 2000, 2999),

(1, 'The Johnny Waffle Knit Polo',
 'Waffle knit polo - Classic Black and Mocha Brown',
 'Dehleez', 1600, 2399),

(5, 'Woven Casual Jacquard Shirt',
 'Textured casual jacquard shirt',
 'Dehleez', 1500, 2099),

(1, 'Maroon Drop Needle Polo',
 'Textured drop needle polo',
 'Dehleez', 1500, 2099),

(1, 'Peach Drop Needle Polo',
 'Textured peach drop needle polo',
 'Dehleez', 1500, 2199),

(1, 'Signature Polo Sweater',
 'Polo sweater - Black and Beige',
 'Dehleez', 1800, 2599),

(3, 'Soft Knit Zip Sweater',
 'Soft knit zip sweater - Olive Green',
 'Dehleez', 1500, 2099);


SELECT
    product_id,
    product_name,
    selling_price
FROM Products;


SELECT product_id, product_name, selling_price
FROM Products;


INSERT INTO Product_Variants
(product_id, sku, size, color)

SELECT
    c.product_id,
    CONCAT(
        'DH', c.product_id, '-',
        LEFT(REPLACE(REPLACE(UPPER(c.color), ' ', ''), '/', ''), 3),
        '-', s.size
    ) AS sku,
    s.size,
    c.color

FROM (
    SELECT 1 AS product_id, 'Heather Gray' AS color
    UNION ALL SELECT 1, 'Navy'
    UNION ALL SELECT 2, 'Forest Green'
    UNION ALL SELECT 2, 'Powder Blue'
    UNION ALL SELECT 3, 'Ivory'
    UNION ALL SELECT 3, 'Cream'
    UNION ALL SELECT 4, 'Black/Grey'
    UNION ALL SELECT 4, 'White/Maroon'
    UNION ALL SELECT 5, 'Black'
    UNION ALL SELECT 5, 'Brown'
    UNION ALL SELECT 6, 'Brown'
    UNION ALL SELECT 7, 'Maroon'
    UNION ALL SELECT 8, 'Peach'
    UNION ALL SELECT 9, 'Black'
    UNION ALL SELECT 9, 'Brown'
    UNION ALL SELECT 10, 'Grey'
    UNION ALL SELECT 10, 'Heather Grey'
) AS c

CROSS JOIN (
    SELECT 'S' AS size
    UNION ALL SELECT 'M'
    UNION ALL SELECT 'L'
    UNION ALL SELECT 'XL'
) AS s;


SELECT
    p.product_name,
    pv.color,
    pv.size,
    pv.sku
FROM Product_Variants pv
JOIN Products p
    ON pv.product_id = p.product_id
ORDER BY pv.product_id, pv.color, pv.size;


SELECT COUNT(*) AS total_variants
FROM Product_Variants;


INSERT INTO Inventory
(variant_id, stock_quantity, reorder_level)

SELECT
    variant_id,
    FLOOR(5 + RAND() * 26),
    5
FROM Product_Variants;



SELECT
    p.product_name,
    pv.color,
    pv.size,
    i.stock_quantity,
    i.reorder_level
FROM Inventory i
JOIN Product_Variants pv
    ON i.variant_id = pv.variant_id
JOIN Products p
    ON pv.product_id = p.product_id
ORDER BY p.product_id, pv.color, pv.size;

INSERT INTO Customers
(customer_name, phone, email)
VALUES
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com'),
('Demo Customer', '00000000000', 'customer.demo@example.com');

INSERT INTO Employees
(employee_name, job_title, phone, hire_date)
VALUES
('Ahmed Raza', 'Store Manager', '03101234567', '2025-01-10'),
('Usman Ali', 'Sales Associate', '03111234567', '2025-02-15'),
('Hassan Ahmed', 'Sales Associate', '03121234567', '2025-03-01'),
('Bilal Khan', 'Inventory Manager', '03131234567', '2025-04-20'),
('Saad Malik', 'Customer Support', '03141234567', '2025-05-05');


INSERT INTO Vouchers
(voucher_code, discount_type, discount_value,
 minimum_order, max_discount, start_date, end_date, is_active)
VALUES
('DEHLEEZ10', 'Percentage', 10, 2000, 500, '2026-01-01', '2027-12-31', TRUE),
('WINTER15', 'Percentage', 15, 3000, 700, '2026-01-01', '2027-12-31', TRUE),
('FLAT500', 'Fixed', 500, 2500, NULL, '2026-01-01', '2027-12-31', TRUE),
('WELCOME20', 'Percentage', 20, 4000, 1000, '2026-01-01', '2027-12-31', TRUE),
('STUDENT10', 'Percentage', 10, 1500, 300, '2026-01-01', '2027-12-31', TRUE);



INSERT INTO Sales
(customer_id, employee_id, voucher_id, order_type,
 order_status, shipping_address, subtotal,
 discount_amount, shipping_fee, total_amount)
VALUES
(1, NULL, 1, 'Online', 'Delivered',
 'Lahore, Pakistan', 4798, 480, 200, 4518),

(2, 2, NULL, 'In-store', 'Completed',
 NULL, 6198, 0, 0, 6198),

(3, NULL, 3, 'Online', 'Shipped',
 'Sheikhupura, Pakistan', 3599, 500, 200, 3299),

(4, 3, 2, 'In-store', 'Completed',
 NULL, 6998, 700, 0, 6298),

(5, NULL, NULL, 'Online', 'Pending',
 'Lahore, Pakistan', 3299, 0, 200, 3499),

(6, 4, 5, 'In-store', 'Completed',
 NULL, 4798, 300, 0, 4498),

(7, NULL, 4, 'Online', 'Delivered',
 'Islamabad, Pakistan', 7998, 1000, 200, 7198),

(8, 2, NULL, 'In-store', 'Completed',
 NULL, 2399, 0, 0, 2399),

(9, NULL, 1, 'Online', 'Processing',
 'Faisalabad, Pakistan', 6198, 500, 200, 5898),

(10, 5, NULL, 'In-store', 'Completed',
 NULL, 3099, 0, 0, 3099);

INSERT INTO Sale_Details
(sale_id, variant_id, quantity, unit_price)
VALUES
(1, 1, 1, 3799),
(1, 9, 1, 2399),

(2, 17, 1, 3099),
(2, 25, 1, 3299),

(3, 33, 1, 3299),
(3, 41, 1, 2099),

(4, 5, 1, 3799),
(4, 13, 1, 3099),

(5, 21, 1, 3299),
(5, 45, 1, 2099),

(6, 29, 1, 2399),
(6, 53, 1, 2599),

(7, 37, 1, 3299),
(7, 61, 1, 2099),

(8, 49, 1, 2399),
(8, 57, 1, 2099),

(9, 3, 1, 3799),
(9, 65, 1, 2099),

(10, 13, 1, 3099),
(10, 25, 1, 3299);



INSERT INTO Payments
(sale_id, payment_method, payment_status, payment_amount)
SELECT
    sale_id,

    CASE
        WHEN order_type = 'In-store' THEN 'Cash'
        WHEN order_status = 'Pending' THEN 'Cash on Delivery'
        WHEN sale_id IN (1, 7, 9) THEN 'Card'
        ELSE 'Bank Transfer'
    END,

    CASE
        WHEN order_status = 'Pending' THEN 'Pending'
        ELSE 'Paid'
    END,

    total_amount

FROM Sales;



SELECT 'Categories' AS table_name, COUNT(*) AS total_records FROM Categories
UNION ALL
SELECT 'Products', COUNT(*) FROM Products
UNION ALL
SELECT 'Product_Variants', COUNT(*) FROM Product_Variants
UNION ALL
SELECT 'Inventory', COUNT(*) FROM Inventory
UNION ALL
SELECT 'Customers', COUNT(*) FROM Customers
UNION ALL
SELECT 'Employees', COUNT(*) FROM Employees
UNION ALL
SELECT 'Vouchers', COUNT(*) FROM Vouchers
UNION ALL
SELECT 'Sales', COUNT(*) FROM Sales
UNION ALL
SELECT 'Sale_Details', COUNT(*) FROM Sale_Details
UNION ALL
SELECT 'Payments', COUNT(*) FROM Payments;



SELECT
    p.product_name,
    pv.color,
    pv.size,
    pv.sku,
    i.stock_quantity
FROM Products p
INNER JOIN Product_Variants pv
    ON p.product_id = pv.product_id
INNER JOIN Inventory i
    ON pv.variant_id = i.variant_id
ORDER BY p.product_name, pv.color, pv.size;


SELECT
    p.product_name,
    pv.color,
    pv.size,
    i.stock_quantity,
    i.reorder_level
FROM Products p
INNER JOIN Product_Variants pv
    ON p.product_id = pv.product_id
INNER JOIN Inventory i
    ON pv.variant_id = i.variant_id
WHERE i.stock_quantity <= i.reorder_level
ORDER BY i.stock_quantity ASC;


UPDATE Inventory
SET stock_quantity = 2
WHERE variant_id IN (1, 9, 17);


SELECT
    p.product_name,
    pv.color,
    pv.size,
    i.stock_quantity,
    i.reorder_level
FROM Products p
JOIN Product_Variants pv
    ON p.product_id = pv.product_id
JOIN Inventory i
    ON pv.variant_id = i.variant_id
WHERE i.stock_quantity <= i.reorder_level
ORDER BY i.stock_quantity ASC;




SELECT
    p.product_name,
    SUM(i.stock_quantity) AS total_stock,
    COUNT(pv.variant_id) AS total_variants
FROM Products p
INNER JOIN Product_Variants pv
    ON p.product_id = pv.product_id
INNER JOIN Inventory i
    ON pv.variant_id = i.variant_id
GROUP BY p.product_id, p.product_name
ORDER BY total_stock DESC;



SHOW CREATE TABLE Payments;


SELECT
    CONSTRAINT_NAME,
    CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'dehleez_pos'
AND TABLE_NAME = 'payments';

SHOW COLUMNS FROM Payments;



SHOW COLUMNS FROM Payments LIKE 'payment_status';


SHOW COLUMNS FROM Payments LIKE 'payment_method';


SELECT
    CONSTRAINT_NAME,
    CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'dehleez_pos';




SELECT
    CONSTRAINT_NAME,
    CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'dehleez_pos';


SELECT
    s.sale_id,
    p.product_name,
    pv.color,
    pv.size,
    sd.quantity AS quantity_sold,
    i.stock_quantity AS current_stock
FROM Sales s
JOIN Sale_Details sd ON s.sale_id = sd.sale_id
JOIN Product_Variants pv ON sd.variant_id = pv.variant_id
JOIN Products p ON pv.product_id = p.product_id
JOIN Inventory i ON pv.variant_id = i.variant_id
ORDER BY s.sale_id DESC, sd.sale_detail_id DESC
LIMIT 10;



CREATE TABLE Inventory_Transactions (
    transaction_id INT AUTO_INCREMENT PRIMARY KEY,
    variant_id INT NOT NULL,
    transaction_type VARCHAR(30) NOT NULL,
    quantity INT NOT NULL,
    stock_before INT NOT NULL,
    stock_after INT NOT NULL,
    reference_id INT NULL,
    notes VARCHAR(255) NULL,
    transaction_date DATETIME DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_inventory_transaction_variant
        FOREIGN KEY (variant_id)
        REFERENCES Product_Variants(variant_id),

    CONSTRAINT chk_transaction_quantity
        CHECK (quantity > 0),

    CONSTRAINT chk_transaction_stock_before
        CHECK (stock_before >= 0),

    CONSTRAINT chk_transaction_stock_after
        CHECK (stock_after >= 0)
);



SELECT * FROM Inventory_Transactions;


SELECT
    transaction_id,
    variant_id,
    transaction_type,
    quantity,
    stock_before,
    stock_after,
    reference_id,
    transaction_date
FROM Inventory_Transactions
ORDER BY transaction_id DESC;


SELECT
    transaction_id,
    variant_id,
    transaction_type,
    quantity,
    stock_before,
    stock_after,
    reference_id,
    notes,
    transaction_date
FROM Inventory_Transactions
ORDER BY transaction_id DESC;

ALTER TABLE Product_Variants
ADD COLUMN barcode VARCHAR(100) NULL;

UPDATE Product_Variants
SET barcode = sku
WHERE barcode IS NULL;

CREATE UNIQUE INDEX unique_variant_barcode
ON Product_Variants (barcode);





