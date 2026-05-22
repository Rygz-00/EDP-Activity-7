<?php

require_once __DIR__ . '/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    respond([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

$input = readJsonInput();
$username = trim($input['username'] ?? '');
$password = $input['password'] ?? '';

if ($username === '' || $password === '') {
    respond([
        'success' => false,
        'message' => 'Username and password are required.',
    ], 422);
}

$statement = db()->prepare(
    'SELECT
        u.user_id,
        u.username,
        CONCAT(e.first_name, " ", e.last_name) AS full_name,
        u.email,
        u.password_hash,
        r.role_code AS role,
        u.status
     FROM users u
     INNER JOIN employees e ON e.employee_id = u.employee_id
     INNER JOIN roles r ON r.role_id = u.role_id
     WHERE u.username = ?
     LIMIT 1'
);
$statement->execute([$username]);
$user = $statement->fetch();

$passwordHash = hash('sha256', $password);

if (!$user || !hash_equals($user['password_hash'], $passwordHash)) {
    respond([
        'success' => false,
        'message' => 'Invalid username or password.',
    ], 401);
}

if ($user['status'] !== 'active') {
    respond([
        'success' => false,
        'message' => 'This account is inactive.',
    ], 403);
}

$_SESSION['user'] = [
    'user_id' => $user['user_id'],
    'username' => $user['username'],
    'full_name' => $user['full_name'],
    'email' => $user['email'],
    'role' => $user['role'],
];

respond([
    'success' => true,
    'message' => 'Login successful.',
    'user' => $_SESSION['user'],
]);
