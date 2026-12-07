<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;
use MiniLedger\Ledger;
use MiniLedger\Money;

Auth::start();
Auth::requireLogin();

$pdo      = db();
$accounts = Ledger::accounts($pdo);

$accountId = (int) ($_GET['account_id'] ?? 0);
if ($accountId === 0 && $accounts !== []) {
    $accountId = $accounts[0]['id'];
}

$statement = Ledger::statement($pdo, $accountId);
$account   = $statement['account'];
$currency  = $account['currency'] ?? 'EGP';

$pageTitle = 'Statement';
$active    = 'statement';
require __DIR__ . '/../templates/header.php';
?>
<div class="page-head">
    <div>
        <h1>Account statement</h1>
        <p class="muted">Every line comes from the journal, with a running balance.</p>
    </div>
    <form method="get" class="inline">
        <select name="account_id" onchange="this.form.submit()">
            <?php foreach ($accounts as $option): ?>
                <option value="<?= (int) $option['id'] ?>" <?= (int) $option['id'] === $accountId ? 'selected' : '' ?>>
                    <?= e($option['code'] . ' · ' . $option['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button type="submit" class="btn">Show</button></noscript>
    </form>
</div>

<?php if ($account === null): ?>
    <div class="alert alert-error">That account does not exist.</div>
<?php else: ?>
    <section class="cards">
        <div class="card stat">
            <span class="stat-label">Account</span>
            <strong class="stat-value"><?= e($account['code']) ?></strong>
            <span class="stat-note"><?= e($account['name']) ?></span>
        </div>
        <div class="card stat">
            <span class="stat-label">Total debits</span>
            <strong class="stat-value"><?= e(Money::format($statement['total_debit'], $currency)) ?></strong>
            <span class="stat-note">Money in</span>
        </div>
        <div class="card stat">
            <span class="stat-label">Total credits</span>
            <strong class="stat-value"><?= e(Money::format($statement['total_credit'], $currency)) ?></strong>
            <span class="stat-note">Money out</span>
        </div>
        <div class="card stat">
            <span class="stat-label">Closing balance</span>
            <strong class="stat-value <?= $statement['closing'] < 0 ? 'bad' : 'ok' ?>">
                <?= e(Money::format($statement['closing'], $currency)) ?>
            </strong>
            <span class="stat-note"><?= count($statement['lines']) ?> journal lines</span>
        </div>
    </section>

    <section class="card">
        <div class="card-head">
            <h2><?= e($account['name']) ?></h2>
            <span class="muted small"><?= e($currency) ?> · oldest first</span>
        </div>
        <table class="table">
            <thead>
            <tr>
                <th>Date</th>
                <th>Reference</th>
                <th>Description</th>
                <th class="num">Debit</th>
                <th class="num">Credit</th>
                <th class="num">Balance</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($statement['lines'] === []): ?>
                <tr><td colspan="6" class="muted">No entries on this account yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($statement['lines'] as $line): ?>
                <tr>
                    <td class="mono small"><?= e(substr($line['date'], 0, 10)) ?></td>
                    <td class="mono small"><?= e($line['reference']) ?></td>
                    <td class="muted"><?= e($line['note']) ?></td>
                    <td class="num"><?= $line['debit'] > 0 ? e(Money::amount($line['debit'])) : '—' ?></td>
                    <td class="num"><?= $line['credit'] > 0 ? e(Money::amount($line['credit'])) : '—' ?></td>
                    <td class="num strong <?= $line['balance'] < 0 ? 'bad' : '' ?>"><?= e(Money::amount($line['balance'])) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <?php if ($statement['lines'] !== []): ?>
                <tfoot>
                <tr>
                    <th colspan="3">Totals</th>
                    <th class="num"><?= e(Money::amount($statement['total_debit'])) ?></th>
                    <th class="num"><?= e(Money::amount($statement['total_credit'])) ?></th>
                    <th class="num"><?= e(Money::amount($statement['closing'])) ?></th>
                </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </section>
<?php endif; ?>
<?php require __DIR__ . '/../templates/footer.php'; ?>
