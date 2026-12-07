<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;
use MiniLedger\Ledger;
use MiniLedger\Money;

Auth::start();
Auth::requireLogin();

$pdo       = db();
$accounts  = Ledger::accounts($pdo);
$trial     = Ledger::trialBalance($pdo);
$transfers = Ledger::recentTransfers($pdo, 8);
$currency  = $accounts[0]['currency'] ?? 'EGP';

$pageTitle = 'Dashboard';
$active    = 'dashboard';
require __DIR__ . '/../templates/header.php';
?>
<div class="page-head">
    <div>
        <h1>Dashboard</h1>
        <p class="muted">Balances below are calculated from the journal on every request.</p>
    </div>
    <?php if (Auth::isAdmin()): ?>
        <a class="btn btn-primary" href="transfer.php">New transfer</a>
    <?php endif; ?>
</div>

<section class="cards">
    <div class="card stat">
        <span class="stat-label">Total debits</span>
        <strong class="stat-value"><?= e(Money::format($trial['total_debit'], $currency)) ?></strong>
        <span class="stat-note"><?= (int) $trial['entry_count'] ?> journal lines</span>
    </div>
    <div class="card stat">
        <span class="stat-label">Total credits</span>
        <strong class="stat-value"><?= e(Money::format($trial['total_credit'], $currency)) ?></strong>
        <span class="stat-note">Same figure as debits, always</span>
    </div>
    <div class="card stat">
        <span class="stat-label">Trial balance</span>
        <strong class="stat-value <?= $trial['balanced'] ? 'ok' : 'bad' ?>">
            <?= $trial['balanced'] ? 'Balanced' : 'Out of balance' ?>
        </strong>
        <span class="stat-note">Difference <?= e(Money::format($trial['total_debit'] - $trial['total_credit'], $currency)) ?></span>
    </div>
    <div class="card stat">
        <span class="stat-label">Accounts</span>
        <strong class="stat-value"><?= count($accounts) ?></strong>
        <span class="stat-note">All in <?= e($currency) ?></span>
    </div>
</section>

<section class="card">
    <div class="card-head">
        <h2>Accounts</h2>
        <a class="link" href="accounts.php">Manage accounts</a>
    </div>
    <table class="table">
        <thead>
        <tr>
            <th>Code</th>
            <th>Account</th>
            <th class="num">Balance</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($accounts as $account): ?>
            <tr>
                <td class="mono"><?= e($account['code']) ?></td>
                <td><?= e($account['name']) ?></td>
                <td class="num <?= $account['balance_minor'] < 0 ? 'bad' : '' ?>">
                    <?= e(Money::format($account['balance_minor'], $account['currency'])) ?>
                </td>
                <td class="right"><a class="link" href="statement.php?account_id=<?= (int) $account['id'] ?>">Statement</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<section class="card">
    <div class="card-head">
        <h2>Recent transfers</h2>
        <span class="muted small">Latest 8</span>
    </div>
    <table class="table">
        <thead>
        <tr>
            <th>Date</th>
            <th>Reference</th>
            <th>From</th>
            <th>To</th>
            <th class="num">Amount</th>
            <th>Note</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($transfers === []): ?>
            <tr><td colspan="6" class="muted">No transfers yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($transfers as $transfer): ?>
            <tr>
                <td class="mono small"><?= e(substr((string) $transfer['created_at'], 0, 10)) ?></td>
                <td class="mono small"><?= e($transfer['reference']) ?></td>
                <td><?= e($transfer['from_code'] . ' · ' . $transfer['from_name']) ?></td>
                <td><?= e($transfer['to_code'] . ' · ' . $transfer['to_name']) ?></td>
                <td class="num"><?= e(Money::format((int) $transfer['amount_minor'], $currency)) ?></td>
                <td class="muted"><?= e($transfer['note'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php require __DIR__ . '/../templates/footer.php'; ?>
