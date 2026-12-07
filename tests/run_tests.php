<?php
declare(strict_types=1);

/**
 * Mini Ledger test suite.
 *
 * Run from the project root:
 *     php tests/run_tests.php
 *
 * The script creates a throwaway database (mini_ledger_test), loads schema.sql
 * into it, then proves three things against a real MySQL server:
 *
 *   1. the trial balance stays balanced after every single transfer,
 *   2. no account can ever go below zero, and
 *   3. a failure in the middle of a transfer rolls the whole transfer back.
 *
 * The demo database from schema.sql is never touched.
 */

require __DIR__ . '/../src/bootstrap.php';

use MiniLedger\Ledger;
use MiniLedger\LedgerException;
use MiniLedger\Money;

$passed = 0;
$failed = 0;

/**
 * Records one assertion.
 */
function check(string $label, bool $condition, string $detail = ''): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "  PASS  {$label}\n";

        return;
    }

    $failed++;
    echo "  FAIL  {$label}" . ($detail !== '' ? "  ({$detail})" : '') . "\n";
}

/**
 * Sum of every account balance. In a closed double-entry system this is 0.
 */
function totalBalance(PDO $pdo): int
{
    $total = 0;
    foreach (Ledger::accounts($pdo) as $account) {
        $total += $account['balance_minor'];
    }

    return $total;
}

/**
 * Lowest balance across the given accounts (used to prove no asset account
 * ever goes negative). The demo chart has one credit-side account, Opening
 * Balance Equity, which is negative by design and is checked separately.
 *
 * @param int[] $accountIds
 */
function lowestBalance(PDO $pdo, array $accountIds): int
{
    $lowest = PHP_INT_MAX;
    foreach (Ledger::accounts($pdo) as $account) {
        if (in_array($account['id'], $accountIds, true)) {
            $lowest = min($lowest, $account['balance_minor']);
        }
    }

    return $lowest === PHP_INT_MAX ? 0 : $lowest;
}

$config = app_config();
$dbConfig = $config['db'];
$testDb = 'mini_ledger_test';

echo "Mini Ledger test suite\n";
echo str_repeat('=', 60), "\n";
echo "Server : {$dbConfig['host']}:{$dbConfig['port']}\n";
echo "Database: {$testDb} (created and dropped by this script)\n\n";

$server = new PDO(
    sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $dbConfig['host'], (int) $dbConfig['port']),
    $dbConfig['user'],
    $dbConfig['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
);

$server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$server->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $dbConfig['host'], (int) $dbConfig['port'], $testDb),
    $dbConfig['user'],
    $dbConfig['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
);

try {
    // -----------------------------------------------------------------
    // Load schema.sql (skip the CREATE DATABASE / USE lines: the test
    // database is already selected on this connection).
    // -----------------------------------------------------------------
    $schema = (string) file_get_contents(APP_ROOT . '/schema.sql');
    $schema = (string) preg_replace('/^\s*--.*$/m', '', $schema);

    $statements = 0;
    foreach (explode(';', $schema) as $statement) {
        $statement = trim($statement);
        if ($statement === '') {
            continue;
        }
        if (stripos($statement, 'CREATE DATABASE') === 0 || stripos($statement, 'USE ') === 0) {
            continue;
        }
        $pdo->exec($statement);
        $statements++;
    }

    echo "Schema\n";
    check('schema.sql loads into a fresh database', $statements >= 8, "{$statements} statements");

    // -----------------------------------------------------------------
    // Seed state
    // -----------------------------------------------------------------
    echo "\nSeed data\n";
    $trial = Ledger::trialBalance($pdo);
    check('seed journal is balanced', $trial['balanced'], "debit {$trial['total_debit']} vs credit {$trial['total_credit']}");
    check('seed entry count is 16', $trial['entry_count'] === 16, (string) $trial['entry_count']);
    check('sum of all balances is zero', totalBalance($pdo) === 0, (string) totalBalance($pdo));
    $accounts = Ledger::accounts($pdo);
    $byCode = [];
    foreach ($accounts as $account) {
        $byCode[$account['code']] = $account;
    }

    // 1000, 1010 and 1020 are the asset accounts. 3000 is the credit side of
    // the opening entries, so it carries a negative (credit) balance by design.
    $assetIds = [(int) $byCode['1000']['id'], (int) $byCode['1010']['id'], (int) $byCode['1020']['id']];

    check('no asset balance is negative', lowestBalance($pdo, $assetIds) >= 0, (string) lowestBalance($pdo, $assetIds));

    check('cash on hand seeded at 57,549.50', $byCode['1000']['balance_minor'] === 5754950, (string) $byCode['1000']['balance_minor']);
    check('current account seeded at 227,450.50', $byCode['1010']['balance_minor'] === 22745050, (string) $byCode['1010']['balance_minor']);
    check('savings seeded at 90,000.00', $byCode['1020']['balance_minor'] === 9000000, (string) $byCode['1020']['balance_minor']);
    check('opening balance equity carries -375,000.00', $byCode['3000']['balance_minor'] === -37500000, (string) $byCode['3000']['balance_minor']);

    // Seeded logins must really match the passwords documented in the README.
    $adminHash = (string) $pdo->query("SELECT password_hash FROM users WHERE username = 'admin'")->fetchColumn();
    $viewerHash = (string) $pdo->query("SELECT password_hash FROM users WHERE username = 'viewer'")->fetchColumn();
    check('admin password verifies', password_verify('admin123', $adminHash));
    check('viewer password verifies', password_verify('viewer123', $viewerHash));

    // -----------------------------------------------------------------
    // Money parsing
    // -----------------------------------------------------------------
    echo "\nMoney parsing\n";
    check('"1,250.75" parses to 125075', Money::parse('1,250.75') === 125075, (string) Money::parse('1,250.75'));
    check('"12" parses to 1200', Money::parse('12') === 1200, (string) Money::parse('12'));
    check('"0.5" parses to 50', Money::parse('0.5') === 50, (string) Money::parse('0.5'));
    check('"12.345" is rejected', Money::parse('12.345') === null);
    check('"-5" is rejected', Money::parse('-5') === null);
    check('"abc" is rejected', Money::parse('abc') === null);

    // -----------------------------------------------------------------
    // A series of transfers
    // -----------------------------------------------------------------
    echo "\nTransfer series (each step re-checks the invariants)\n";

    mt_srand(20261207); // deterministic run
    $ids = $assetIds;
    $posted = 0;
    $seriesOk = true;
    $detail = '';

    for ($i = 1; $i <= 25; $i++) {
        $fromId = $ids[array_rand($ids)];
        do {
            $toId = $ids[array_rand($ids)];
        } while ($toId === $fromId);

        $available = Ledger::balance($pdo, $fromId);
        if ($available <= 0) {
            continue; // nothing to move from this account, try another
        }

        $amount = max(1, mt_rand(1, (int) floor($available / 3)));

        Ledger::transfer($pdo, $fromId, $toId, $amount, "Test transfer #{$i}", 1);
        $posted++;

        $trial = Ledger::trialBalance($pdo);

        if (!$trial['balanced']) {
            $seriesOk = false;
            $detail = "step {$i}: trial balance broke";
            break;
        }
        if (lowestBalance($pdo, $assetIds) < 0) {
            $seriesOk = false;
            $detail = "step {$i}: an account went negative";
            break;
        }
        if (totalBalance($pdo) !== 0) {
            $seriesOk = false;
            $detail = "step {$i}: balances do not sum to zero";
            break;
        }

        // The statement's running total must equal the derived balance.
        foreach ([$fromId, $toId] as $accountId) {
            $statement = Ledger::statement($pdo, $accountId);
            if ($statement['closing'] !== Ledger::balance($pdo, $accountId)) {
                $seriesOk = false;
                $detail = "step {$i}: statement closing balance disagrees with ledger balance";
                break 2;
            }
        }
    }

    check('all transfers in the series posted', $posted >= 15, "{$posted} transfers posted");
    check('trial balance stayed balanced after every transfer', $seriesOk, $detail);
    check('no asset account went negative during the series', lowestBalance($pdo, $assetIds) >= 0, (string) lowestBalance($pdo, $assetIds));
    check('balances still sum to zero', totalBalance($pdo) === 0, (string) totalBalance($pdo));

    // -----------------------------------------------------------------
    // Rejected transfers leave no trace
    // -----------------------------------------------------------------
    echo "\nRejected transfers\n";

    $before = [
        'transfers' => (int) $pdo->query('SELECT COUNT(*) FROM transfers')->fetchColumn(),
        'entries'   => (int) $pdo->query('SELECT COUNT(*) FROM ledger_entries')->fetchColumn(),
        'balances'  => array_column(Ledger::accounts($pdo), 'balance_minor', 'id'),
    ];

    $cash = $byCode['1000'];
    $bank = $byCode['1010'];

    // 1. Overdraft
    $overdraftRejected = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], (int) $bank['id'], Ledger::balance($pdo, (int) $cash['id']) + 100, 'Too much', 1);
    } catch (LedgerException $e) {
        $overdraftRejected = true;
    }
    check('overdraft is rejected', $overdraftRejected);

    // 2. Same account on both sides
    $sameRejected = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], (int) $cash['id'], 1000, 'Same account', 1);
    } catch (LedgerException $e) {
        $sameRejected = true;
    }
    check('transfer to the same account is rejected', $sameRejected);

    // 3. Zero and negative amounts
    $zeroRejected = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], (int) $bank['id'], 0, 'Zero', 1);
    } catch (LedgerException $e) {
        $zeroRejected = true;
    }
    check('zero amount is rejected', $zeroRejected);

    $negativeRejected = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], (int) $bank['id'], -500, 'Negative', 1);
    } catch (LedgerException $e) {
        $negativeRejected = true;
    }
    check('negative amount is rejected', $negativeRejected);

    // 4. A nonexistent account
    $missingRejected = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], 999999, 1000, 'Ghost account', 1);
    } catch (LedgerException $e) {
        $missingRejected = true;
    }
    check('unknown account is rejected', $missingRejected);

    $after = [
        'transfers' => (int) $pdo->query('SELECT COUNT(*) FROM transfers')->fetchColumn(),
        'entries'   => (int) $pdo->query('SELECT COUNT(*) FROM ledger_entries')->fetchColumn(),
        'balances'  => array_column(Ledger::accounts($pdo), 'balance_minor', 'id'),
    ];

    check('rejected transfers wrote no transfer row', $before['transfers'] === $after['transfers'], "{$before['transfers']} -> {$after['transfers']}");
    check('rejected transfers wrote no journal line', $before['entries'] === $after['entries'], "{$before['entries']} -> {$after['entries']}");
    check('rejected transfers changed no balance', $before['balances'] === $after['balances']);

    // -----------------------------------------------------------------
    // A failure halfway through a transfer must roll everything back.
    // A temporary trigger rejects the credit leg, which is the first row
    // inserted, so the header row is already in the transaction.
    // -----------------------------------------------------------------
    echo "\nRollback on mid-transaction failure\n";

    $pdo->exec('DROP TRIGGER IF EXISTS test_fail_credit');
    $pdo->exec(
        "CREATE TRIGGER test_fail_credit BEFORE INSERT ON ledger_entries
         FOR EACH ROW
         BEGIN
             IF NEW.entry_type = 'credit' AND NEW.account_id = {$cash['id']} THEN
                 SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'simulated storage failure';
             END IF;
         END"
    );

    $beforeFail = [
        'transfers' => (int) $pdo->query('SELECT COUNT(*) FROM transfers')->fetchColumn(),
        'entries'   => (int) $pdo->query('SELECT COUNT(*) FROM ledger_entries')->fetchColumn(),
        'balance'   => Ledger::balance($pdo, (int) $cash['id']),
    ];

    $rollbackWorked = false;
    try {
        Ledger::transfer($pdo, (int) $cash['id'], (int) $bank['id'], 1000, 'Should roll back', 1);
    } catch (LedgerException $e) {
        $rollbackWorked = $pdo->inTransaction() === false;
    }

    $pdo->exec('DROP TRIGGER IF EXISTS test_fail_credit');

    $afterFail = [
        'transfers' => (int) $pdo->query('SELECT COUNT(*) FROM transfers')->fetchColumn(),
        'entries'   => (int) $pdo->query('SELECT COUNT(*) FROM ledger_entries')->fetchColumn(),
        'balance'   => Ledger::balance($pdo, (int) $cash['id']),
    ];

    check('mid-transaction failure surfaces as an error', $rollbackWorked);
    check('the failed transfer left no transfer row', $beforeFail['transfers'] === $afterFail['transfers'], "{$beforeFail['transfers']} -> {$afterFail['transfers']}");
    check('the failed transfer left no journal line', $beforeFail['entries'] === $afterFail['entries'], "{$beforeFail['entries']} -> {$afterFail['entries']}");
    check('the failed transfer left the balance untouched', $beforeFail['balance'] === $afterFail['balance'], "{$beforeFail['balance']} -> {$afterFail['balance']}");

    // -----------------------------------------------------------------
    // Final integrity sweep over the whole journal
    // -----------------------------------------------------------------
    echo "\nJournal integrity\n";

    $trial = Ledger::trialBalance($pdo);
    check('final trial balance is balanced', $trial['balanced'], "debit {$trial['total_debit']} vs credit {$trial['total_credit']}");

    $transferCount = (int) $pdo->query('SELECT COUNT(*) FROM transfers')->fetchColumn();
    check('every transfer has exactly two journal lines', $trial['entry_count'] === $transferCount * 2, "{$transferCount} transfers, {$trial['entry_count']} lines");

    $unbalanced = (int) $pdo->query(
        "SELECT COUNT(*) FROM (
             SELECT transfer_id
             FROM ledger_entries
             GROUP BY transfer_id
             HAVING SUM(CASE WHEN entry_type = 'debit' THEN amount_minor ELSE 0 END)
                 <> SUM(CASE WHEN entry_type = 'credit' THEN amount_minor ELSE 0 END)
         ) AS broken"
    )->fetchColumn();
    check('no transfer has unequal debit and credit legs', $unbalanced === 0, "{$unbalanced} broken");

    $oneLegged = (int) $pdo->query(
        "SELECT COUNT(*) FROM (SELECT transfer_id FROM ledger_entries GROUP BY transfer_id HAVING COUNT(*) <> 2) AS broken"
    )->fetchColumn();
    check('no transfer has more or fewer than two legs', $oneLegged === 0, "{$oneLegged} broken");

    check('every account balance still derives from its lines', (function () use ($pdo): bool {
        foreach (Ledger::accounts($pdo) as $account) {
            $stmt = $pdo->prepare(
                "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount_minor ELSE -amount_minor END), 0)
                 FROM ledger_entries WHERE account_id = ?"
            );
            $stmt->execute([$account['id']]);
            if ((int) $stmt->fetchColumn() !== $account['balance_minor']) {
                return false;
            }
        }

        return true;
    })());
} finally {
    $server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
}

echo "\n", str_repeat('=', 60), "\n";
echo "{$passed} passed, {$failed} failed\n";
echo "Test database dropped.\n";

exit($failed === 0 ? 0 : 1);
