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
$email = trim($input['email'] ?? '');
$recoveryAnswer = trim($input['recovery_answer'] ?? '');
$newPassword = $input['new_password'] ?? '';

if ($username === '' || $email === '' || $recoveryAnswer === '' || strlen($newPassword) < 6) {
    respond([
        'success' => false,
        'message' => 'Complete all fields. New password must be at least 6 characters.',
    ], 422);
}

$statement = db()->prepare('SELECT user_id, recovery_answer FROM users WHERE username = ? AND email = ? LIMIT 1');
$statement->execute([$username, $email]);
$user = $statement->fetch();

if (!$user) {
    respond([
        'success' => false,
        'message' => 'No matching user was found.',
    ], 404);
}

$recoveryHash = hash('sha256', strtolower($recoveryAnswer));

if (!hash_equals($user['recovery_answer'], $recoveryHash)) {
    respond([
        'success' => false,
        'message' => 'Recovery answer does not match.',
    ], 401);
}

$passwordHash = hash('sha256', $newPassword);
$update = db()->prepare('UPDATE users SET password_hash = ? WHERE user_id = ?');
$update->execute([$passwordHash, $user['user_id']]);

respond([
    'success' => true,
    'message' => 'Password has been updated. You may now log in.',
]);
