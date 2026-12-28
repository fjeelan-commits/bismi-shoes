-- Payment and receipt vouchers for Bismi Shoes.
-- Run against bismi_shoes_db. Applied automatically when a payment or receipt page loads.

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

CREATE TABLE IF NOT EXISTS payment_voucher (
  id INT NOT NULL AUTO_INCREMENT,
  voucher_no VARCHAR(12) NOT NULL,
  pay_date DATE NOT NULL,
  party_type ENUM('supplier', 'expense') NOT NULL,
  supplier_id INT NULL,
  expense_id INT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pay_through ENUM('cash', 'bank') NOT NULL DEFAULT 'bank',
  particulars VARCHAR(255) NOT NULL DEFAULT '',
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_payment_voucher (voucher_no),
  KEY idx_payment_date (pay_date),
  KEY idx_payment_supplier (supplier_id),
  KEY idx_payment_expense (expense_id),
  CONSTRAINT fk_payment_supplier FOREIGN KEY (supplier_id) REFERENCES supplier_master (supp_id),
  CONSTRAINT fk_payment_expense FOREIGN KEY (expense_id) REFERENCES expense_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS receipt_voucher (
  id INT NOT NULL AUTO_INCREMENT,
  voucher_no VARCHAR(12) NOT NULL,
  receipt_date DATE NOT NULL,
  receipt_ledger_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  receive_through ENUM('cash', 'bank') NOT NULL DEFAULT 'bank',
  particulars VARCHAR(255) NOT NULL DEFAULT '',
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_receipt_voucher (voucher_no),
  KEY idx_receipt_date (receipt_date),
  KEY idx_receipt_ledger (receipt_ledger_id),
  CONSTRAINT fk_receipt_ledger FOREIGN KEY (receipt_ledger_id) REFERENCES receipt_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- supplier_master.opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00
-- Added by payment_ensure_schema when the column is missing.
