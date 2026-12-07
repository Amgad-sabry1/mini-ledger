# Mini Ledger

A small double-entry ledger in plain PHP 8 and MySQL. No framework, no Composer, no build step:
copy the folder into XAMPP, import one SQL file, sign in.

## What it does

- Sign-in with hashed passwords (`password_hash()` / `password_verify()`). Two roles: `admin` can
  create accounts and move money, `viewer` is read-only.
- Chart of accounts with balances calculated from the journal.
- Transfers in a single database transaction: row locks, balance check, two journal lines, then
  `COMMIT`. Any error rolls the whole transfer back.
- No negative balances. The source balance is recalculated inside the transaction, after the lock.
- Double entry: every transfer writes a credit on the source account and a debit on the
  destination account, for the same amount.
- Account statement with a running balance, and a trial balance on the dashboard.
- A test script that checks the invariants over a series of transfers, including a forced failure
  that must leave nothing behind.

## Screenshots

Dashboard, with the trial balance card and the latest transfers:

![Dashboard](docs/screenshot-dashboard.png)

Account statement, with debit and credit columns and a running balance:

![Account statement](docs/screenshot-statement.png)

Both come from the app running on the demo data in `schema.sql`.

## Requirements

- PHP 8.0 or newer with `pdo_mysql` (XAMPP 8.x includes it)
- MySQL 8 or MariaDB 10.4+
- A browser

## Setup on XAMPP

1. Install XAMPP from <https://www.apachefriends.org/> and open the XAMPP Control Panel.
2. Start Apache and MySQL.
3. Copy the project into the web root, so the path looks like
   `C:\xampp\htdocs\mini-ledger` (Windows) or `/Applications/XAMPP/htdocs/mini-ledger` (macOS).
4. Create the database. Open <http://localhost/phpmyadmin>, go to the Import tab, choose
   `schema.sql` from the project folder and press Go. This creates the `mini_ledger` database, the
   four tables and the demo journal. From the command line: `mysql -u root -p < schema.sql`.
5. Create the config file: copy `config.example.php` to `config.php`. With a default XAMPP install
   the values are already right: host `127.0.0.1`, port `3306`, database `mini_ledger`, user
   `root`, empty password.
6. Open the app at <http://localhost/mini-ledger/public/login.php>.

### Without XAMPP

```bash
mysql -u root -p < schema.sql
cp config.example.php config.php     # then edit the credentials
php -S 127.0.0.1:8000 -t public
```

Then open <http://127.0.0.1:8000/login.php>. In production, point the web server at the `public/`
folder so `src/`, `templates/`, `tests/` and `config.php` are never reachable.

### Demo accounts

| Username | Password | Role |
| --- | --- | --- |
| `admin` | `admin123` | admin: can create accounts and post transfers |
| `viewer` | `viewer123` | viewer: read-only |

Both are demo logins for a local demo database. Replace them before any real use. All names and
amounts in `schema.sql` are invented.

## Running the tests

```bash
php tests/run_tests.php
```

The script connects with the credentials in `config.php`, creates a separate `mini_ledger_test`
database, loads `schema.sql` into it and runs the checks. It drops the database when it finishes,
so the demo data is never touched. Last lines of a passing run:

```
============================================================
38 passed, 0 failed
Test database dropped.
```

## How it works

### Money is an integer

Amounts are stored as integer minor units (piastres, cents) in a `BIGINT` column and formatted only
for display (`Money::format()`). No floating point anywhere near a balance.

### Balances are derived

`accounts` has no balance column. A balance is always `SUM(debits) - SUM(credits)` over
`ledger_entries`, so it cannot drift away from the journal. The statement page accumulates the same
lines, which is why it prints the same number.

### What a transfer does

`Ledger::transfer()` is the only way money moves:

1. Check the input: amount greater than zero, two different accounts.
2. `BEGIN`.
3. `SELECT ... FOR UPDATE` on both account rows, ordered by id so two opposite transfers cannot
   deadlock.
4. Recalculate the source balance inside the transaction. If it is too low, throw and roll back.
5. Insert the `transfers` row, then two `ledger_entries` rows: credit on the source, debit on the
   destination.
6. Read the lines back and check that there are exactly two and that debits equal credits.
7. `COMMIT`. Any exception rolls the whole transfer back.

### Sign-in and sessions

- Passwords are stored only as `password_hash()` output and checked with `password_verify()`.
- Every query uses prepared statements; no user input is concatenated into SQL.
- Output is escaped with `htmlspecialchars()` on the way out (`e()` in the templates).
- Forms carry a per-session CSRF token, checked with `hash_equals()`.
- `session_regenerate_id(true)` runs on login, and the session cookie is `HttpOnly` and `SameSite=Lax`.
- A failed sign-in returns one message for both unknown users and wrong passwords.
- `config.php` is git-ignored; only `config.example.php` is committed.

### Schema

| Table | Contents |
| --- | --- |
| `users` | username, `password_hash()` output, role (`admin` / `viewer`) |
| `accounts` | code, name, currency. No balance column |
| `transfers` | one row per money movement: reference, from, to, amount, note, who, when |
| `ledger_entries` | the journal: `debit` / `credit`, account, amount, transfer id |

The constraints do real work: foreign keys, `CHECK (amount_minor > 0)`,
`CHECK (from_account_id <> to_account_id)`, a unique transfer reference, and `ON DELETE CASCADE`
from a transfer to its lines.

## Project structure

```
mini-ledger/
├── public/                 web root: the only folder a browser reaches
│   ├── index.php           dashboard
│   ├── login.php           sign-in form
│   ├── logout.php          POST-only sign-out with CSRF check
│   ├── accounts.php        chart of accounts, create account (admin)
│   ├── transfer.php        transfer form (admin)
│   ├── statement.php       account statement
│   └── assets/style.css    the stylesheet
├── src/
│   ├── bootstrap.php       autoloading, config, helpers
│   ├── Db.php              PDO connection
│   ├── Auth.php            sessions, roles, CSRF
│   ├── Ledger.php          balances, transfers, trial balance
│   ├── Money.php           minor units and display strings
│   └── LedgerException.php business-rule errors
├── templates/              header and footer
├── docs/                   the two screenshots
├── tests/run_tests.php     the test suite
├── schema.sql              tables and demo journal
├── config.example.php      copy to config.php
└── README.md
```

## Notes

- No idempotency key on the transfer form, so a double submit posts twice. The reference is
  generated on the server, so the fix would be a form token stored with the transfer.
- No pagination. Fine for a demo journal, not for a real ledger.
- One currency per transfer, and no exchange rates.
- No audit trail beyond `created_by` and `created_at`. A production system would also add retries
  for deadlock victims.

## Author

Amgad Sabry · [github.com/Amgad-sabry1](https://github.com/Amgad-sabry1)
