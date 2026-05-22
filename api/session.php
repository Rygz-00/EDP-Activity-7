<?php

require_once __DIR__ . '/helpers.php';

if (empty($_SESSION['user'])) {
    respond([
        'success' => true,
        'loggedIn' => false,
    ]);
}

respond([
    'success' => true,
    'loggedIn' => true,
    'user' => $_SESSION['user'],
]);
