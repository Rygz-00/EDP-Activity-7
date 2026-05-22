<?php

require_once __DIR__ . '/helpers.php';

requireLogin();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$connection = db();

if ($method === 'GET') {
    $dateFrom = $_GET['date_from'] ?? '';
    $dateTo = $_GET['date_to'] ?? '';
    $conditions = [];
    $params = [];

    if ($dateFrom !== '') {
        requireValidDate($dateFrom, 'Start date');
        $conditions[] = 'o.order_date >= ?';
        $params[] = $dateFrom;
    }

    if ($dateTo !== '') {
        requireValidDate($dateTo, 'End date');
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

    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' GROUP BY o.order_id, o.order_date, customer_name, employee_name
              ORDER BY o.order_date DESC, o.order_id DESC';

    $statement = $connection->prepare($sql);
    $statement->execute($params);

    respond([
        'success' => true,
        'records' => $statement->fetchAll(),
    ]);
}

if ($method === 'POST') {
    $input = readJsonInput();
    $customerId = (int) ($input['customer_id'] ?? 0);
    $orderDate = trim($input['order_date'] ?? '');
    $items = $input['items'] ?? [];

    if ($customerId <= 0 || $orderDate === '' || !is_array($items) || $items === []) {
        respond([
            'success' => false,
            'message' => 'Customer, order date, and at least one sales item are required.',
        ], 422);
    }

    requireValidDate($orderDate, 'Order date');

    $user = getCurrentUserDetails();
    $employeeId = (int) $user['employee_id'];

    $connection->beginTransaction();

    try {
        $orderInsert = $connection->prepare(
            'INSERT INTO orders (customer_id, employee_id, order_date)
             VALUES (?, ?, ?)'
        );
        $orderInsert->execute([$customerId, $employeeId, $orderDate]);
        $orderId = (int) $connection->lastInsertId();

        $detailInsert = $connection->prepare(
            'INSERT INTO order_details (order_id, product_id, quantity, unit_price)
             VALUES (?, ?, ?, ?)'
        );
        $stockUpdate = $connection->prepare('UPDATE products SET stock = stock - ? WHERE product_id = ?');
        $productSelect = $connection->prepare('SELECT product_id, price, stock FROM products WHERE product_id = ? LIMIT 1');

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);

            if ($productId <= 0 || $quantity <= 0) {
                throw new RuntimeException('Each sales item must include a valid product and quantity.');
            }

            $productSelect->execute([$productId]);
            $product = $productSelect->fetch();
            if (!$product) {
                throw new RuntimeException('A selected product was not found.');
            }

            if ((int) $product['stock'] < $quantity) {
                throw new RuntimeException('Insufficient stock for one of the selected products.');
            }

            $unitPrice = (float) $product['price'];
            $detailInsert->execute([$orderId, $productId, $quantity, $unitPrice]);
            $stockUpdate->execute([$quantity, $productId]);
        }

        $connection->commit();

        respond([
            'success' => true,
            'message' => 'Sales transaction saved successfully.',
            'order_id' => $orderId,
        ], 201);
    } catch (Throwable $exception) {
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }

        respond([
            'success' => false,
            'message' => $exception->getMessage(),
        ], 422);
    }
}

respond([
    'success' => false,
    'message' => 'Method not allowed.',
], 405);
