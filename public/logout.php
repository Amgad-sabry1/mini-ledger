<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;

Auth::start();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !Auth::checkCsrf($_POST['csrf'] ?? null)) {
    http_response_code(400);
    exit('Bad request.');
}

Auth::logout();
redirect('login.php');
