-- =====================================================================
-- Mini Ledger - MySQL schema and demo data
--
-- Import with:
--   mysql -u root -p < schema.sql
-- or paste the whole file into phpMyAdmin (XAMPP) and run it.
--
-- The script creates the database, the four tables and a small demo
-- journal. Every demo balance comes from double-entry lines, so the
-- trial balance is balanced from the first row.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS mini_ledger CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mini_ledger;

DROP TABLE IF EXISTS ledger_entries;
DROP TABLE IF EXISTS transfers;
DROP TABLE IF EXISTS accounts;
DROP TABLE IF EXISTS users;

-- ---------------------------------------------------------------------
-- Users: password_hash() output only, never plain passwords.
-- Roles: admin (can create accounts and move money) / viewer (read-only).
-- ---------------------------------------------------------------------
CREATE TABLE users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    username      VARCHAR(50)  NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('admin', 'viewer') NOT NULL DEFAULT 'viewer',
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_username (username)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Chart of accounts. No balance column on purpose: a balance is always
-- SUM(debits) - SUM(credits) over ledger_entries, so it cannot drift.
-- ---------------------------------------------------------------------
CREATE TABLE accounts (
    id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code       VARCHAR(20)  NOT NULL,
    name       VARCHAR(100) NOT NULL,
    currency   CHAR(3)      NOT NULL DEFAULT 'EGP',
    is_active  TINYINT(1)   NOT NULL DEFAULT 1,
    created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_accounts_code (code)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Transfer header. One row per money movement, unique reference so the
-- same movement can never be posted twice by accident.
-- Amounts are integer minor units (piastres / cents): no floating point.
-- ---------------------------------------------------------------------
CREATE TABLE transfers (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reference       VARCHAR(32)  NOT NULL,
    from_account_id INT UNSIGNED NOT NULL,
    to_account_id   INT UNSIGNED NOT NULL,
    amount_minor    BIGINT       NOT NULL,
    note            VARCHAR(255) DEFAULT NULL,
    created_by      INT UNSIGNED NOT NULL,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transfers_reference (reference),
    KEY idx_transfers_created_at (created_at),
    KEY idx_transfers_from (from_account_id),
    KEY idx_transfers_to (to_account_id),
    CONSTRAINT fk_transfers_from  FOREIGN KEY (from_account_id) REFERENCES accounts (id),
    CONSTRAINT fk_transfers_to    FOREIGN KEY (to_account_id)   REFERENCES accounts (id),
    CONSTRAINT fk_transfers_user  FOREIGN KEY (created_by)      REFERENCES users (id),
    CONSTRAINT chk_transfers_amount  CHECK (amount_minor > 0),
    CONSTRAINT chk_transfers_distinct CHECK (from_account_id <> to_account_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- Journal lines. Each transfer writes exactly two rows: a credit on the
-- source account and a debit on the destination account, same amount.
-- ---------------------------------------------------------------------
CREATE TABLE ledger_entries (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_id  BIGINT UNSIGNED NOT NULL,
    account_id   INT UNSIGNED    NOT NULL,
    entry_type   ENUM('debit', 'credit') NOT NULL,
    amount_minor BIGINT          NOT NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_entries_account (account_id),
    KEY idx_entries_transfer (transfer_id),
    CONSTRAINT fk_entries_transfer FOREIGN KEY (transfer_id) REFERENCES transfers (id) ON DELETE CASCADE,
    CONSTRAINT fk_entries_account  FOREIGN KEY (account_id)  REFERENCES accounts (id),
    CONSTRAINT chk_entries_amount  CHECK (amount_minor > 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- =====================================================================
-- Demo data (no real customer data, no real credentials)
--
-- Demo logins, both created with password_hash(PASSWORD_DEFAULT):
--   admin  / admin123    (role admin)
--   viewer / viewer123   (role viewer)
-- =====================================================================
INSERT INTO users (id, username, password_hash, role) VALUES
    (1, 'admin',  '$2y$12$RwvZ0cK9F4vebtG.L77r3uMz6WIFp5ySG4eI5iEzlU/WdNzCxkPEW', 'admin'),
    (2, 'viewer', '$2y$12$OWvnglkyZ5SgUu5JuoYpeu7mzLScc4lFQxp.htr7papwDGgbhZnta', 'viewer');

INSERT INTO accounts (id, code, name, currency) VALUES
    (1, '1000', 'Cash on Hand', 'EGP'),
    (2, '1010', 'Bank - Current Account', 'EGP'),
    (3, '1020', 'Bank - Savings', 'EGP'),
    (4, '3000', 'Opening Balance Equity', 'EGP');

INSERT INTO transfers (id, reference, from_account_id, to_account_id, amount_minor, note, created_by, created_at) VALUES
    (1, 'TRF-20261101-OPEN1', 4, 1,  5000000, 'Opening balance - cash on hand',    1, '2026-11-01 09:00:00'),
    (2, 'TRF-20261101-OPEN2', 4, 2, 25000000, 'Opening balance - current account', 1, '2026-11-01 09:00:00'),
    (3, 'TRF-20261101-OPEN3', 4, 3,  7500000, 'Opening balance - savings',         1, '2026-11-01 09:00:00'),
    (4, 'TRF-20261110-0001',  2, 1,  1250000, 'Cash withdrawal for branch expenses', 1, '2026-11-10 11:20:00'),
    (5, 'TRF-20261115-0002',  1, 2,   320000, 'Cash deposit',                      1, '2026-11-15 16:05:00'),
    (6, 'TRF-20261120-0003',  2, 3,  2000000, 'Monthly savings transfer',          1, '2026-11-20 10:00:00'),
    (7, 'TRF-20261201-0004',  3, 2,   500000, 'Savings withdrawal',                1, '2026-12-01 09:45:00'),
    (8, 'TRF-20261205-0005',  1, 2,   175050, 'Petty cash top-up',                 1, '2026-12-05 14:30:00');

INSERT INTO ledger_entries (transfer_id, account_id, entry_type, amount_minor, created_at) VALUES
    (1, 4, 'credit',  5000000, '2026-11-01 09:00:00'),
    (1, 1, 'debit',   5000000, '2026-11-01 09:00:00'),
    (2, 4, 'credit', 25000000, '2026-11-01 09:00:00'),
    (2, 2, 'debit',  25000000, '2026-11-01 09:00:00'),
    (3, 4, 'credit',  7500000, '2026-11-01 09:00:00'),
    (3, 3, 'debit',   7500000, '2026-11-01 09:00:00'),
    (4, 2, 'credit',  1250000, '2026-11-10 11:20:00'),
    (4, 1, 'debit',   1250000, '2026-11-10 11:20:00'),
    (5, 1, 'credit',   320000, '2026-11-15 16:05:00'),
    (5, 2, 'debit',    320000, '2026-11-15 16:05:00'),
    (6, 2, 'credit',  2000000, '2026-11-20 10:00:00'),
    (6, 3, 'debit',   2000000, '2026-11-20 10:00:00'),
    (7, 3, 'credit',   500000, '2026-12-01 09:45:00'),
    (7, 2, 'debit',    500000, '2026-12-01 09:45:00'),
    (8, 1, 'credit',   175050, '2026-12-05 14:30:00'),
    (8, 2, 'debit',    175050, '2026-12-05 14:30:00');
