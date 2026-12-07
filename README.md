# Mini Ledger

A small, complete double-entry ledger written in plain PHP 8 with MySQL. No framework, no
Composer dependencies, no build step: copy the folder into XAMPP, import one SQL file, sign in.

I built it as a working sample of the parts of backend work I care about: correct money handling,
database transactions that cannot half-apply, and a schema that keeps itself consistent.

![Dashboard](docs/screenshot-dashboard.png)

## What it does

- **Sign in with hashed passwords.** `password_hash()` / `password_verify()`, two roles: `admin`
  (can create accounts and move money) and `viewer` (read-only).
- **Chart of accounts.** Add accounts, see every balance at a glance.
- **Transfers inside one database transaction.** Row locks, a balance check, two journal lines and
  a balance assertion, then `COMMIT`. Any error rolls the whole transfer back.
- **No negative balances.** The source balance is recalculated from the journal inside the
  transaction, after the row lock, so two simultaneous transfers cannot both spend the same money.
- **Double entry.** Every transfer writes a credit on the source account and a debit on the
  destination account, for the same amount. Total debits always equal total credits.
- **Account statement** with a running balance, and a **trial balance** on the dashboard that
  shows debit total, credit total and the difference between them (always zero).
- **A test suite** that proves the invariants hold over a series of transfers, including a forced
  mid-transaction failure that must leave no trace.

## Screenshots

Dashboard, with the trial balance card and the latest transfers:

![Dashboard](docs/screenshot-dashboard.png)

Account statement, with debit/credit columns and a running balance:

![Account statement](docs/screenshot-statement.png)

Both screenshots come from the app running on the demo data in `schema.sql`.

## Tech stack

| Layer    | Choice |
| -------- | ------ |
| Language | PHP 8.0+ (tested on PHP 8.4), no framework |
| Database | MySQL 8 / MariaDB 10.4+ (tested on MariaDB 10.11), InnoDB |
| Data access | PDO with real prepared statements (`ATTR_EMULATE_PREPARES = false`) |
| Front end | Server-rendered PHP templates and one hand-written CSS file |
| Tests | A CLI PHP script, no test framework needed |

## Project structure

```
mini-ledger/
├── public/                 web root: only these files are reachable from a browser
│   ├── index.php           dashboard: balances, trial balance, recent transfers
│   ├── login.php           sign-in form
│   ├── logout.php          POST-only sign-out with CSRF check
│   ├── accounts.php        chart of accounts + create account (admin)
│   ├── transfer.php        transfer form (admin)
│   ├── statement.php       account statement with running balance
│   └── assets/style.css    the whole stylesheet
├── src/
│   ├── bootstrap.php       autoloading, config, small helpers
│   ├── Db.php              PDO connection factory
│   ├── Auth.php            sessions, roles, CSRF tokens
│   ├── Ledger.php          the ledger core: balances, transfers, trial balance
│   ├── Money.php           integer minor units <-> display strings
│   └── LedgerException.php business-rule errors that are safe to show
├── templates/              shared header and footer
├── docs/                   the screenshots used above
├── tests/run_tests.php     the test suite
├── schema.sql              tables + demo journal
├── config.example.php      copy to config.php
└── README.md
```

## How it works

### Money is an integer, never a float

Every amount is stored as an integer number of minor units (piastres, cents) in a `BIGINT`
column, and formatted for display only at the edge (`Money::format()`). Floating point has no
business anywhere near a ledger: `0.1 + 0.2` must not become `0.30000000000000004` in a balance.

### Balances are derived, never stored

There is no `balance` column on `accounts`. A balance is always
`SUM(debits) - SUM(credits)` over `ledger_entries` for that account. A stored balance can drift
away from the journal; a derived one cannot. The statement page prints the same number because it
walks the same lines and accumulates them.

### What a transfer actually does

`Ledger::transfer()` is the only way money moves:

1. Validate input: amount greater than zero, two different accounts.
2. `BEGIN`.
3. `SELECT ... FOR UPDATE` on both account rows, ordered by id so two opposite transfers can never
   deadlock. This serialises every transfer touching those accounts.
4. Recalculate the source balance **inside** the transaction and compare it with the amount. If the
   balance is too low, throw: the transaction rolls back and nothing is written.
5. Insert the `transfers` header row (unique reference), then two `ledger_entries` rows: `credit`
   on the source, `debit` on the destination.
6. Re-read the transfer's lines and assert that debits equal credits and that there are exactly two.
7. `COMMIT`. Any exception at any point rolls the whole thing back.

### Why the trial balance always matches

A transfer is the only way to create journal lines, and a transfer always writes one debit and one
credit of the same amount. So the sum of all debits equals the sum of all credits by construction,
and the dashboard's difference figure stays at zero.

### Schema

| Table | Purpose |
| ----- | ------- |
| `users` | username, `password_hash()` output, role (`admin` / `viewer`) |
| `accounts` | code, name, currency. No balance column, on purpose |
| `transfers` | one row per money movement: reference, from, to, amount, note, who, when |
| `ledger_entries` | the journal: `debit` / `credit`, account, amount, transfer id |

Constraints do real work here: foreign keys, `CHECK (amount_minor > 0)`,
`CHECK (from_account_id <> to_account_id)`, a unique transfer reference, and `ON DELETE CASCADE`
from a transfer to its lines.

## Requirements

- PHP 8.0 or newer with `pdo_mysql` (XAMPP 8.x ships with it)
- MySQL 8 or MariaDB 10.4+
- A browser

## Setup on XAMPP (step by step)

1. **Install XAMPP** from <https://www.apachefriends.org/> and open the XAMPP Control Panel.
2. **Start Apache and MySQL** with the Start buttons next to each.
3. **Copy the project** into the web root so the path looks like
   `C:\xampp\htdocs\mini-ledger` (Windows) or `/Applications/XAMPP/htdocs/mini-ledger` (macOS).
4. **Create the database.** Open <http://localhost/phpmyadmin>, click the **Import** tab, choose
   `schema.sql` from the project folder, and press **Go**. This creates the `mini_ledger` database,
   the four tables and the demo journal. (Command line alternative:
   `mysql -u root -p < schema.sql`.)
5. **Create the config file.** Copy `config.example.php` to `config.php` in the project root. With a
   default XAMPP install the values are already right: host `127.0.0.1`, port `3306`, database
   `mini_ledger`, user `root`, empty password.
6. **Open the app** at <http://localhost/mini-ledger/public/login.php>.
7. **Sign in** with one of the demo accounts below.

### Demo accounts

| Username | Password | Role |
| -------- | -------- | ---- |
| `admin` | `admin123` | admin: can create accounts and post transfers |
| `viewer` | `viewer123` | viewer: read-only |

These are demo credentials for a local demo database. The password column stores
`password_hash()` output, and a new deployment should replace both accounts.

### Without XAMPP

```bash
mysql -u root -p < schema.sql
cp config.example.php config.php     # then edit the credentials
php -S 127.0.0.1:8000 -t public
```

Then open <http://127.0.0.1:8000/login.php>. Point Apache (or any web server) at the `public/`
folder in production so `src/`, `templates/`, `tests/` and `config.php` are never web-reachable.

## Running the tests

```bash
php tests/run_tests.php
```

The script connects with the credentials in `config.php`, creates a separate
`mini_ledger_test` database, loads `schema.sql` into it and runs the checks:

- the seed journal is balanced, balances sum to zero and no balance is negative;
- a series of transfers between random accounts (fixed random seed, so runs are repeatable),
  re-checking after every single one that the trial balance is still balanced, no asset account
  went negative, balances still sum to zero, and each statement's running total equals the
  derived balance;
- overdraft, same-account, zero, negative and unknown-account transfers are all rejected and leave
  the row counts and balances untouched;
- a temporary trigger rejects the credit line in the middle of a transfer: the transfer must fail
  and leave no header row, no journal line and no balance change behind;
- the final journal sweep: every transfer has exactly two lines, debits equal credits on every
  transfer, and every balance still derives from its lines.

It drops the test database when it finishes, so the demo data is never touched. Expected last lines:

```
============================================================
38 passed, 0 failed
Test database dropped.
```

## Security notes

- Passwords are stored only as `password_hash()` output and checked with `password_verify()`.
- Every query uses prepared statements; there is no string concatenation of user input into SQL.
- Output is escaped with `htmlspecialchars()` on the way out.
- All state-changing forms carry a per-session CSRF token, checked with `hash_equals()`.
- `session_regenerate_id(true)` runs on login, and the session cookie is `HttpOnly` and `SameSite=Lax`.
- Sign-in failures return one message for both unknown users and wrong passwords, so accounts
  cannot be enumerated.
- `config.php` holds credentials and is git-ignored; only `config.example.php` is committed.
- The repository contains no customer data, no production secrets and no real account numbers. All
  names and amounts in `schema.sql` are invented demo values.

## Known limitations

Deliberate scope limits, so the code stays readable:

- One currency per transfer, and no exchange rates.
- No pagination: fine for a demo journal, not for a real ledger.
- No idempotency key on the transfer form: a double submit posts twice. The unique reference is
  generated server-side, so the fix would be a form token stored with the transfer.
- No audit trail beyond `created_by` and `created_at`.
- The lock ordering is per transfer; a production system would add retry logic for deadlock
  victims and an outbox for downstream events.

## Author

Amgad Sabry · [github.com/Amgad-sabry1](https://github.com/Amgad-sabry1)
