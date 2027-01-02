-- Sales billing for Bismi Shoes.
-- Run against bismi_shoes_db. Purchase tables and stock stay as they are.

CREATE TABLE IF NOT EXISTS customer_master (
  cust_id INT NOT NULL AUTO_INCREMENT,
  customer_name VARCHAR(50) NOT NULL,
  address1 VARCHAR(30) NULL,
  address2 VARCHAR(30) NULL,
  address3 VARCHAR(30) NULL,
  city VARCHAR(20) NULL,
  state VARCHAR(30) NULL,
  pincode VARCHAR(6) NULL,
  contact VARCHAR(25) NULL,
  email VARCHAR(50) NULL,
  gst VARCHAR(15) NULL,
  bank_name VARCHAR(50) NULL,
  bank_account VARCHAR(20) NULL,
  bank_ifsc VARCHAR(15) NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (cust_id),
  UNIQUE KEY uq_customer_name (customer_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO customer_master (customer_name, city, state)
SELECT 'Cash', 'Chennai', 'Tamil Nadu' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM customer_master WHERE customer_name = 'Cash');

CREATE TABLE IF NOT EXISTS salesman_master (
  id INT NOT NULL AUTO_INCREMENT,
  salesman_name VARCHAR(50) NOT NULL,
  contact VARCHAR(25) NULL,
  crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_salesman_name (salesman_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_header (
  id INT NOT NULL AUTO_INCREMENT,
  bill_no VARCHAR(12) NOT NULL,
  bill_date DATE NOT NULL,
  customer_id INT NOT NULL,
  salesman_id INT NOT NULL,
  print_bill TINYINT(1) NOT NULL DEFAULT 1,
  sale_discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  sale_discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sale_others DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sale_gross DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sale_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  return_discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  return_discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  return_others DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  return_gross DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  return_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  bill_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sales_bill (bill_no),
  KEY idx_sales_date (bill_date),
  KEY idx_sales_customer (customer_id),
  KEY idx_sales_salesman (salesman_id),
  CONSTRAINT fk_sales_customer FOREIGN KEY (customer_id) REFERENCES customer_master (cust_id),
  CONSTRAINT fk_sales_salesman FOREIGN KEY (salesman_id) REFERENCES salesman_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_lines (
  id INT NOT NULL AUTO_INCREMENT,
  sales_id INT NOT NULL,
  line_type ENUM('sale', 'return') NOT NULL,
  sno INT NOT NULL,
  item_id INT NOT NULL,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  land_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_share DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  taxable DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax_name VARCHAR(50) NOT NULL DEFAULT '',
  tax_rate DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  igst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  cgst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  sgst DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  profit_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  profit_percent DECIMAL(8,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_slines_sales (sales_id),
  KEY idx_slines_item (item_id),
  CONSTRAINT fk_slines_header FOREIGN KEY (sales_id) REFERENCES sales_header (id) ON DELETE CASCADE,
  CONSTRAINT fk_slines_item FOREIGN KEY (item_id) REFERENCES item_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_payments (
  id INT NOT NULL AUTO_INCREMENT,
  sales_id INT NOT NULL,
  pay_mode ENUM('cash', 'card', 'upi') NOT NULL,
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sales_pay (sales_id, pay_mode),
  CONSTRAINT fk_spay_header FOREIGN KEY (sales_id) REFERENCES sales_header (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_hold (
  id INT NOT NULL AUTO_INCREMENT,
  customer_id INT NOT NULL,
  salesman_id INT NOT NULL,
  print_bill TINYINT(1) NOT NULL DEFAULT 1,
  sale_discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  sale_others DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  return_discount_percent DECIMAL(6,2) NOT NULL DEFAULT 0.00,
  return_others DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pay_cash DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pay_card DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  pay_upi DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  bill_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  qty_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  upd_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_hold_customer (customer_id),
  KEY idx_hold_salesman (salesman_id),
  CONSTRAINT fk_hold_customer FOREIGN KEY (customer_id) REFERENCES customer_master (cust_id),
  CONSTRAINT fk_hold_salesman FOREIGN KEY (salesman_id) REFERENCES salesman_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sales_hold_lines (
  id INT NOT NULL AUTO_INCREMENT,
  hold_id INT NOT NULL,
  line_type ENUM('sale', 'return') NOT NULL,
  sno INT NOT NULL,
  item_id INT NOT NULL,
  selling_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  land_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  qty DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (id),
  KEY idx_hlines_hold (hold_id),
  KEY idx_hlines_item (item_id),
  CONSTRAINT fk_hlines_hold FOREIGN KEY (hold_id) REFERENCES sales_hold (id) ON DELETE CASCADE,
  CONSTRAINT fk_hlines_item FOREIGN KEY (item_id) REFERENCES item_master (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS daily_cash_close (
  id INT NOT NULL AUTO_INCREMENT,
  cash_date DATE NOT NULL,
  counted_cash DECIMAL(12,2) NULL,
  opening_cash DECIMAL(12,2) NULL,
  crt_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  upd_date DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_daily_cash_date (cash_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
