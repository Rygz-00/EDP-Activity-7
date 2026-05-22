<?php

session_start();

if (empty($_SESSION['user']['user_id'])) {
    http_response_code(401);
    echo 'Unauthorized access.';
    exit;
}

require_once __DIR__ . '/../config/database.php';

$connection = Database::getConnection();
$type = $_GET['type'] ?? 'sales';
$dateFrom = $_GET['date_from'] ?? '';
$dateTo = $_GET['date_to'] ?? '';

$validTypes = ['sales', 'stock_in', 'inventory_count'];
if (!in_array($type, $validTypes, true)) {
    http_response_code(422);
    echo 'Invalid report type.';
    exit;
}

foreach ([$dateFrom, $dateTo] as $dateValue) {
    if ($dateValue !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateValue)) {
        http_response_code(422);
        echo 'Invalid date format.';
        exit;
    }
}

$userStatement = $connection->prepare(
    'SELECT
        u.user_id,
        u.username,
        u.email,
        r.role_name,
        CONCAT(e.first_name, " ", e.last_name) AS full_name
     FROM users u
     INNER JOIN roles r ON r.role_id = u.role_id
     INNER JOIN employees e ON e.employee_id = u.employee_id
     WHERE u.user_id = ?
     LIMIT 1'
);
$userStatement->execute([(int) $_SESSION['user']['user_id']]);
$signedBy = $userStatement->fetch();

if (!$signedBy) {
    http_response_code(404);
    echo 'User not found.';
    exit;
}

$params = [];
$conditions = [];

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
            s.stock_in_id AS record_no,
            s.stock_in_date AS record_date,
            s.supplier_name,
            COALESCE(s.reference_no, "-") AS reference_no,
            CONCAT(e.first_name, " ", e.last_name) AS processed_by,
            SUM(i.quantity) AS metric_one,
            SUM(i.quantity * i.unit_cost) AS metric_two
        FROM stock_in_transactions s
        INNER JOIN employees e ON e.employee_id = s.employee_id
        INNER JOIN stock_in_items i ON i.stock_in_id = s.stock_in_id';
        $headers = ['Stock In #', 'Date', 'Supplier', 'Reference No.', 'Processed By', 'Total Quantity', 'Total Cost'];
        $title = 'Stock In Transaction Report';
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
            t.inventory_count_id AS record_no,
            t.count_date AS record_date,
            CONCAT(e.first_name, " ", e.last_name) AS processed_by,
            COUNT(i.inventory_count_item_id) AS metric_one,
            SUM(i.expected_stock) AS metric_two,
            SUM(i.counted_stock) AS metric_three,
            SUM(i.variance) AS metric_four
        FROM inventory_count_transactions t
        INNER JOIN employees e ON e.employee_id = t.employee_id
        INNER JOIN inventory_count_items i ON i.inventory_count_id = t.inventory_count_id';
        $headers = ['Count #', 'Date', 'Processed By', 'Products Counted', 'Expected Stock', 'Counted Stock', 'Variance'];
        $title = 'Inventory Count Report';
        break;

    case 'sales':
    default:
        if ($dateFrom !== '') {
            $conditions[] = 'o.order_date >= ?';
            $params[] = $dateFrom;
        }
        if ($dateTo !== '') {
            $conditions[] = 'o.order_date <= ?';
            $params[] = $dateTo;
        }
        $sql = 'SELECT
            o.order_id AS record_no,
            o.order_date AS record_date,
            CONCAT(c.first_name, " ", c.last_name) AS customer_name,
            CONCAT(e.first_name, " ", e.last_name) AS processed_by,
            SUM(od.quantity) AS metric_one,
            SUM(od.quantity * od.unit_price) AS metric_two
        FROM orders o
        INNER JOIN customers c ON c.customer_id = o.customer_id
        INNER JOIN employees e ON e.employee_id = o.employee_id
        INNER JOIN order_details od ON od.order_id = o.order_id';
        $headers = ['Sale #', 'Date', 'Customer', 'Processed By', 'Total Items', 'Total Amount'];
        $title = 'Sales Transaction Report';
        break;
}

if ($conditions !== []) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}

switch ($type) {
    case 'stock_in':
        $sql .= ' GROUP BY s.stock_in_id, s.stock_in_date, s.supplier_name, reference_no, processed_by
                  ORDER BY s.stock_in_date DESC, s.stock_in_id DESC';
        break;
    case 'inventory_count':
        $sql .= ' GROUP BY t.inventory_count_id, t.count_date, processed_by
                  ORDER BY t.count_date DESC, t.inventory_count_id DESC';
        break;
    case 'sales':
    default:
        $sql .= ' GROUP BY o.order_id, o.order_date, customer_name, processed_by
                  ORDER BY o.order_date DESC, o.order_id DESC';
        break;
}

$statement = $connection->prepare($sql);
$statement->execute($params);
$rows = $statement->fetchAll();

$payload = [
    'type' => $type,
    'title' => $title,
    'company_name' => 'Adventure Sales Management System',
    'date_from' => $dateFrom,
    'date_to' => $dateTo,
    'generated_at' => date('Y-m-d H:i:s'),
    'signed_by' => $signedBy['full_name'],
    'headers' => $headers,
    'rows' => $rows,
];

$projectRoot = dirname(__DIR__);
$scriptPath = $projectRoot . DIRECTORY_SEPARATOR . 'tools' . DIRECTORY_SEPARATOR . 'export_report.mjs';
$logoPath = $projectRoot . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'img' . DIRECTORY_SEPARATOR . 'company-logo.svg';
$exportDir = $projectRoot . DIRECTORY_SEPARATOR . 'exports';

$candidateNodePaths = [
    getenv('NODE_BINARY') ?: '',
    'C:\\Program Files\\nodejs\\node.exe',
    'C:\\Users\\Michael\\.cache\\codex-runtimes\\codex-primary-runtime\\dependencies\\node\\bin\\node.exe',
    'node',
];

$nodePath = null;
foreach ($candidateNodePaths as $candidatePath) {
    if ($candidatePath === '') {
        continue;
    }

    if ($candidatePath === 'node' || file_exists($candidatePath)) {
        $nodePath = $candidatePath;
        break;
    }
}

if ($nodePath === null) {
    http_response_code(500);
    echo 'No compatible Node.js runtime was found for Excel export.';
    exit;
}

if (!is_dir($exportDir)) {
    mkdir($exportDir, 0777, true);
}

$jsonPath = tempnam(sys_get_temp_dir(), 'sales_report_');
if ($jsonPath === false) {
    http_response_code(500);
    echo 'Could not prepare export payload.';
    exit;
}

$xlsxPath = $exportDir . DIRECTORY_SEPARATOR . $type . '_report_' . date('Ymd_His') . '.xlsx';
file_put_contents($jsonPath, json_encode($payload, JSON_PRETTY_PRINT));

$command = '"' . $nodePath . '" "' . $scriptPath . '" "' . $jsonPath . '" "' . $xlsxPath . '" "' . $logoPath . '"';
$descriptorSpec = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['pipe', 'w'],
];
$process = proc_open($command, $descriptorSpec, $pipes, $projectRoot);

if (!is_resource($process)) {
    @unlink($jsonPath);
    http_response_code(500);
    echo 'Could not start export process.';
    exit;
}

fclose($pipes[0]);
$stdout = stream_get_contents($pipes[1]);
$stderr = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$exitCode = proc_close($process);
@unlink($jsonPath);

if ($exitCode !== 0 || !file_exists($xlsxPath)) {
    http_response_code(500);
    echo 'Excel export failed. ' . trim($stderr !== '' ? $stderr : $stdout);
    exit;
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . basename($xlsxPath) . '"');
header('Content-Length: ' . filesize($xlsxPath));
readfile($xlsxPath);
exit;
