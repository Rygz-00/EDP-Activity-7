<?php

session_start();
header('Content-Type: application/json');

require_once __DIR__ . '/../config/database.php';

function db(): PDO
{
    return Database::getConnection();
}

function readJsonInput(): array
{
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);

    return is_array($data) ? $data : [];
}

function respond(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function requireLogin(): void
{
    if (empty($_SESSION['user'])) {
        respond([
            'success' => false,
            'message' => 'Unauthorized access.',
        ], 401);
    }
}

function getCurrentUser(): array
{
    requireLogin();

    return $_SESSION['user'];
}

function requireAdmin(): void
{
    $user = getCurrentUser();

    if (($user['role'] ?? '') !== 'admin') {
        respond([
            'success' => false,
            'message' => 'Administrator access is required.',
        ], 403);
    }
}

function normalizeAccountStatus(string $status): string
{
    return strtolower($status) === 'inactive' ? 'inactive' : 'active';
}

function mapPositionToRole(?string $position): string
{
    $normalized = strtolower(trim((string) $position));

    return match ($normalized) {
        'administrator' => 'admin',
        default => 'staff',
    };
}

function sanitizeUser(array $user): array
{
    $payload = [
        'user_id' => (int) $user['user_id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => strtolower($user['role']),
        'role_name' => $user['role_name'] ?? ucfirst(strtolower($user['role'])),
        'status' => normalizeAccountStatus($user['status']),
        'created_at' => $user['created_at'] ?? null,
    ];

    if (array_key_exists('employee_id', $user)) {
        $payload['employee_id'] = $user['employee_id'] !== null ? (int) $user['employee_id'] : null;
    }

    if (array_key_exists('employee_name', $user) || array_key_exists('position', $user)) {
        $payload['employee'] = [
            'employee_id' => $user['employee_id'] !== null ? (int) $user['employee_id'] : null,
            'name' => $user['employee_name'] ?? null,
            'position' => $user['position'] ?? null,
            'suggested_role' => $user['suggested_role'] ?? null,
        ];
    }

    return $payload;
}

function getCurrentUserDetails(): array
{
    $statement = db()->prepare(
        'SELECT
            u.user_id,
            u.username,
            u.email,
            u.status,
            u.created_at,
            r.role_code AS role,
            r.role_name,
            e.employee_id,
            CONCAT(e.first_name, " ", e.last_name) AS full_name,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            p.position_name AS position,
            sr.role_code AS suggested_role
         FROM users u
         INNER JOIN roles r ON r.role_id = u.role_id
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         LEFT JOIN roles sr ON sr.role_id = p.default_role_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $statement->execute([(int) getCurrentUser()['user_id']]);
    $user = $statement->fetch();

    if (!$user) {
        respond([
            'success' => false,
            'message' => 'Current user record was not found.',
        ], 404);
    }

    return sanitizeUser($user);
}

function requireValidDate(string $value, string $fieldName): void
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        respond([
            'success' => false,
            'message' => $fieldName . ' must use YYYY-MM-DD format.',
        ], 422);
    }
}
