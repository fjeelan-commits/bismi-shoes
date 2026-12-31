-- Purchase return tables for Bismi Shoes.
-- Run against bismi_shoes_db. Purchase tables, item master and stock stay as they are.

CREATE TABLE IF NOT EXISTS purchase_return_header (
  id INT NOT NULL AUTO_INCREMENT,
  return_no VARCHAR(12) NOT NULL,
  return_date DATE NOT NULL,
  supplier_id INT NOT NULL,
  debit_note_no VARCHAR(50) NULL,
  debit_note_date DATE NULL,
  total_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_addon DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_preturn_no (return_no),
  KEY idx_preturn_date (return_date),
  KEY idx_preturn_supplier (supplier_id),
  CONSTRAINT fk_preturn_supplier FOREIGN KEY (supplier_id) REFERENCES supplier_master (supp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_return_items (
  id INT NOT NULL AUTO_INCREMENT,
  return_id INT NOT NULL,
  sno INT NOT NULL,
  item_id INT NOT NULL,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_pritems_return (return_id),
  KEY idx_pritems_item (item_id),
  CONSTRAINT fk_pritems_header FOREIGN KEY (return_id) REFERENCES purchase_return_header (id) ON DELETE CASCADE,
  CONSTRAINT fk_pritems_item FOREIGN KEY (item_id) REFERENCES item_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_return_addless (
  id INT NOT NULL AUTO_INCREMENT,
  return_id INT NOT NULL,
  sno INT NOT NULL,
  addless_id INT NOT NULL,
  add_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  less_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_praddless_return (return_id),
  CONSTRAINT fk_praddless_header FOREIGN KEY (return_id) REFERENCES purchase_return_header (id) ON DELETE CASCADE,
  CONSTRAINT fk_praddless_ledger FOREIGN KEY (addless_id) REFERENCES addless_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
