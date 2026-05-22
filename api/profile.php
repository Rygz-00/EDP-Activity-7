<?php

require_once __DIR__ . '/helpers.php';

$connection = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$currentUser = getCurrentUser();
$userId = (int) $currentUser['user_id'];

if ($method === 'GET') {
    $statement = $connection->prepare(
        'SELECT
            u.user_id,
            u.username,
            CONCAT(e.first_name, " ", e.last_name) AS full_name,
            u.email,
            r.role_code AS role,
            r.role_name AS role_name,
            u.status,
            u.created_at,
            u.employee_id,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            p.position_name AS position
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         INNER JOIN roles r ON r.role_id = u.role_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $statement->execute([$userId]);
    $user = $statement->fetch();

    if (!$user) {
        respond([
            'success' => false,
            'message' => 'Current user profile was not found.',
        ], 404);
    }

    respond([
        'success' => true,
        'user' => sanitizeUser($user),
    ]);
}

if ($method === 'PUT') {
    $input = readJsonInput();
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $recoveryAnswer = trim($input['recovery_answer'] ?? '');

    $nameQuery = $connection->prepare(
        'SELECT
            u.employee_id,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $nameQuery->execute([$userId]);
    $nameData = $nameQuery->fetch();
    $fullName = trim($nameData['employee_name'] ?? '');

    if ($fullName === '' || $email === '') {
        respond([
            'success' => false,
            'message' => 'Full name and email are required.',
        ], 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond([
            'success' => false,
            'message' => 'Enter a valid email address.',
        ], 422);
    }

    $duplicateCheck = $connection->prepare('SELECT user_id FROM users WHERE email = ? AND user_id <> ? LIMIT 1');
    $duplicateCheck->execute([$email, $userId]);
    if ($duplicateCheck->fetch()) {
        respond([
            'success' => false,
            'message' => 'That email address is already being used by another account.',
        ], 409);
    }

    $fields = ['email = ?'];
    $params = [$email];

    if ($password !== '') {
        if (strlen($password) < 6) {
            respond([
                'success' => false,
                'message' => 'Password must be at least 6 characters.',
            ], 422);
        }

        $fields[] = 'password_hash = ?';
        $params[] = hash('sha256', $password);
    }

    if ($recoveryAnswer !== '') {
        $fields[] = 'recovery_answer = ?';
        $params[] = hash('sha256', strtolower($recoveryAnswer));
    }

    $params[] = $userId;
    $update = $connection->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE user_id = ?');
    $update->execute($params);

    $fetch = $connection->prepare(
        'SELECT
            u.user_id,
            u.username,
            CONCAT(e.first_name, " ", e.last_name) AS full_name,
            u.email,
            r.role_code AS role,
            r.role_name AS role_name,
            u.status,
            u.created_at,
            u.employee_id,
            CONCAT(e.first_name, " ", e.last_name) AS employee_name,
            p.position_name AS position
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         INNER JOIN roles r ON r.role_id = u.role_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $fetch->execute([$userId]);
    $user = sanitizeUser($fetch->fetch());

    $_SESSION['user'] = [
        'user_id' => $user['user_id'],
        'username' => $user['username'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];

    respond([
        'success' => true,
        'message' => 'Your profile has been updated.',
        'user' => $user,
    ]);
}

respond([
    'success' => false,
    'message' => 'Method not allowed.',
], 405);
