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
        $conditions[] = 's.stock_in_date >= ?';
        $params[] = $dateFrom;
    }

    if ($dateTo !== '') {
        requireValidDate($dateTo, 'End date');
        $conditions[] = 's.stock_in_date <= ?';
        $params[] = $dateTo;
    }

    $sql = 'SELECT
        s.stock_in_id,
        s.stock_in_date,
        s.supplier_name,
        s.reference_no,
        CONCAT(e.first_name, " ", e.last_name) AS employee_name,
        SUM(i.quantity) AS total_quantity,
        SUM(i.quantity * i.unit_cost) AS total_cost
    FROM stock_in_transactions s
    INNER JOIN employees e ON e.employee_id = s.employee_id
    INNER JOIN stock_in_items i ON i.stock_in_id = s.stock_in_id';

    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' GROUP BY s.stock_in_id, s.stock_in_date, s.supplier_name, s.reference_no, employee_name
              ORDER BY s.stock_in_date DESC, s.stock_in_id DESC';

    $statement = $connection->prepare($sql);
    $statement->execute($params);

    respond([
        'success' => true,
        'records' => $statement->fetchAll(),
    ]);
}

if ($method === 'POST') {
    $input = readJsonInput();
    $supplierName = trim($input['supplier_name'] ?? '');
    $referenceNo = trim($input['reference_no'] ?? '');
    $stockInDate = trim($input['stock_in_date'] ?? '');
    $notes = trim($input['notes'] ?? '');
    $items = $input['items'] ?? [];

    if ($supplierName === '' || $stockInDate === '' || !is_array($items) || $items === []) {
        respond([
            'success' => false,
            'message' => 'Supplier, stock-in date, and at least one stock item are required.',
        ], 422);
    }

    requireValidDate($stockInDate, 'Stock-in date');

    $employeeId = (int) getCurrentUserDetails()['employee_id'];
    $connection->beginTransaction();

    try {
        $transactionInsert = $connection->prepare(
            'INSERT INTO stock_in_transactions (employee_id, supplier_name, reference_no, stock_in_date, notes)
             VALUES (?, ?, ?, ?, ?)'
        );
        $transactionInsert->execute([$employeeId, $supplierName, $referenceNo !== '' ? $referenceNo : null, $stockInDate, $notes !== '' ? $notes : null]);
        $stockInId = (int) $connection->lastInsertId();

        $itemInsert = $connection->prepare(
            'INSERT INTO stock_in_items (stock_in_id, product_id, quantity, unit_cost)
             VALUES (?, ?, ?, ?)'
        );
        $stockUpdate = $connection->prepare('UPDATE products SET stock = stock + ? WHERE product_id = ?');

        foreach ($items as $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $quantity = (int) ($item['quantity'] ?? 0);
            $unitCost = (float) ($item['unit_cost'] ?? 0);

            if ($productId <= 0 || $quantity <= 0 || $unitCost <= 0) {
                throw new RuntimeException('Each stock-in item must include a valid product, quantity, and unit cost.');
            }

            $itemInsert->execute([$stockInId, $productId, $quantity, $unitCost]);
            $stockUpdate->execute([$quantity, $productId]);
        }

        $connection->commit();

        respond([
            'success' => true,
            'message' => 'Stock-in transaction saved successfully.',
            'stock_in_id' => $stockInId,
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
