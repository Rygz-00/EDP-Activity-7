<?php

require_once __DIR__ . '/helpers.php';

requireLogin();

$type = $_GET['type'] ?? 'sales';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';
$params = [];
$conditions = [];

if ($dateFrom !== '') {
    requireValidDate($dateFrom, 'Start date');
}

if ($dateTo !== '') {
    requireValidDate($dateTo, 'End date');
}

switch ($type) {
    case 'stock_in':
        if ($dateFrom !== '') {
            $conditions[] = 's.stock_in_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = 's.stock_in_date <= ?';
            $params[] = $dateTo;
        }

        $sql = 'SELECT
            s.stock_in_id,
            s.stock_in_date,
            s.supplier_name,
            COALESCE(s.reference_no, "-") AS reference_no,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            SUM(i.quantity) AS total_quantity,
            SUM(i.quantity * i.unit_cost) AS total_cost
        FROM stock_in_transactions s
        INNER JOIN employees e ON e.employee_id = s.employee_id
        INNER JOIN stock_in_items i ON i.stock_in_id = s.stock_in_id';
        $columns = ['Stock In #', 'Date', 'Supplier', 'Reference No.', 'Processed By', 'Total Quantity', 'Total Cost'];
        break;

    case 'inventory_count':
        if ($dateFrom !== '') {
            $conditions[] = 't.count_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = 't.count_date <= ?';
            $params[] = $dateTo;
        }

        $sql = 'SELECT
            t.inventory_count_id,
            t.count_date,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            COUNT(i.inventory_count_item_id) AS total_products,
            SUM(i.expected_stock) AS total_expected,
            SUM(i.counted_stock) AS total_counted,
            SUM(i.variance) AS total_variance
        FROM inventory_count_transactions t
        INNER JOIN employees e ON e.employee_id = t.employee_id
        INNER JOIN inventory_count_items i ON i.inventory_count_id = t.inventory_count_id';
        $columns = ['Count #', 'Date', 'Processed By', 'Products Counted', 'Expected Stock', 'Counted Stock', 'Variance'];
        break;

    case 'sales':
    default:
        $type = 'sales';
        if ($dateFrom !== '') {
            $conditions[] = 'o.order_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = 'o.order_date <= ?';
            $params[] = $dateTo;
        }

        $sql = 'SELECT
            o.order_id,
            o.order_date,
            CONCAT(c.first_name, " ", c.last_name) AS customer_name,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            SUM(od.quantity) AS total_items,
            SUM(od.quantity * od.unit_price) AS total_amount
        FROM orders o
        INNER JOIN customers c ON c.customer_id = o.customer_id
        INNER JOIN employees e ON e.employee_id = o.employee_id
        INNER JOIN order_details od ON od.order_id = o.order_id';
        $columns = ['Sale #', 'Date', 'Customer', 'Processed By', 'Total Items', 'Total Amount'];
        break;
}

if ($conditions !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}

switch ($type) {
    case 'stock_in':
        $sql .= ' GROUP BY s.stock_in_id, s.stock_in_date, s.supplier_name, reference_no, employee_name
                  ORDER BY s.stock_in_date DESC, s.stock_in_id DESC';
        break;
    case 'inventory_count':
        $sql .= ' GROUP BY t.inventory_count_id, t.count_date, employee_name
                  ORDER BY t.count_date DESC, t.inventory_count_id DESC';
        break;
    case 'sales':
    default:
        $sql .= ' GROUP BY o.order_id, o.order_date, customer_name, employee_name
                  ORDER BY o.order_date DESC, o.order_id DESC';
        break;
}

$statement = db()->prepare($sql);
$statement->execute($params);

respond([
    'success' => true,
    'message' => 'Report generated successfully.',
    'type' => $type,
    'columns' => $columns,
    'data' => $statement->fetchAll(),
]);
