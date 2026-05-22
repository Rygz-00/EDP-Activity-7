<?php

require_once __DIR__ . '/helpers.php';
requireLogin();

$summary = [
    'total_customers' => (int) db()->query('SELECT COUNT(*) FROM customers')->fetchColumn(),
    'total_products' => (int) db()->query('SELECT COUNT(*) FROM products')->fetchColumn(),
    'total_revenue' => (float) db()->query('SELECT COALESCE(SUM(quantity * unit_price), 0) FROM order_details')->fetchColumn(),
];

$recentOrders = db()->query(
    'SELECT 
        o.order_id,
        CONCAT(c.first_name, " ", c.last_name) AS customer_name,
        o.order_date,
        COALESCE(SUM(od.quantity * od.unit_price), 0) AS order_total
     FROM orders o
     INNER JOIN customers c ON c.customer_id = o.customer_id
     LEFT JOIN order_details od ON od.order_id = o.order_id
     GROUP BY o.order_id, customer_name, o.order_date
     ORDER BY o.order_date DESC, o.order_id DESC
     LIMIT 5'
)->fetchAll();

$topProducts = db()->query(
    'SELECT
        p.product_name,
        COALESCE(SUM(od.quantity), 0) AS total_quantity,
        COALESCE(SUM(od.quantity * od.unit_price), 0) AS total_sales
     FROM products p
     LEFT JOIN order_details od ON od.product_id = p.product_id
     GROUP BY p.product_id, p.product_name
     ORDER BY total_quantity DESC, total_sales DESC
     LIMIT 5'
)->fetchAll();

respond([
    'success' => true,
    'summary' => $summary,
    'recent_orders' => $recentOrders,
    'top_products' => $topProducts,
]);
