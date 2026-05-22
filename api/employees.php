<?php

require_once __DIR__ . '/helpers.php';

requireAdmin();

$statement = db()->query(
    'SELECT
        e.employee_id,
        CONCAT(first_name, " ", last_name) AS employee_name,
        p.position_name AS position,
        sr.role_code AS suggested_role,
        hire_date,
        u.user_id AS linked_user_id,
        u.username AS linked_username
     FROM employees e
     INNER JOIN positions p ON p.position_id = e.position_id
     LEFT JOIN roles sr ON sr.role_id = p.default_role_id
     LEFT JOIN users u ON u.employee_id = e.employee_id
     ORDER BY employee_name ASC'
);

$roles = db()->query(
    'SELECT role_code, role_name
     FROM roles
     ORDER BY role_name ASC'
)->fetchAll();

$positions = db()->query(
    'SELECT
        p.position_id,
        p.position_name,
        r.role_code AS default_role_code
     FROM positions p
     INNER JOIN roles r ON r.role_id = p.default_role_id
     ORDER BY p.position_name ASC'
)->fetchAll();

respond([
    'success' => true,
    'employees' => $statement->fetchAll(),
    'roles' => $roles,
    'positions' => $positions,
]);
