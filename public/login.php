<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;

Auth::start();

if (Auth::check()) {
    redirect('index.php');
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } elseif (Auth::attempt(db(), $username, $password)) {
        redirect('index.php');
    } else {
        // Same message for unknown user and wrong password: no account enumeration.
        $error = 'Wrong username or password.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Sign in · Mini Ledger</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body class="auth-body">
<main class="auth-card">
    <div class="brand brand-lg"><span class="brand-mark">ML</span> Mini Ledger</div>
    <p class="auth-sub">Double-entry ledger demo · sign in to continue</p>

    <?php if ($error !== null): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" class="stack">
        <label class="field">
            <span>Username</span>
            <input type="text" name="username" value="<?= e($username) ?>" autocomplete="username" autofocus required>
        </label>
        <label class="field">
            <span>Password</span>
            <input type="password" name="password" autocomplete="current-password" required>
        </label>
        <button type="submit" class="btn btn-primary btn-block">Sign in</button>
    </form>
</main>
</body>
</html>
