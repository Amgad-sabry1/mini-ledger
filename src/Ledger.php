<?php
declare(strict_types=1);

namespace MiniLedger;

use PDO;
use Throwable;

/**
 * The ledger core: accounts, balances, transfers and the trial balance.
 *
 * Design rules enforced here:
 *   1. Balances are never stored. A balance is always derived from the entries,
 *      so it cannot drift away from the journal.
 *   2. Every transfer writes exactly two entries of the same amount: a credit on
 *      the source account and a debit on the destination account. Total debits
 *      therefore always equal total credits.
 *   3. A transfer is one database transaction: row locks, balance check, both
 *      entries and a balance assertion, then COMMIT. Any failure rolls everything back.
 */
final class Ledger
{
    /**
     * All accounts with their derived balances.
     *
     * @return array<int, array{id:int, code:string, name:string, currency:string, balance_minor:int}>
     */
    public static function accounts(PDO $pdo): array
    {
        $sql = "SELECT a.id, a.code, a.name, a.currency,
                       COALESCE(SUM(CASE WHEN e.entry_type = 'debit' THEN e.amount_minor ELSE -e.amount_minor END), 0) AS balance_minor
                FROM accounts a
                LEFT JOIN ledger_entries e ON e.account_id = a.id
                GROUP BY a.id, a.code, a.name, a.currency
                ORDER BY a.code";

        $accounts = [];
        foreach ($pdo->query($sql)->fetchAll() as $row) {
            $accounts[] = [
                'id'            => (int) $row['id'],
                'code'          => (string) $row['code'],
                'name'          => (string) $row['name'],
                'currency'      => (string) $row['currency'],
                'balance_minor' => (int) $row['balance_minor'],
            ];
        }

        return $accounts;
    }

    /**
     * One account row, or null when it does not exist.
     */
    public static function account(PDO $pdo, int $accountId): ?array
    {
        $stmt = $pdo->prepare('SELECT id, code, name, currency, is_active FROM accounts WHERE id = ?');
        $stmt->execute([$accountId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /**
     * Current balance of one account, in minor units.
     */
    public static function balance(PDO $pdo, int $accountId): int
    {
        $stmt = $pdo->prepare(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount_minor ELSE -amount_minor END), 0)
             FROM ledger_entries
             WHERE account_id = ?"
        );
        $stmt->execute([$accountId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Creates an account. Admin only (enforced by the caller).
     */
    public static function createAccount(PDO $pdo, string $code, string $name, string $currency = 'EGP'): int
    {
        $code = trim($code);
        $name = trim($name);
        $currency = strtoupper(trim($currency));

        if ($code === '' || $name === '') {
            throw new LedgerException('Account code and name are both required.');
        }
        if (preg_match('/^[0-9A-Za-z-]{2,20}$/', $code) !== 1) {
            throw new LedgerException('Account code must be 2-20 letters, digits or dashes.');
        }
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new LedgerException('Currency must be a three-letter code such as EGP.');
        }

        $stmt = $pdo->prepare('SELECT id FROM accounts WHERE code = ? LIMIT 1');
        $stmt->execute([$code]);
        if ($stmt->fetch() !== false) {
            throw new LedgerException(sprintf('Account code %s is already used.', $code));
        }

        $stmt = $pdo->prepare('INSERT INTO accounts (code, name, currency) VALUES (?, ?, ?)');
        $stmt->execute([$code, $name, $currency]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Moves money between two accounts as a single atomic, double-entry transaction.
     *
     * @return array{id:int, reference:string}
     * @throws LedgerException when a business rule rejects the transfer
     */
    public static function transfer(PDO $pdo, int $fromId, int $toId, int $amountMinor, string $note, int $userId): array
    {
        if ($amountMinor <= 0) {
            throw new LedgerException('Amount must be greater than zero.');
        }
        if ($fromId <= 0 || $toId <= 0) {
            throw new LedgerException('Choose both a source and a destination account.');
        }
        if ($fromId === $toId) {
            throw new LedgerException('Source and destination must be different accounts.');
        }

        // FOR UPDATE is MySQL syntax; it is skipped on SQLite, which locks the
        // whole database for the write anyway.
        $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';

        $pdo->beginTransaction();

        try {
            // Lock both rows in a stable (id) order so two opposite transfers
            // can never deadlock each other.
            $ids = [$fromId, $toId];
            sort($ids);

            $stmt = $pdo->prepare(
                'SELECT id, code, name, currency, is_active FROM accounts WHERE id IN (?, ?) ORDER BY id' . $lockClause
            );
            $stmt->execute($ids);

            $accounts = [];
            foreach ($stmt->fetchAll() as $row) {
                $accounts[(int) $row['id']] = $row;
            }

            if (count($accounts) !== 2) {
                throw new LedgerException('One of the selected accounts no longer exists.');
            }
            foreach ($accounts as $account) {
                if ((int) $account['is_active'] !== 1) {
                    throw new LedgerException(sprintf('Account %s is inactive.', $account['code']));
                }
            }
            if ($accounts[$fromId]['currency'] !== $accounts[$toId]['currency']) {
                throw new LedgerException('Both accounts must use the same currency.');
            }

            $currency = $accounts[$fromId]['currency'];
            $available = self::balance($pdo, $fromId);

            // The negative-balance guard: checked inside the transaction, after
            // the row lock, so a concurrent transfer cannot slip past it.
            if ($available < $amountMinor) {
                throw new LedgerException(sprintf(
                    'Insufficient funds in %s: available %s, requested %s.',
                    $accounts[$fromId]['code'],
                    Money::format($available, $currency),
                    Money::format($amountMinor, $currency)
                ));
            }

            $reference = self::nextReference();

            $stmt = $pdo->prepare(
                'INSERT INTO transfers (reference, from_account_id, to_account_id, amount_minor, note, created_by)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $reference,
                $fromId,
                $toId,
                $amountMinor,
                $note !== '' ? mb_substr($note, 0, 255) : null,
                $userId,
            ]);
            $transferId = (int) $pdo->lastInsertId();

            $insertEntry = $pdo->prepare(
                'INSERT INTO ledger_entries (transfer_id, account_id, entry_type, amount_minor) VALUES (?, ?, ?, ?)'
            );
            $insertEntry->execute([$transferId, $fromId, 'credit', $amountMinor]); // money leaves the source
            $insertEntry->execute([$transferId, $toId, 'debit', $amountMinor]);   // money arrives at the destination

            // Cheap invariant check before committing: the two legs must balance.
            if (!self::transferIsBalanced($pdo, $transferId)) {
                throw new LedgerException('Refusing to commit an unbalanced transfer.');
            }

            $pdo->commit();

            return ['id' => $transferId, 'reference' => $reference];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof LedgerException) {
                throw $e;
            }

            throw new LedgerException('Transfer failed and was rolled back: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * True when the transfer's debits equal its credits and it has two legs.
     */
    public static function transferIsBalanced(PDO $pdo, int $transferId): bool
    {
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) AS legs,
                    COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount_minor ELSE 0 END), 0) AS debits,
                    COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount_minor ELSE 0 END), 0) AS credits
             FROM ledger_entries
             WHERE transfer_id = ?"
        );
        $stmt->execute([$transferId]);
        $row = $stmt->fetch();

        return (int) $row['legs'] === 2 && (int) $row['debits'] === (int) $row['credits'] && (int) $row['debits'] > 0;
    }

    /**
     * Trial balance: the whole journal must have equal debit and credit totals.
     *
     * @return array{total_debit:int, total_credit:int, entry_count:int, balanced:bool}
     */
    public static function trialBalance(PDO $pdo): array
    {
        $row = $pdo->query(
            "SELECT COALESCE(SUM(CASE WHEN entry_type = 'debit' THEN amount_minor ELSE 0 END), 0)  AS total_debit,
                    COALESCE(SUM(CASE WHEN entry_type = 'credit' THEN amount_minor ELSE 0 END), 0) AS total_credit,
                    COUNT(*) AS entry_count
             FROM ledger_entries"
        )->fetch();

        $debit  = (int) $row['total_debit'];
        $credit = (int) $row['total_credit'];

        return [
            'total_debit'  => $debit,
            'total_credit' => $credit,
            'entry_count'  => (int) $row['entry_count'],
            'balanced'     => $debit === $credit,
        ];
    }

    /**
     * Account statement with a running balance, oldest entry first.
     *
     * @return array{account:?array, lines:array, total_debit:int, total_credit:int, closing:int}
     */
    public static function statement(PDO $pdo, int $accountId): array
    {
        $account = self::account($pdo, $accountId);

        if ($account === null) {
            return ['account' => null, 'lines' => [], 'total_debit' => 0, 'total_credit' => 0, 'closing' => 0];
        }

        $stmt = $pdo->prepare(
            "SELECT e.id, e.entry_type, e.amount_minor, e.created_at,
                    t.reference, t.note,
                    CASE WHEN e.entry_type = 'debit'  THEN e.amount_minor ELSE 0 END AS debit_minor,
                    CASE WHEN e.entry_type = 'credit' THEN e.amount_minor ELSE 0 END AS credit_minor
             FROM ledger_entries e
             JOIN transfers t ON t.id = e.transfer_id
             WHERE e.account_id = ?
             ORDER BY e.created_at, e.id"
        );
        $stmt->execute([$accountId]);

        $lines = [];
        $running = 0;
        $totalDebit = 0;
        $totalCredit = 0;

        foreach ($stmt->fetchAll() as $row) {
            $debit  = (int) $row['debit_minor'];
            $credit = (int) $row['credit_minor'];

            $running    += $debit - $credit;
            $totalDebit += $debit;
            $totalCredit += $credit;

            $lines[] = [
                'date'      => (string) $row['created_at'],
                'reference' => (string) $row['reference'],
                'note'      => (string) ($row['note'] ?? ''),
                'debit'     => $debit,
                'credit'    => $credit,
                'balance'   => $running,
            ];
        }

        return [
            'account'      => $account,
            'lines'        => $lines,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
            'closing'      => $running,
        ];
    }

    /**
     * Most recent transfers, for the dashboard.
     */
    public static function recentTransfers(PDO $pdo, int $limit = 8): array
    {
        $limit = max(1, min(50, $limit));

        $sql = "SELECT t.id, t.reference, t.amount_minor, t.note, t.created_at,
                       af.code AS from_code, af.name AS from_name,
                       dst.code AS to_code,  dst.name AS to_name
                FROM transfers t
                JOIN accounts af ON af.id = t.from_account_id
                JOIN accounts dst ON dst.id = t.to_account_id
                ORDER BY t.created_at DESC, t.id DESC
                LIMIT " . $limit;

        return $pdo->query($sql)->fetchAll();
    }

    /**
     * A short, human-readable reference such as TRF-20261207-8F3A1C.
     */
    private static function nextReference(): string
    {
        return sprintf('TRF-%s-%s', date('Ymd'), strtoupper(bin2hex(random_bytes(3))));
    }
}
