<?php
/** @var string $pageTitle */
/** @var string $active */
$currentUser = \MiniLedger\Auth::user();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Mini Ledger') ?> · Mini Ledger</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="topbar">
    <div class="wrap topbar-inner">
        <a class="brand" href="index.php"><span class="brand-mark">ML</span> Mini Ledger</a>
        <nav class="nav">
            <a href="index.php" class="<?= ($active ?? '') === 'dashboard' ? 'is-active' : '' ?>">Dashboard</a>
            <a href="accounts.php" class="<?= ($active ?? '') === 'accounts' ? 'is-active' : '' ?>">Accounts</a>
            <a href="transfer.php" class="<?= ($active ?? '') === 'transfer' ? 'is-active' : '' ?>">Transfer</a>
            <a href="statement.php" class="<?= ($active ?? '') === 'statement' ? 'is-active' : '' ?>">Statement</a>
        </nav>
        <?php if ($currentUser !== null): ?>
            <div class="userbox">
                <span class="chip"><?= e($currentUser['username']) ?> · <?= e($currentUser['role']) ?></span>
                <form method="post" action="logout.php" class="inline">
                    <input type="hidden" name="csrf" value="<?= e(\MiniLedger\Auth::csrfToken()) ?>">
                    <button type="submit" class="btn btn-ghost">Sign out</button>
                </form>
            </div>
        <?php endif; ?>
    </div>
</header>
<main class="wrap main">
    <?php foreach (flash_messages() as $message): ?>
        <div class="alert alert-<?= e($message['type']) ?>"><?= e($message['message']) ?></div>
    <?php endforeach; ?>
