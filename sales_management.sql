CREATE DATABASE IF NOT EXISTS sales_management;
USE sales_management;

DROP TABLE IF EXISTS order_details;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS inventory_count_items;
DROP TABLE IF EXISTS inventory_count_transactions;
DROP TABLE IF EXISTS stock_in_items;
DROP TABLE IF EXISTS stock_in_transactions;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS product_categories;
DROP TABLE IF EXISTS customers;
DROP TABLE IF EXISTS employees;
DROP TABLE IF EXISTS positions;
DROP TABLE IF EXISTS roles;

CREATE TABLE roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    role_code VARCHAR(20) NOT NULL UNIQUE,
    role_name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE positions (
    position_id INT AUTO_INCREMENT PRIMARY KEY,
    position_name VARCHAR(50) NOT NULL UNIQUE,
    default_role_id INT NOT NULL,
    CONSTRAINT fk_positions_default_role
        FOREIGN KEY (default_role_id) REFERENCES roles(role_id)
        ON UPDATE CASCADE
);

CREATE TABLE employees (
    employee_id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    position_id INT NOT NULL,
    hire_date DATE NULL,
    CONSTRAINT fk_employees_position
        FOREIGN KEY (position_id) REFERENCES positions(position_id)
        ON UPDATE CASCADE
);

CREATE TABLE users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL UNIQUE,
    role_id INT NOT NULL,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    recovery_answer VARCHAR(255) NOT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_users_employee
        FOREIGN KEY (employee_id) REFERENCES employees(employee_id)
        ON UPDATE CASCADE,
    CONSTRAINT fk_users_role
        FOREIGN KEY (role_id) REFERENCES roles(role_id)
        ON UPDATE CASCADE
);

CREATE TABLE customers (
    customer_id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    email VARCHAR(100) NULL UNIQUE,
    phone VARCHAR(20) NULL,
    address TEXT NULL
);

CREATE TABLE product_categories (
    category_id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE products (
    product_id INT AUTO_INCREMENT PRIMARY KEY,
    category_id INT NULL,
    product_name VARCHAR(100) NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    stock INT NOT NULL,
    CONSTRAINT fk_products_category
        FOREIGN KEY (category_id) REFERENCES product_categories(category_id)
        ON UPDATE CASCADE
);

CREATE TABLE orders (
    order_id INT AUTO_INCREMENT PRIMARY KEY,
    customer_id INT NOT NULL,
    employee_id INT NOT NULL,
    order_date DATE NOT NULL,
    CONSTRAINT fk_orders_customer
        FOREIGN KEY (customer_id) REFERENCES customers(customer_id)
        ON UPDATE CASCADE,
    CONSTRAINT fk_orders_employee
        FOREIGN KEY (employee_id) REFERENCES employees(employee_id)
        ON UPDATE CASCADE
);

CREATE TABLE order_details (
    order_detail_id INT AUTO_INCREMENT PRIMARY KEY,
    order_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10, 2) NOT NULL,
    CONSTRAINT fk_order_details_order
        FOREIGN KEY (order_id) REFERENCES orders(order_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_order_details_product
        FOREIGN KEY (product_id) REFERENCES products(product_id)
        ON UPDATE CASCADE
);

CREATE TABLE stock_in_transactions (
    stock_in_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    supplier_name VARCHAR(100) NOT NULL,
    reference_no VARCHAR(50) NULL,
    stock_in_date DATE NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_stock_in_employee
        FOREIGN KEY (employee_id) REFERENCES employees(employee_id)
        ON UPDATE CASCADE
);

CREATE TABLE stock_in_items (
    stock_in_item_id INT AUTO_INCREMENT PRIMARY KEY,
    stock_in_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_cost DECIMAL(10, 2) NOT NULL,
    CONSTRAINT fk_stock_in_items_txn
        FOREIGN KEY (stock_in_id) REFERENCES stock_in_transactions(stock_in_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_stock_in_items_product
        FOREIGN KEY (product_id) REFERENCES products(product_id)
        ON UPDATE CASCADE
);

CREATE TABLE inventory_count_transactions (
    inventory_count_id INT AUTO_INCREMENT PRIMARY KEY,
    employee_id INT NOT NULL,
    count_date DATE NOT NULL,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_inventory_count_employee
        FOREIGN KEY (employee_id) REFERENCES employees(employee_id)
        ON UPDATE CASCADE
);

CREATE TABLE inventory_count_items (
    inventory_count_item_id INT AUTO_INCREMENT PRIMARY KEY,
    inventory_count_id INT NOT NULL,
    product_id INT NOT NULL,
    expected_stock INT NOT NULL,
    counted_stock INT NOT NULL,
    variance INT NOT NULL,
    CONSTRAINT fk_inventory_count_items_txn
        FOREIGN KEY (inventory_count_id) REFERENCES inventory_count_transactions(inventory_count_id)
        ON DELETE CASCADE
        ON UPDATE CASCADE,
    CONSTRAINT fk_inventory_count_items_product
        FOREIGN KEY (product_id) REFERENCES products(product_id)
        ON UPDATE CASCADE
);

INSERT INTO roles (role_id, role_code, role_name) VALUES
(1, 'admin', 'Admin'),
(2, 'staff', 'Staff');

INSERT INTO positions (position_id, position_name, default_role_id) VALUES
(1, 'Cashier', 2),
(2, 'Manager', 2),
(3, 'Supervisor', 2),
(4, 'Technician', 2),
(5, 'Administrator', 1),
(6, 'Sales Staff', 2);

INSERT INTO employees (employee_id, first_name, last_name, position_id, hire_date) VALUES
(1, 'Squidward', 'Tentacles', 1, '2022-01-01'),
(2, 'Mr', 'Krabs', 2, '2020-05-01'),
(3, 'Lisa', 'Simpson', 3, '2021-03-15'),
(4, 'Rick', 'Sanchez', 4, '2019-07-20'),
(5, 'Princess', 'Bubblegum', 5, '2023-02-11'),
(6, 'Bugs', 'Bunny', 6, '2022-09-09'),
(7, 'Daffy', 'Duck', 6, '2023-01-01'),
(8, 'Mickey', 'Mouse', 1, '2021-12-12'),
(9, 'Donald', 'Duck', 6, '2022-04-18'),
(10, 'Goofy', 'Goof', 6, '2023-06-10');

INSERT INTO users (employee_id, role_id, username, email, password_hash, recovery_answer, status) VALUES
(5, 1, 'admin', 'admin@sales.local', SHA2('admin123', 256), SHA2('admin city', 256), 'active'),
(1, 2, 'cashier1', 'cashier1@sales.local', SHA2('cashier123', 256), SHA2('manila', 256), 'active'),
(6, 2, 'staff2', 'staff2@sales.local', SHA2('staff123', 256), SHA2('quezon', 256), 'inactive');

INSERT INTO customers (customer_id, first_name, last_name, email, phone, address) VALUES
(1, 'SpongeBob', 'SquarePants', 'spongebob@example.com', '09170000001', 'Bikini Bottom'),
(2, 'Patrick', 'Star', 'patrick@example.com', '09170000002', 'Bikini Bottom'),
(3, 'Homer', 'Simpson', 'homer@example.com', '09170000003', 'Springfield'),
(4, 'Marge', 'Simpson', 'marge@example.com', '09170000004', 'Springfield'),
(5, 'Bart', 'Simpson', 'bart@example.com', '09170000005', 'Springfield'),
(6, 'Tom', 'Cat', 'tom@example.com', '09170000006', 'Cartoon Town'),
(7, 'Jerry', 'Mouse', 'jerry@example.com', '09170000007', 'Cartoon Town'),
(8, 'Finn', 'Human', 'finn@example.com', '09170000008', 'Ooo'),
(9, 'Jake', 'Dog', 'jake@example.com', '09170000009', 'Ooo'),
(10, 'Morty', 'Smith', 'morty@example.com', '09170000010', 'Earth');

INSERT INTO product_categories (category_id, category_name) VALUES
(1, 'Food'),
(2, 'Electronics'),
(3, 'Accessories'),
(4, 'Tools');

INSERT INTO products (product_id, category_id, product_name, price, stock) VALUES
(1, 1, 'Krabby Patty', 150.00, 100),
(2, 1, 'Duff Beer', 120.00, 200),
(3, 3, 'Cartoon Gloves', 700.00, 50),
(4, 4, 'Slingshot', 500.00, 30),
(5, 2, 'Portal Gun', 50000.00, 5),
(6, 2, 'Laptop Backpack', 1200.00, 25),
(7, 2, 'Wireless Mouse', 650.00, 40),
(8, 2, 'Mechanical Keyboard', 2450.00, 18),
(9, 2, '27-inch Monitor', 8999.00, 12),
(10, 3, 'Adventure Hat', 850.00, 22);

INSERT INTO orders (order_id, customer_id, employee_id, order_date) VALUES
(1, 1, 1, '2025-01-01'),
(2, 2, 1, '2025-01-02'),
(3, 3, 6, '2025-01-03'),
(4, 4, 5, '2025-01-04'),
(5, 5, 6, '2025-01-05'),
(6, 6, 1, '2025-01-06'),
(7, 7, 1, '2025-01-07'),
(8, 8, 6, '2025-01-08'),
(9, 9, 6, '2025-01-09'),
(10, 10, 5, '2025-01-10');

INSERT INTO order_details (order_detail_id, order_id, product_id, quantity, unit_price) VALUES
(1, 1, 1, 2, 150.00),
(2, 2, 1, 1, 150.00),
(3, 2, 2, 1, 50.00),
(4, 3, 2, 3, 120.00),
(5, 4, 5, 1, 50000.00),
(6, 5, 3, 2, 1500.00),
(7, 6, 4, 2, 500.00),
(8, 7, 3, 1, 1500.00),
(9, 8, 9, 1, 8000.00),
(10, 9, 3, 2, 700.00),
(11, 10, 5, 1, 20000.00);

INSERT INTO stock_in_transactions (stock_in_id, employee_id, supplier_name, reference_no, stock_in_date, notes) VALUES
(1, 5, 'Oceanic Supplies', 'SI-1001', '2025-01-03', 'Initial January replenishment'),
(2, 6, 'Tech Warehouse', 'SI-1002', '2025-01-08', 'Restock for electronics and accessories');

INSERT INTO stock_in_items (stock_in_item_id, stock_in_id, product_id, quantity, unit_cost) VALUES
(1, 1, 1, 40, 90.00),
(2, 1, 2, 60, 75.00),
(3, 2, 3, 15, 450.00),
(4, 2, 9, 4, 7200.00);

INSERT INTO inventory_count_transactions (inventory_count_id, employee_id, count_date, notes) VALUES
(1, 5, '2025-01-11', 'Weekly physical count'),
(2, 6, '2025-01-15', 'Mid-month variance review');

INSERT INTO inventory_count_items (inventory_count_item_id, inventory_count_id, product_id, expected_stock, counted_stock, variance) VALUES
(1, 1, 1, 100, 98, -2),
(2, 1, 2, 200, 201, 1),
(3, 2, 3, 50, 48, -2),
(4, 2, 9, 12, 12, 0);
