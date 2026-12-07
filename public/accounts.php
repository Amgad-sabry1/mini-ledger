<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;
use MiniLedger\Ledger;
use MiniLedger\LedgerException;
use MiniLedger\Money;

Auth::start();
Auth::requireLogin();

$pdo = db();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::requireAdmin();

    if (!Auth::checkCsrf($_POST['csrf'] ?? null)) {
        $error = 'Session expired, please try again.';
    } else {
        try {
            Ledger::createAccount(
                $pdo,
                (string) ($_POST['code'] ?? ''),
                (string) ($_POST['name'] ?? ''),
                (string) ($_POST['currency'] ?? 'EGP')
            );
            flash('success', 'Account created.');
            redirect('accounts.php');
        } catch (LedgerException $e) {
            $error = $e->getMessage();
        }
    }
}

$accounts = Ledger::accounts($pdo);
$currency = $accounts[0]['currency'] ?? 'EGP';

$pageTitle = 'Accounts';
$active    = 'accounts';
require __DIR__ . '/../templates/header.php';
?>
<div class="page-head">
    <div>
        <h1>Accounts</h1>
        <p class="muted">Chart of accounts with live balances derived from the journal.</p>
    </div>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<section class="card">
    <table class="table">
        <thead>
        <tr>
            <th>Code</th>
            <th>Account</th>
            <th>Currency</th>
            <th class="num">Balance</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($accounts as $account): ?>
            <tr>
                <td class="mono"><?= e($account['code']) ?></td>
                <td><?= e($account['name']) ?></td>
                <td class="mono"><?= e($account['currency']) ?></td>
                <td class="num <?= $account['balance_minor'] < 0 ? 'bad' : '' ?>">
                    <?= e(Money::format($account['balance_minor'], $account['currency'])) ?>
                </td>
                <td class="right"><a class="link" href="statement.php?account_id=<?= (int) $account['id'] ?>">Statement</a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php if (Auth::isAdmin()): ?>
    <section class="card">
        <div class="card-head"><h2>Add an account</h2></div>
        <form method="post" class="form-grid">
            <input type="hidden" name="csrf" value="<?= e(Auth::csrfToken()) ?>">
            <label class="field">
                <span>Code</span>
                <input type="text" name="code" placeholder="1030" required maxlength="20">
            </label>
            <label class="field">
                <span>Name</span>
                <input type="text" name="name" placeholder="Bank - Deposits" required maxlength="100">
            </label>
            <label class="field">
                <span>Currency</span>
                <input type="text" name="currency" value="<?= e($currency) ?>" maxlength="3" required>
            </label>
            <div class="field field-action">
                <button type="submit" class="btn btn-primary">Create account</button>
            </div>
        </form>
        <p class="muted small">A new account starts with a zero balance. Fund it with a transfer from an existing account.</p>
    </section>
<?php else: ?>
    <div class="alert alert-info">You are signed in as a viewer: accounts and statements are read-only.</div>
<?php endif; ?>
<?php require __DIR__ . '/../templates/footer.php'; ?>
