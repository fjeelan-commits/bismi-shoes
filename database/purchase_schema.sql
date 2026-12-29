-- Purchase entry tables for Bismi Shoes.
-- Run against bismi_shoes_db. Existing supplier_master and company_master stay as they are.

CREATE TABLE IF NOT EXISTS brand_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brand_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS article_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_article_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS color_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_color_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS category_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_category_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS size_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_size_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS hsn_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hsn_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tax_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_tax_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS mrp_master (
  id INT NOT NULL AUTO_INCREMENT,
  name VARCHAR(50) NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_mrp_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS addless_master (
  id INT NOT NULL AUTO_INCREMENT,
  description VARCHAR(50) NOT NULL,
  ledger_type ENUM('add', 'less') NOT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_addless_description (description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO addless_master (id, description, ledger_type)
SELECT 3, 'CGST @ 2.5%', 'add' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM addless_master WHERE id = 3 OR description = 'CGST @ 2.5%');

INSERT INTO addless_master (id, description, ledger_type)
SELECT 5, 'Discount', 'less' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM addless_master WHERE id = 5 OR description = 'Discount');

INSERT INTO addless_master (id, description, ledger_type)
SELECT 8, 'SGST @ 2.5%', 'add' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM addless_master WHERE id = 8 OR description = 'SGST @ 2.5%');

INSERT INTO addless_master (id, description, ledger_type)
SELECT 9, 'Freight Charges', 'add' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM addless_master WHERE id = 9 OR description = 'Freight Charges');

CREATE TABLE IF NOT EXISTS item_master (
  id INT NOT NULL AUTO_INCREMENT,
  barcode VARCHAR(50) NOT NULL,
  brand_id INT NOT NULL,
  product_id INT NOT NULL,
  article_id INT NOT NULL,
  color_id INT NOT NULL,
  category_id INT NOT NULL,
  size_id INT NOT NULL,
  hsn_id INT NOT NULL,
  tax_id INT NOT NULL,
  mrp_id INT NOT NULL,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  picture VARCHAR(100) NULL DEFAULT NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_item_combo (barcode, brand_id, product_id, article_id, color_id, category_id, size_id, hsn_id, tax_id, mrp_id, cost),
  KEY idx_item_barcode (barcode),
  CONSTRAINT fk_item_brand FOREIGN KEY (brand_id) REFERENCES brand_master (id),
  CONSTRAINT fk_item_product FOREIGN KEY (product_id) REFERENCES product_master (id),
  CONSTRAINT fk_item_article FOREIGN KEY (article_id) REFERENCES article_master (id),
  CONSTRAINT fk_item_color FOREIGN KEY (color_id) REFERENCES color_master (id),
  CONSTRAINT fk_item_category FOREIGN KEY (category_id) REFERENCES category_master (id),
  CONSTRAINT fk_item_size FOREIGN KEY (size_id) REFERENCES size_master (id),
  CONSTRAINT fk_item_hsn FOREIGN KEY (hsn_id) REFERENCES hsn_master (id),
  CONSTRAINT fk_item_tax FOREIGN KEY (tax_id) REFERENCES tax_master (id),
  CONSTRAINT fk_item_mrp FOREIGN KEY (mrp_id) REFERENCES mrp_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Item picture (file name inside uploads/items) for databases created before this column existed.
ALTER TABLE item_master ADD COLUMN IF NOT EXISTS picture VARCHAR(100) NULL DEFAULT NULL AFTER cost;

CREATE TABLE IF NOT EXISTS purchase_header (
  id INT NOT NULL AUTO_INCREMENT,
  grn VARCHAR(12) NOT NULL,
  grn_date DATE NOT NULL,
  supplier_id INT NOT NULL,
  invoice_no VARCHAR(50) NOT NULL,
  invoice_date DATE NOT NULL,
  invoice_amount DECIMAL(12,2) NOT NULL,
  total_qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_deduction DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_addon DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  net_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_purchase_grn (grn),
  KEY idx_purchase_date (grn_date),
  KEY idx_purchase_supplier (supplier_id),
  CONSTRAINT fk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES supplier_master (supp_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_addless (
  id INT NOT NULL AUTO_INCREMENT,
  purchase_id INT NOT NULL,
  sno INT NOT NULL,
  addless_id INT NOT NULL,
  add_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  less_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_paddless_purchase (purchase_id),
  CONSTRAINT fk_paddless_header FOREIGN KEY (purchase_id) REFERENCES purchase_header (id) ON DELETE CASCADE,
  CONSTRAINT fk_paddless_ledger FOREIGN KEY (addless_id) REFERENCES addless_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS purchase_items (
  id INT NOT NULL AUTO_INCREMENT,
  purchase_id INT NOT NULL,
  sno INT NOT NULL,
  item_id INT NOT NULL,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_pitems_purchase (purchase_id),
  KEY idx_pitems_item (item_id),
  CONSTRAINT fk_pitems_header FOREIGN KEY (purchase_id) REFERENCES purchase_header (id) ON DELETE CASCADE,
  CONSTRAINT fk_pitems_item FOREIGN KEY (item_id) REFERENCES item_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stock (
  item_id INT NOT NULL,
  qty_on_hand DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (item_id),
  CONSTRAINT fk_stock_item FOREIGN KEY (item_id) REFERENCES item_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
