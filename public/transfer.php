<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Auth;
use MiniLedger\Ledger;
use MiniLedger\LedgerException;
use MiniLedger\Money;

Auth::start();
// Moving money is an admin action; a viewer never reaches this page.
Auth::requireAdmin();

$pdo      = db();
$accounts = Ledger::accounts($pdo);
$error    = null;
$form     = ['from_account_id' => '', 'to_account_id' => '', 'amount' => '', 'note' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['from_account_id'] = (string) ($_POST['from_account_id'] ?? '');
    $form['to_account_id']   = (string) ($_POST['to_account_id'] ?? '');
    $form['amount']          = (string) ($_POST['amount'] ?? '');
    $form['note']            = (string) ($_POST['note'] ?? '');

    if (!Auth::checkCsrf($_POST['csrf'] ?? null)) {
        $error = 'Session expired, please try again.';
    } else {
        $amountMinor = Money::parse($form['amount']);

        if ($amountMinor === null) {
            $error = 'Enter a valid amount with at most two decimals, for example 1250.75.';
        } else {
            try {
                $result = Ledger::transfer(
                    $pdo,
                    (int) $form['from_account_id'],
                    (int) $form['to_account_id'],
                    $amountMinor,
                    trim($form['note']),
                    (int) Auth::user()['id']
                );

                flash('success', sprintf(
                    'Transfer %s posted: %s.',
                    $result['reference'],
                    Money::format($amountMinor, 'EGP')
                ));
                redirect('transfer.php');
            } catch (LedgerException $e) {
                $error = $e->getMessage();
            }
        }
    }
}

$currency  = $accounts[0]['currency'] ?? 'EGP';
$pageTitle = 'Transfer';
$active    = 'transfer';
require __DIR__ . '/../templates/header.php';
?>
<div class="page-head">
    <div>
        <h1>New transfer</h1>
        <p class="muted">One database transaction: lock, balance check, two entries, commit.</p>
    </div>
</div>

<?php if ($error !== null): ?>
    <div class="alert alert-error"><?= e($error) ?></div>
<?php endif; ?>

<div class="split">
    <section class="card">
        <form method="post" class="stack">
            <input type="hidden" name="csrf" value="<?= e(Auth::csrfToken()) ?>">

            <label class="field">
                <span>From account</span>
                <select name="from_account_id" required>
                    <option value="">Select an account</option>
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= (int) $account['id'] ?>"
                            <?= (string) $account['id'] === $form['from_account_id'] ? 'selected' : '' ?>>
                            <?= e($account['code'] . ' · ' . $account['name'] . ' — ' . Money::format($account['balance_minor'], $account['currency'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>To account</span>
                <select name="to_account_id" required>
                    <option value="">Select an account</option>
                    <?php foreach ($accounts as $account): ?>
                        <option value="<?= (int) $account['id'] ?>"
                            <?= (string) $account['id'] === $form['to_account_id'] ? 'selected' : '' ?>>
                            <?= e($account['code'] . ' · ' . $account['name'] . ' — ' . Money::format($account['balance_minor'], $account['currency'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <label class="field">
                <span>Amount (<?= e($currency) ?>)</span>
                <input type="text" name="amount" inputmode="decimal" placeholder="1250.75"
                       value="<?= e($form['amount']) ?>" required>
            </label>

            <label class="field">
                <span>Note (optional)</span>
                <input type="text" name="note" maxlength="255" placeholder="Monthly savings transfer"
                       value="<?= e($form['note']) ?>">
            </label>

            <button type="submit" class="btn btn-primary">Post transfer</button>
        </form>
    </section>

    <aside class="card note-card">
        <h2>What happens on submit</h2>
        <ol class="steps">
            <li>Both account rows are locked with <code>SELECT ... FOR UPDATE</code>, in a fixed order, so concurrent transfers queue instead of racing.</li>
            <li>The source balance is recalculated from the journal inside the transaction and compared with the amount.</li>
            <li>A <code>credit</code> line is written to the source account and a matching <code>debit</code> line to the destination.</li>
            <li>The two legs are checked for equality, then the transaction commits. Any exception rolls the whole thing back.</li>
        </ol>
    </aside>
</div>
<?php require __DIR__ . '/../templates/footer.php'; ?>
