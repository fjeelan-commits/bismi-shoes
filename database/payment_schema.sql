-- Payment and receipt vouchers for Bismi Shoes.
-- Run against bismi_shoes_db. Applied automatically when a payment, receipt, or bank page loads.
-- Existing single-party payment_voucher rows are migrated to payment_voucher_lines by payment_ensure_schema.
-- For a live client database that still has the old payment_voucher party columns, run
-- database/payment_migrate_client.sql after a full backup. Do not paste this file over those tables.

CREATE TABLE IF NOT EXISTS expense_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_expense_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS receipt_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

CREATE TABLE IF NOT EXISTS payment_voucher (
  id INT NOT NULL AUTO_INCREMENT,
  voucher_no VARCHAR(12) NOT NULL,
  pay_date DATE NOT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pay_through ENUM('cash', 'bank') NOT NULL DEFAULT 'bank',
  bank_id INT NULL,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_voucher (voucher_no),
  KEY idx_payment_date (pay_date),
  KEY idx_payment_bank (bank_id),
  CONSTRAINT fk_payment_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id)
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

CREATE TABLE IF NOT EXISTS receipt_voucher (
  id INT NOT NULL AUTO_INCREMENT,
  voucher_no VARCHAR(12) NOT NULL,
  receipt_date DATE NOT NULL,
  receipt_ledger_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  receive_through ENUM('cash', 'bank') NOT NULL DEFAULT 'bank',
  bank_id INT NULL,
  particulars VARCHAR(255) NOT NULL DEFAULT '',
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_voucher (voucher_no),
  KEY idx_receipt_date (receipt_date),
  KEY idx_receipt_ledger (receipt_ledger_id),
  KEY idx_receipt_bank (bank_id),
  CONSTRAINT fk_receipt_ledger FOREIGN KEY (receipt_ledger_id) REFERENCES receipt_master (id),
  CONSTRAINT fk_receipt_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- supplier_master.opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00
-- Added by payment_ensure_schema when the column is missing.
