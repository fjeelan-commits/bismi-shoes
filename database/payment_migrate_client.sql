-- Client database migration: single-party payment_voucher -> header + lines.
-- Target shape is database/payment_schema.sql.
--
-- Run ONCE against the existing client database AFTER a full backup.
-- This script keeps original voucher ids, numbers, dates, amounts, parties, and particulars.
-- Do not DROP payment_voucher or receipt_voucher.
-- Do not paste the new CREATE TABLE payment_voucher over the live table.
-- Do not drop party columns before the INSERT into payment_voucher_lines.
--
-- Requires the original payment tables:
--   payment_voucher (with party_type, supplier_id, expense_id, particulars)
--   receipt_voucher
--   supplier_master, expense_master, receipt_master
--
-- After this script succeeds, deploy the updated PHP/JS pages.
-- If a statement fails because the object already exists, skip only that statement
-- and continue with the rest. Do not skip the copy step.

-- ---------------------------------------------------------------------------
-- 1. New tables
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS bank_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  account_no VARCHAR(20) NOT NULL DEFAULT '',
  ifsc VARCHAR(15) NOT NULL DEFAULT '',
  opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bank_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS payment_voucher_lines (
  id INT NOT NULL AUTO_INCREMENT,
  payment_id INT NOT NULL,
  sno INT NOT NULL,
  party_type ENUM('supplier', 'expense') NOT NULL,
  supplier_id INT NULL,
  expense_id INT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  particulars VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY (id),
  KEY idx_plines_payment (payment_id),
  KEY idx_plines_supplier (supplier_id),
  KEY idx_plines_expense (expense_id),
  CONSTRAINT fk_plines_header FOREIGN KEY (payment_id) REFERENCES payment_voucher (id) ON DELETE CASCADE,
  CONSTRAINT fk_plines_supplier FOREIGN KEY (supplier_id) REFERENCES supplier_master (supp_id),
  CONSTRAINT fk_plines_expense FOREIGN KEY (expense_id) REFERENCES expense_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 2. Add bank_id to existing payment and receipt headers (rows stay)
-- ---------------------------------------------------------------------------

ALTER TABLE payment_voucher
  ADD COLUMN IF NOT EXISTS bank_id INT NULL AFTER pay_through;

ALTER TABLE receipt_voucher
  ADD COLUMN IF NOT EXISTS bank_id INT NULL AFTER receive_through;

ALTER TABLE payment_voucher
  ADD KEY idx_payment_bank (bank_id);

ALTER TABLE receipt_voucher
  ADD KEY idx_receipt_bank (bank_id);

ALTER TABLE payment_voucher
  ADD CONSTRAINT fk_payment_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id);

ALTER TABLE receipt_voucher
  ADD CONSTRAINT fk_receipt_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id);

-- ---------------------------------------------------------------------------
-- 3. Seed one default bank if Bank Master is empty
-- ---------------------------------------------------------------------------

INSERT INTO bank_master (name, opening_balance, is_default)
SELECT 'Bank', 0.00, 1
FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM bank_master);

UPDATE bank_master
SET is_default = 1
WHERE id = (SELECT id FROM (SELECT MIN(id) AS id FROM bank_master) first_bank)
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM bank_master WHERE is_default = 1) defaults);

-- ---------------------------------------------------------------------------
-- 4. Copy existing one-party payment rows into lines (header ids unchanged)
--    Run this BEFORE dropping party columns.
-- ---------------------------------------------------------------------------

INSERT INTO payment_voucher_lines (payment_id, sno, party_type, supplier_id, expense_id, amount, particulars)
SELECT v.id, 1, v.party_type, v.supplier_id, v.expense_id, v.amount, v.particulars
FROM payment_voucher v
WHERE NOT EXISTS (
  SELECT 1 FROM payment_voucher_lines l WHERE l.payment_id = v.id
);

-- ---------------------------------------------------------------------------
-- 5. Point old bank payments and bank receipts at the default bank
--    Cash rows keep bank_id NULL
-- ---------------------------------------------------------------------------

SET @default_bank_id := (
  SELECT id FROM bank_master WHERE is_default = 1 ORDER BY id LIMIT 1
);

UPDATE payment_voucher
SET bank_id = @default_bank_id
WHERE pay_through = 'bank' AND (bank_id IS NULL OR bank_id = 0);

UPDATE receipt_voucher
SET bank_id = @default_bank_id
WHERE receive_through = 'bank' AND (bank_id IS NULL OR bank_id = 0);

UPDATE payment_voucher SET bank_id = NULL WHERE pay_through = 'cash';
UPDATE receipt_voucher SET bank_id = NULL WHERE receive_through = 'cash';

-- ---------------------------------------------------------------------------
-- 6. Drop old payment constraints and party columns AFTER the copy
-- ---------------------------------------------------------------------------

ALTER TABLE payment_voucher DROP FOREIGN KEY fk_payment_supplier;
ALTER TABLE payment_voucher DROP FOREIGN KEY fk_payment_expense;
ALTER TABLE payment_voucher DROP INDEX idx_payment_supplier;
ALTER TABLE payment_voucher DROP INDEX idx_payment_expense;

ALTER TABLE payment_voucher
  DROP COLUMN IF EXISTS party_type,
  DROP COLUMN IF EXISTS supplier_id,
  DROP COLUMN IF EXISTS expense_id,
  DROP COLUMN IF EXISTS particulars;

-- ---------------------------------------------------------------------------
-- 7. Verification
--    payment_headers must equal payment_lines for migrated one-party vouchers.
--    The two bank-missing SELECTs must return no rows.
--    Old party columns must be gone from payment_voucher.
-- ---------------------------------------------------------------------------

SELECT
  (SELECT COUNT(*) FROM payment_voucher) AS payment_headers,
  (SELECT COUNT(*) FROM payment_voucher_lines) AS payment_lines;

SELECT v.id, v.voucher_no, v.pay_date, v.amount AS header_amount, l.amount AS line_amount,
       l.party_type, l.supplier_id, l.expense_id, l.particulars
FROM payment_voucher v
JOIN payment_voucher_lines l ON l.payment_id = v.id
ORDER BY v.id, l.sno;

SELECT COUNT(*) AS receipt_count FROM receipt_voucher;

SELECT id, voucher_no, pay_through, bank_id
FROM payment_voucher
WHERE pay_through = 'bank' AND (bank_id IS NULL OR bank_id = 0);

SELECT id, voucher_no, receive_through, bank_id
FROM receipt_voucher
WHERE receive_through = 'bank' AND (bank_id IS NULL OR bank_id = 0);

SHOW COLUMNS FROM payment_voucher;
SHOW COLUMNS FROM receipt_voucher;
SHOW COLUMNS FROM payment_voucher_lines;
SELECT id, name, opening_balance, is_default FROM bank_master;
