<?php

require_once __DIR__ . '/helpers.php';

requireAdmin();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$connection = db();

function normalizeRole(string $role): string
{
    $role = strtolower(trim($role));

    return in_array($role, ['admin', 'staff'], true) ? $role : 'staff';
}

function getEmployee(PDO $connection, int $employeeId): ?array
{
    $statement = $connection->prepare(
        'SELECT
            e.employee_id,
            CONCAT(first_name, " ", last_name) AS employee_name,
            p.position_name AS position,
            sr.role_code AS suggested_role
         FROM employees e
         INNER JOIN positions p ON p.position_id = e.position_id
         LEFT JOIN roles sr ON sr.role_id = p.default_role_id
         WHERE e.employee_id = ?
         LIMIT 1'
    );
    $statement->execute([$employeeId]);

    return $statement->fetch() ?: null;
}

function getRoleId(PDO $connection, string $roleCode): ?int
{
    $statement = $connection->prepare('SELECT role_id FROM roles WHERE role_code = ? LIMIT 1');
    $statement->execute([$roleCode]);
    $roleId = $statement->fetchColumn();

    return $roleId !== false ? (int) $roleId : null;
}

if ($method === 'GET') {
    $search = trim($_GET['search'] ?? '');
    $status = trim($_GET['status'] ?? '');

    $conditions = [];
    $params = [];

    if ($search !== '') {
        $conditions[] = '(u.username LIKE ? OR CONCAT(e.first_name, " ", e.last_name) LIKE ? OR u.email LIKE ? OR r.role_name LIKE ? OR CONCAT(e.first_name, " ", e.last_name) LIKE ? OR p.position_name LIKE ?)';
        $keyword = '%' . $search . '%';
        array_push($params, $keyword, $keyword, $keyword, $keyword, $keyword, $keyword);
    }

    if ($status === 'active' || $status === 'inactive') {
        $conditions[] = 'status = ?';
        $params[] = $status;
    }

    $sql = 'SELECT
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
        p.position_name AS position,
        sr.role_code AS suggested_role
    FROM users u
    INNER JOIN employees e ON e.employee_id = u.employee_id
    INNER JOIN positions p ON p.position_id = e.position_id
    INNER JOIN roles r ON r.role_id = u.role_id
    LEFT JOIN roles sr ON sr.role_id = p.default_role_id';
    if ($conditions !== []) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY created_at DESC, user_id DESC';

    $statement = $connection->prepare($sql);
    $statement->execute($params);
    $users = array_map('sanitizeUser', $statement->fetchAll());

    respond([
        'success' => true,
        'users' => $users,
    ]);
}

$input = readJsonInput();

if ($method === 'POST') {
    $username = trim($input['username'] ?? '');
    $email = trim($input['email'] ?? '');
    $firstName = trim($input['first_name'] ?? '');
    $lastName = trim($input['last_name'] ?? '');
    $positionId = (int) ($input['position_id'] ?? 0);
    $hireDate = trim($input['hire_date'] ?? '');
    $status = normalizeAccountStatus($input['status'] ?? 'active');
    $password = $input['password'] ?? '';
    $recoveryAnswer = trim($input['recovery_answer'] ?? '');

    if ($username === '' || $firstName === '' || $lastName === '' || $positionId <= 0 || $email === '' || strlen($password) < 6 || $recoveryAnswer === '') {
        respond([
            'success' => false,
            'message' => 'Employee name, position, username, email, password, and recovery answer are required. Password must be at least 6 characters.',
        ], 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond([
            'success' => false,
            'message' => 'Enter a valid email address.',
        ], 422);
    }

    if ($hireDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hireDate)) {
        respond([
            'success' => false,
            'message' => 'Hire date must use YYYY-MM-DD format.',
        ], 422);
    }

    $positionStatement = $connection->prepare(
        'SELECT p.position_id, p.position_name, r.role_code AS suggested_role
         FROM positions p
         INNER JOIN roles r ON r.role_id = p.default_role_id
         WHERE p.position_id = ?
         LIMIT 1'
    );
    $positionStatement->execute([$positionId]);
    $position = $positionStatement->fetch();
    if (!$position) {
        respond([
            'success' => false,
            'message' => 'Selected position was not found.',
        ], 404);
    }

    $role = normalizeRole($input['role'] ?? $position['suggested_role']);
    $roleId = getRoleId($connection, $role);
    if ($roleId === null) {
        respond([
            'success' => false,
            'message' => 'Selected role was not found.',
        ], 422);
    }

    $duplicateCheck = $connection->prepare('SELECT user_id FROM users WHERE username = ? OR email = ? LIMIT 1');
    $duplicateCheck->execute([$username, $email]);
    if ($duplicateCheck->fetch()) {
        respond([
            'success' => false,
            'message' => 'Username or email already has an account.',
        ], 409);
    }

    $employeeInsert = $connection->prepare(
        'INSERT INTO employees (first_name, last_name, position_id, hire_date)
         VALUES (?, ?, ?, ?)'
    );
    $employeeInsert->execute([
        $firstName,
        $lastName,
        $positionId,
        $hireDate !== '' ? $hireDate : null,
    ]);
    $employeeId = (int) $connection->lastInsertId();

    $userInsert = $connection->prepare(
        'INSERT INTO users (employee_id, role_id, username, email, password_hash, recovery_answer, status)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $userInsert->execute([
        $employeeId,
        $roleId,
        $username,
        $email,
        hash('sha256', $password),
        hash('sha256', strtolower($recoveryAnswer)),
        $status,
    ]);

    $userId = (int) $connection->lastInsertId();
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
            p.position_name AS position,
            sr.role_code AS suggested_role
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         INNER JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN roles sr ON sr.role_id = p.default_role_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $fetch->execute([$userId]);

    respond([
        'success' => true,
        'message' => 'Account created successfully.',
        'user' => sanitizeUser($fetch->fetch()),
    ], 201);
}

if ($method === 'PUT') {
    $userId = (int) ($input['user_id'] ?? 0);
    $username = trim($input['username'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = $input['password'] ?? '';
    $recoveryAnswer = trim($input['recovery_answer'] ?? '');

    if ($userId <= 0 || $username === '' || $email === '') {
        respond([
            'success' => false,
            'message' => 'User ID, username, and email are required.',
        ], 422);
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        respond([
            'success' => false,
            'message' => 'Enter a valid email address.',
        ], 422);
    }

    $existingAccount = $connection->prepare(
        'SELECT
            u.employee_id,
            p.position_name AS position
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $existingAccount->execute([$userId]);
    $accountData = $existingAccount->fetch();
    if (!$accountData) {
        respond([
            'success' => false,
            'message' => 'User account not found.',
        ], 404);
    }

    $employeeId = (int) $accountData['employee_id'];
    $role = normalizeRole($input['role'] ?? mapPositionToRole($accountData['position']));
    $roleId = getRoleId($connection, $role);
    if ($roleId === null) {
        respond([
            'success' => false,
            'message' => 'Selected role was not found.',
        ], 422);
    }

    $currentUserId = (int) ($_SESSION['user']['user_id'] ?? 0);
    if ($currentUserId === $userId && $role !== 'admin') {
        respond([
            'success' => false,
            'message' => 'You cannot remove administrator access from the account that is currently signed in.',
        ], 422);
    }

    $duplicateCheck = $connection->prepare('SELECT user_id FROM users WHERE (username = ? OR email = ?) AND user_id <> ? LIMIT 1');
    $duplicateCheck->execute([$username, $email, $userId]);
    if ($duplicateCheck->fetch()) {
        respond([
            'success' => false,
            'message' => 'Username or email already belongs to another account.',
        ], 409);
    }

    $fields = [
        'role_id = ?',
        'username = ?',
        'email = ?',
    ];
    $params = [$roleId, $username, $email];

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
            p.position_name AS position,
            sr.role_code AS suggested_role
         FROM users u
         INNER JOIN employees e ON e.employee_id = u.employee_id
         INNER JOIN positions p ON p.position_id = e.position_id
         INNER JOIN roles r ON r.role_id = u.role_id
         LEFT JOIN roles sr ON sr.role_id = p.default_role_id
         WHERE u.user_id = ?
         LIMIT 1'
    );
    $fetch->execute([$userId]);
    $user = sanitizeUser($fetch->fetch());

    if ((int) ($_SESSION['user']['user_id'] ?? 0) === $userId) {
        $_SESSION['user'] = [
            'user_id' => $user['user_id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'email' => $user['email'],
            'role' => $user['role'],
        ];
    }

    respond([
        'success' => true,
        'message' => 'Account profile updated successfully.',
        'user' => $user,
    ]);
}

if ($method === 'PATCH') {
    $userId = (int) ($input['user_id'] ?? 0);
    $status = normalizeAccountStatus($input['status'] ?? '');

    if ($userId <= 0) {
        respond([
            'success' => false,
            'message' => 'User ID is required.',
        ], 422);
    }

    $currentUserId = (int) ($_SESSION['user']['user_id'] ?? 0);
    if ($currentUserId === $userId && $status === 'inactive') {
        respond([
            'success' => false,
            'message' => 'You cannot deactivate the account that is currently signed in.',
        ], 422);
    }

    $check = $connection->prepare('SELECT user_id FROM users WHERE user_id = ? LIMIT 1');
    $check->execute([$userId]);
    if (!$check->fetch()) {
        respond([
            'success' => false,
            'message' => 'User account not found.',
        ], 404);
    }

    $update = $connection->prepare('UPDATE users SET status = ? WHERE user_id = ?');
    $update->execute([$status, $userId]);

    respond([
        'success' => true,
        'message' => 'Account status updated successfully.',
    ]);
}

respond([
    'success' => false,
    'message' => 'Method not allowed.',
], 405);
