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
        $conditions[] = 't.count_date >= ?';
        $params[] = $dateFrom;
    }

    if ($dateTo !== '') {
        requireValidDate($dateTo, 'End date');
        $conditions[] = 't.count_date <= ?';
        $params[] = $dateTo;
    }

    $sql = 'SELECT
        t.inventory_count_id,
        t.count_date,
        CONCAT(e.first_name, " ", e.last_name) AS employee_name,
        COUNT(i.inventory_count_item_id) AS total_products,
        SUM(i.variance) AS total_variance
    FROM inventory_count_transactions t
    INNER JOIN employees e ON e.employee_id = t.employee_id
    INNER JOIN inventory_count_items i ON i.inventory_count_id = t.inventory_count_id';

    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' GROUP BY t.inventory_count_id, t.count_date, employee_name
              ORDER BY t.count_date DESC, t.inventory_count_id DESC';

    $statement = $connection->prepare($sql);
    $statement->execute($params);

    respond([
        'success' => true,
        'records' => $statement->fetchAll(),
    ]);
}

if ($method === 'POST') {
    $input = readJsonInput();
    $countDate = trim($input['count_date'] ?? '');
    $notes = trim($input['notes'] ?? '');
    $items = $input['items'] ?? [];

    if ($countDate === '' || !is_array($items) || $items === []) {
        respond([
            'success' => false,
            'message' => 'Count date and at least one counted product are required.',
        ], 422);
    }

    requireValidDate($countDate, 'Count date');

    $employeeId = (int) getCurrentUserDetails()['employee_id'];
    $connection->beginTransaction();

    try {
        $countInsert = $connection->prepare(
            'INSERT INTO inventory_count_transactions (employee_id, count_date, notes)
             VALUES (?, ?, ?)'
        );
        $countInsert->execute([$employeeId, $countDate, $notes !== '' ? $notes : null]);
        $countId = (int) $connection->lastInsertId();

        $itemInsert = $connection->prepare(
            'INSERT INTO inventory_count_items (inventory_count_id, product_id, expected_stock, counted_stock, variance)
             VALUES (?, ?, ?, ?, ?)'
        );
        $productSelect = $connection->prepare('SELECT product_id, stock FROM products WHERE product_id = ? LIMIT 1');
        $stockUpdate = $connection->prepare('UPDATE products SET stock = ? WHERE product_id = ?');

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $countedStock = (int) ($item['counted_stock'] ?? -1);

            if ($productId <= 0 || $countedStock < 0) {
                throw new RuntimeException('Each inventory count row must include a valid product and counted stock.');
            }

            $productSelect->execute([$productId]);
            $product = $productSelect->fetch();
            if (!$product) {
                throw new RuntimeException('A counted product was not found.');
            }

            $expectedStock = (int) $product['stock'];
            $variance = $countedStock - $expectedStock;

            $itemInsert->execute([$countId, $productId, $expectedStock, $countedStock, $variance]);
            $stockUpdate->execute([$countedStock, $productId]);
        }

        $connection->commit();

        respond([
            'success' => true,
            'message' => 'Inventory count saved successfully.',
            'inventory_count_id' => $countId,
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
