<?php

require_once __DIR__ . '/helpers.php';

requireLogin();

$products = db()->query(
    'SELECT
        p.product_id,
        p.product_name,
        p.price,
        p.stock,
        pc.category_name
     FROM products p
     LEFT JOIN product_categories pc ON pc.category_id = p.category_id
     ORDER BY p.product_name ASC'
)->fetchAll();

$customers = db()->query(
    'SELECT
        customer_id,
        CONCAT(first_name, " ", last_name) AS customer_name
     FROM customers
     ORDER BY customer_name ASC'
)->fetchAll();

respond([
    'success' => true,
    'products' => $products,
    'customers' => $customers,
    'current_user' => getCurrentUserDetails(),
]);
