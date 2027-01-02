<?php

require_once DIR_URL . "includes/purchase_lib.php";

function payment_h($value) {
    return purchase_h($value);
}

function payment_has_column($con, $table, $column) {
    $safeTable = str_replace("`", "", $table);
    $safeColumn = $con->real_escape_string($column);
    $result = $con->query("SHOW COLUMNS FROM `$safeTable` LIKE '$safeColumn'");
    return $result && $result->num_rows > 0;
}

function payment_has_index($con, $table, $index) {
    $safeTable = $con->real_escape_string($table);
    $safeIndex = $con->real_escape_string($index);
    $result = $con->query("SHOW INDEX FROM `$safeTable` WHERE Key_name = '$safeIndex'");
    return $result && $result->num_rows > 0;
}

function payment_drop_fk_if_exists($con, $table, $name) {
    $safeTable = $con->real_escape_string($table);
    $safeName = $con->real_escape_string($name);
    $result = $con->query("SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$safeTable' AND CONSTRAINT_NAME = '$safeName' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
    if ($result && $result->num_rows > 0) {
        return $con->query("ALTER TABLE `$safeTable` DROP FOREIGN KEY `$safeName`");
    }
    return true;
}

function payment_ensure_schema($con) {
    $statements = array(
        "CREATE TABLE IF NOT EXISTS expense_master (
          id INT NOT NULL AUTO_INCREMENT,
          name VARCHAR(50) NOT NULL,
          crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_expense_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS receipt_master (
          id INT NOT NULL AUTO_INCREMENT,
          name VARCHAR(50) NOT NULL,
          crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_receipt_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS bank_master (
          id INT NOT NULL AUTO_INCREMENT,
          name VARCHAR(50) NOT NULL,
          account_no VARCHAR(20) NOT NULL DEFAULT '',
          ifsc VARCHAR(15) NOT NULL DEFAULT '',
          opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00,
          is_default TINYINT(1) NOT NULL DEFAULT 0,
          crt_date DATE NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          UNIQUE KEY uq_bank_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS payment_voucher (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS payment_voucher_lines (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS receipt_voucher (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    foreach ($statements as $sql) {
        if (!$con->query($sql)) {
            return $con->error;
        }
    }

    if (!payment_has_column($con, "supplier_master", "opening_balance")) {
        if (!$con->query("ALTER TABLE supplier_master ADD COLUMN opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00")) {
            return $con->error;
        }
    }

    if (!payment_has_column($con, "payment_voucher", "bank_id")) {
        if (!$con->query("ALTER TABLE payment_voucher ADD COLUMN bank_id INT NULL AFTER pay_through")) {
            return $con->error;
        }
    }
    if (!payment_has_index($con, "payment_voucher", "idx_payment_bank")) {
        if (!$con->query("ALTER TABLE payment_voucher ADD KEY idx_payment_bank (bank_id)")) {
            return $con->error;
        }
    }
    payment_drop_fk_if_exists($con, "payment_voucher", "fk_payment_bank");
    if (!$con->query("ALTER TABLE payment_voucher ADD CONSTRAINT fk_payment_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id)")) {
        if (strpos($con->error, "Duplicate") === false && strpos($con->error, "already exists") === false) {
            return $con->error;
        }
    }

    if (!payment_has_column($con, "receipt_voucher", "bank_id")) {
        if (!$con->query("ALTER TABLE receipt_voucher ADD COLUMN bank_id INT NULL AFTER receive_through")) {
            return $con->error;
        }
    }
    if (!payment_has_index($con, "receipt_voucher", "idx_receipt_bank")) {
        if (!$con->query("ALTER TABLE receipt_voucher ADD KEY idx_receipt_bank (bank_id)")) {
            return $con->error;
        }
    }
    payment_drop_fk_if_exists($con, "receipt_voucher", "fk_receipt_bank");
    if (!$con->query("ALTER TABLE receipt_voucher ADD CONSTRAINT fk_receipt_bank FOREIGN KEY (bank_id) REFERENCES bank_master (id)")) {
        if (strpos($con->error, "Duplicate") === false && strpos($con->error, "already exists") === false) {
            return $con->error;
        }
    }

    if (payment_has_column($con, "payment_voucher", "party_type")) {
        $migrate = $con->query("INSERT INTO payment_voucher_lines (payment_id, sno, party_type, supplier_id, expense_id, amount, particulars)
            SELECT v.id, 1, v.party_type, v.supplier_id, v.expense_id, v.amount, v.particulars
            FROM payment_voucher v
            WHERE NOT EXISTS (SELECT 1 FROM payment_voucher_lines l WHERE l.payment_id = v.id)");
        if (!$migrate) {
            return $con->error;
        }
        payment_drop_fk_if_exists($con, "payment_voucher", "fk_payment_supplier");
        payment_drop_fk_if_exists($con, "payment_voucher", "fk_payment_expense");
        if (payment_has_index($con, "payment_voucher", "idx_payment_supplier")) {
            $con->query("ALTER TABLE payment_voucher DROP INDEX idx_payment_supplier");
        }
        if (payment_has_index($con, "payment_voucher", "idx_payment_expense")) {
            $con->query("ALTER TABLE payment_voucher DROP INDEX idx_payment_expense");
        }
        if (!$con->query("ALTER TABLE payment_voucher DROP COLUMN party_type, DROP COLUMN supplier_id, DROP COLUMN expense_id, DROP COLUMN particulars")) {
            return $con->error;
        }
    }

    payment_seed_names($con, "expense_master", array("Rent", "Salary", "Printing and Stationary", "Bank Charges"));
    payment_seed_names($con, "receipt_master", array("Capital", "Cash", "Bank", "Loan"));
    payment_seed_default_bank($con);

    $defaultId = payment_default_bank_id($con);
    if ($defaultId > 0) {
        $stmt = $con->prepare("UPDATE payment_voucher SET bank_id = ? WHERE pay_through = 'bank' AND (bank_id IS NULL OR bank_id = 0)");
        $stmt->bind_param("i", $defaultId);
        if (!$stmt->execute()) {
            return $con->error;
        }
        $stmt = $con->prepare("UPDATE receipt_voucher SET bank_id = ? WHERE receive_through = 'bank' AND (bank_id IS NULL OR bank_id = 0)");
        $stmt->bind_param("i", $defaultId);
        if (!$stmt->execute()) {
            return $con->error;
        }
        $con->query("UPDATE payment_voucher SET bank_id = NULL WHERE pay_through = 'cash'");
        $con->query("UPDATE receipt_voucher SET bank_id = NULL WHERE receive_through = 'cash'");
    }

    return "";
}

function payment_seed_names($con, $table, $names) {
    $count = $con->query("SELECT COUNT(*) AS c FROM `$table`");
    $row = $count ? $count->fetch_assoc() : null;
    if (!$row || (int) $row["c"] > 0) {
        return;
    }
    $stmt = $con->prepare("INSERT INTO `$table` (name) VALUES (?)");
    foreach ($names as $name) {
        $stmt->bind_param("s", $name);
        $stmt->execute();
    }
}

function payment_seed_default_bank($con) {
    $count = $con->query("SELECT COUNT(*) AS c FROM bank_master");
    $row = $count ? $count->fetch_assoc() : null;
    if ($row && (int) $row["c"] > 0) {
        $defaults = $con->query("SELECT COUNT(*) AS c FROM bank_master WHERE is_default = 1");
        $defaultRow = $defaults ? $defaults->fetch_assoc() : null;
        if (!$defaultRow || (int) $defaultRow["c"] === 0) {
            $con->query("UPDATE bank_master SET is_default = 1 ORDER BY id LIMIT 1");
        }
        return;
    }
    $con->query("INSERT INTO bank_master (name, opening_balance, is_default) VALUES ('Bank', 0.00, 1)");
}

function payment_fy_bounds($onDate = "") {
    $stamp = $onDate !== "" ? strtotime($onDate) : time();
    if ($stamp === false) {
        $stamp = time();
    }
    $year = (int) date("Y", $stamp);
    $month = (int) date("n", $stamp);
    if ($month < 4) {
        $year--;
    }
    return array($year . "-04-01", ($year + 1) . "-03-31");
}

function payment_fy_year($onDate = "") {
    $bounds = payment_fy_bounds($onDate);
    return substr($bounds[0], 0, 4);
}

function payment_valid_date($value) {
    $value = trim((string) $value);
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $value)) {
        return "";
    }
    $parts = explode("-", $value);
    if (!checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0])) {
        return "";
    }
    return $value;
}

function payment_show_date($value) {
    $stamp = strtotime((string) $value);
    if ($stamp === false) {
        return "";
    }
    return date("d-M-Y", $stamp);
}

function payment_money_label($value) {
    if ($value === "" || $value === null) {
        return "";
    }
    return number_format((float) $value, 2, ".", "");
}

function payment_scalar($con, $sql, $types, $params) {
    $stmt = $con->prepare($sql);
    if (!$stmt) {
        return 0.0;
    }
    purchase_bind($stmt, $types, $params);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return 0.0;
    }
    $values = array_values($row);
    return (float) $values[0];
}

function payment_next_no($con, $table, $forUpdate, $onDate = "") {
    $lock = $forUpdate ? " FOR UPDATE" : "";
    if ($table === "receipt_voucher") {
        $prefix = "REC";
        $stmt = $con->prepare("SELECT voucher_no FROM receipt_voucher WHERE voucher_no LIKE ? ORDER BY voucher_no DESC LIMIT 1" . $lock);
        $like = $prefix . "%";
        $stmt->bind_param("s", $like);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $seq = 0;
        if ($row && strlen($row["voucher_no"]) > 3) {
            $seq = (int) substr($row["voucher_no"], 3);
        }
        $seq++;
        return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
    }

    $prefix = payment_fy_year($onDate);
    $stmt = $con->prepare("SELECT voucher_no FROM payment_voucher WHERE voucher_no LIKE ? AND CHAR_LENGTH(voucher_no) = 10 ORDER BY voucher_no DESC LIMIT 1" . $lock);
    $like = $prefix . "%";
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["voucher_no"]) === 10) {
        $seq = (int) substr($row["voucher_no"], 4);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function payment_banks($con) {
    $rows = array();
    $result = $con->query("SELECT id, name, account_no, ifsc, opening_balance, is_default FROM bank_master ORDER BY name");
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
    }
    return $rows;
}

function payment_bank($con, $bankId) {
    if ($bankId <= 0) {
        return null;
    }
    $stmt = $con->prepare("SELECT id, name, account_no, ifsc, opening_balance, is_default FROM bank_master WHERE id = ?");
    $stmt->bind_param("i", $bankId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function payment_default_bank_id($con) {
    $result = $con->query("SELECT id FROM bank_master WHERE is_default = 1 ORDER BY id LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    if ($row) {
        return (int) $row["id"];
    }
    $result = $con->query("SELECT id FROM bank_master ORDER BY id LIMIT 1");
    $row = $result ? $result->fetch_assoc() : null;
    return $row ? (int) $row["id"] : 0;
}

function payment_mode_value($through, $bankId) {
    if ($through === "cash") {
        return "cash";
    }
    return $bankId > 0 ? "bank:" . (int) $bankId : "cash";
}

function payment_parse_mode($value) {
    $value = trim((string) $value);
    if ($value === "cash") {
        return array("through" => "cash", "bank_id" => 0);
    }
    if (preg_match("/^bank:(\d+)$/", $value, $match)) {
        return array("through" => "bank", "bank_id" => (int) $match[1]);
    }
    return array("through" => "", "bank_id" => 0);
}

function payment_mode_label($through, $bankName) {
    if ($through === "cash") {
        return "Cash";
    }
    $bankName = trim((string) $bankName);
    return $bankName !== "" ? $bankName : "Bank";
}

function payment_as_of_date($onDate) {
    $date = payment_valid_date($onDate);
    return $date !== "" ? $date : date("Y-m-d");
}

function payment_cash_balance($con, $onDate, $excludePaymentId = 0, $excludeReceiptId = 0) {
    $date = payment_as_of_date($onDate);
    $cashIn = payment_scalar(
        $con,
        "SELECT COALESCE(SUM(p.amount), 0) FROM sales_payments p JOIN sales_header h ON h.id = p.sales_id WHERE p.pay_mode = 'cash' AND h.bill_date <= ?",
        "s",
        array($date)
    );

    $receiptSql = "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receive_through = 'cash' AND receipt_date <= ?";
    $receiptTypes = "s";
    $receiptParams = array($date);
    if ($excludeReceiptId > 0) {
        $receiptSql .= " AND id <> ?";
        $receiptTypes .= "i";
        $receiptParams[] = $excludeReceiptId;
    }
    $cashIn += payment_scalar($con, $receiptSql, $receiptTypes, $receiptParams);

    $paySql = "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE pay_through = 'cash' AND pay_date <= ?";
    $payTypes = "s";
    $payParams = array($date);
    if ($excludePaymentId > 0) {
        $paySql .= " AND id <> ?";
        $payTypes .= "i";
        $payParams[] = $excludePaymentId;
    }
    $cashOut = payment_scalar($con, $paySql, $payTypes, $payParams);

    return number_format(round($cashIn - $cashOut, 2), 2, ".", "");
}

function payment_bank_balance($con, $bankId, $onDate, $excludePaymentId = 0, $excludeReceiptId = 0) {
    $bank = payment_bank($con, $bankId);
    if (!$bank) {
        return "0.00";
    }
    $date = payment_as_of_date($onDate);
    $balance = (float) $bank["opening_balance"];

    if ((int) $bank["is_default"] === 1) {
        $balance += payment_scalar(
            $con,
            "SELECT COALESCE(SUM(p.amount), 0) FROM sales_payments p JOIN sales_header h ON h.id = p.sales_id WHERE p.pay_mode IN ('card', 'upi') AND h.bill_date <= ?",
            "s",
            array($date)
        );
    }

    $receiptSql = "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receive_through = 'bank' AND bank_id = ? AND receipt_date <= ?";
    $receiptTypes = "is";
    $receiptParams = array($bankId, $date);
    if ($excludeReceiptId > 0) {
        $receiptSql .= " AND id <> ?";
        $receiptTypes .= "i";
        $receiptParams[] = $excludeReceiptId;
    }
    $balance += payment_scalar($con, $receiptSql, $receiptTypes, $receiptParams);

    $paySql = "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE pay_through = 'bank' AND bank_id = ? AND pay_date <= ?";
    $payTypes = "is";
    $payParams = array($bankId, $date);
    if ($excludePaymentId > 0) {
        $paySql .= " AND id <> ?";
        $payTypes .= "i";
        $payParams[] = $excludePaymentId;
    }
    $balance -= payment_scalar($con, $paySql, $payTypes, $payParams);

    return number_format(round($balance, 2), 2, ".", "");
}

function payment_mode_balance($con, $through, $bankId, $onDate, $excludePaymentId = 0, $excludeReceiptId = 0) {
    if ($through === "cash") {
        return payment_cash_balance($con, $onDate, $excludePaymentId, $excludeReceiptId);
    }
    return payment_bank_balance($con, $bankId, $onDate, $excludePaymentId, $excludeReceiptId);
}

function payment_books($con, $excludePaymentId, $excludeReceiptId, $onDate = "") {
    $defaultBank = payment_default_bank_id($con);
    return array(
        "cash" => payment_cash_balance($con, $onDate, $excludePaymentId, $excludeReceiptId),
        "bank" => $defaultBank > 0 ? payment_bank_balance($con, $defaultBank, $onDate, $excludePaymentId, $excludeReceiptId) : "0.00",
    );
}

function payment_supplier_balance($con, $supplierId, $excludePaymentId = 0) {
    if ($supplierId <= 0) {
        return "0.00";
    }
    $opening = payment_scalar($con, "SELECT COALESCE(opening_balance, 0) FROM supplier_master WHERE supp_id = ?", "i", array($supplierId));
    $purchases = payment_scalar($con, "SELECT COALESCE(SUM(net_amount), 0) FROM purchase_header WHERE supplier_id = ?", "i", array($supplierId));
    if ($excludePaymentId > 0) {
        $paid = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(l.amount), 0) FROM payment_voucher_lines l WHERE l.party_type = 'supplier' AND l.supplier_id = ? AND l.payment_id <> ?",
            "ii",
            array($supplierId, $excludePaymentId)
        );
    } else {
        $paid = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher_lines WHERE party_type = 'supplier' AND supplier_id = ?",
            "i",
            array($supplierId)
        );
    }
    return number_format(round($opening + $purchases - $paid, 2), 2, ".", "");
}

function payment_expense_balance($con, $expenseId, $onDate = "", $excludePaymentId = 0) {
    if ($expenseId <= 0) {
        return "0.00";
    }
    $bounds = payment_fy_bounds($onDate);
    if ($excludePaymentId > 0) {
        $total = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(l.amount), 0) FROM payment_voucher_lines l JOIN payment_voucher v ON v.id = l.payment_id WHERE l.party_type = 'expense' AND l.expense_id = ? AND v.pay_date >= ? AND v.pay_date <= ? AND v.id <> ?",
            "issi",
            array($expenseId, $bounds[0], $bounds[1], $excludePaymentId)
        );
    } else {
        $total = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(l.amount), 0) FROM payment_voucher_lines l JOIN payment_voucher v ON v.id = l.payment_id WHERE l.party_type = 'expense' AND l.expense_id = ? AND v.pay_date >= ? AND v.pay_date <= ?",
            "iss",
            array($expenseId, $bounds[0], $bounds[1])
        );
    }
    return number_format(round($total, 2), 2, ".", "");
}

function payment_receipt_balance($con, $ledgerId, $onDate = "", $excludeReceiptId = 0) {
    if ($ledgerId <= 0) {
        return "0.00";
    }
    $bounds = payment_fy_bounds($onDate);
    if ($excludeReceiptId > 0) {
        $total = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receipt_ledger_id = ? AND receipt_date >= ? AND receipt_date <= ? AND id <> ?",
            "issi",
            array($ledgerId, $bounds[0], $bounds[1], $excludeReceiptId)
        );
    } else {
        $total = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receipt_ledger_id = ? AND receipt_date >= ? AND receipt_date <= ?",
            "iss",
            array($ledgerId, $bounds[0], $bounds[1])
        );
    }
    return number_format(round($total, 2), 2, ".", "");
}

function payment_find_named($con, $table, $name) {
    $name = trim($name);
    if ($name === "") {
        return 0;
    }
    $stmt = $con->prepare("SELECT id FROM `$table` WHERE name = ? LIMIT 1");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int) $row["id"] : 0;
}

function payment_find_supplier($con, $name) {
    $name = trim($name);
    if ($name === "") {
        return 0;
    }
    $stmt = $con->prepare("SELECT supp_id FROM supplier_master WHERE supplier_name = ? LIMIT 1");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int) $row["supp_id"] : 0;
}

function payment_search_paid_to($con, $q) {
    $like = "%" . trim($q) . "%";
    $rows = array();
    $stmt = $con->prepare("SELECT supp_id AS id, supplier_name AS name, city FROM supplier_master WHERE supplier_name LIKE ? ORDER BY supplier_name LIMIT 20");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "party_type" => "supplier",
            "id" => (int) $row["id"],
            "name" => $row["name"],
            "city" => $row["city"],
            "label" => $row["name"] . " (Supplier)",
        );
    }
    $stmt = $con->prepare("SELECT id, name FROM expense_master WHERE name LIKE ? ORDER BY name LIMIT 20");
    $stmt->bind_param("s", $like);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = array(
            "party_type" => "expense",
            "id" => (int) $row["id"],
            "name" => $row["name"],
            "city" => "",
            "label" => $row["name"] . " (Expense)",
        );
    }
    usort($rows, function ($a, $b) {
        return strcasecmp($a["name"], $b["name"]);
    });
    return $rows;
}

function payment_fetch_lines($con, $paymentId) {
    $lines = array();
    $stmt = $con->prepare("SELECT l.*, s.supplier_name, e.name AS expense_name
        FROM payment_voucher_lines l
        LEFT JOIN supplier_master s ON s.supp_id = l.supplier_id
        LEFT JOIN expense_master e ON e.id = l.expense_id
        WHERE l.payment_id = ?
        ORDER BY l.sno, l.id");
    $stmt->bind_param("i", $paymentId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["party_name"] = $row["party_type"] === "expense" ? (string) $row["expense_name"] : (string) $row["supplier_name"];
        $row["party_id"] = $row["party_type"] === "expense" ? (int) $row["expense_id"] : (int) $row["supplier_id"];
        $lines[] = $row;
    }
    return $lines;
}

function payment_fetch($con, $id) {
    $stmt = $con->prepare("SELECT v.*, b.name AS bank_name
        FROM payment_voucher v
        LEFT JOIN bank_master b ON b.id = v.bank_id
        WHERE v.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }
    $row["bank_id"] = $row["bank_id"] !== null ? (int) $row["bank_id"] : 0;
    $row["mode_label"] = payment_mode_label($row["pay_through"], $row["bank_name"]);
    $row["pay_mode"] = payment_mode_value($row["pay_through"], $row["bank_id"]);
    $row["lines"] = payment_fetch_lines($con, (int) $row["id"]);
    $row["line_count"] = count($row["lines"]);
    return $row;
}

function payment_fetch_receipt($con, $id) {
    $stmt = $con->prepare("SELECT v.*, m.name AS ledger_name, b.name AS bank_name
        FROM receipt_voucher v
        JOIN receipt_master m ON m.id = v.receipt_ledger_id
        LEFT JOIN bank_master b ON b.id = v.bank_id
        WHERE v.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }
    $row["bank_id"] = $row["bank_id"] !== null ? (int) $row["bank_id"] : 0;
    $row["mode_label"] = payment_mode_label($row["receive_through"], $row["bank_name"]);
    $row["receive_mode"] = payment_mode_value($row["receive_through"], $row["bank_id"]);
    return $row;
}

function payment_normalize_lines($con, $rawLines) {
    $lines = array();
    if (!is_array($rawLines)) {
        return array("ok" => false, "error" => "Add at least one payment line", "lines" => array());
    }
    $sno = 1;
    foreach ($rawLines as $raw) {
        if (!is_array($raw)) {
            continue;
        }
        $partyType = isset($raw["party_type"]) && $raw["party_type"] === "expense" ? "expense" : "supplier";
        $partyName = isset($raw["party_name"]) ? trim((string) $raw["party_name"]) : "";
        $partyId = isset($raw["party_id"]) ? (int) $raw["party_id"] : 0;
        $amountRaw = isset($raw["amount"]) ? trim((string) $raw["amount"]) : "";
        $particulars = isset($raw["particulars"]) ? trim((string) $raw["particulars"]) : "";
        if ($partyName === "" && $partyId <= 0 && ($amountRaw === "" || (float) $amountRaw == 0) && $particulars === "") {
            continue;
        }
        if ($partyType !== "expense") {
            $partyType = "supplier";
        }
        if ($partyId <= 0) {
            if ($partyType === "expense") {
                $partyId = payment_find_named($con, "expense_master", $partyName);
                if ($partyId <= 0) {
                    $supplierGuess = payment_find_supplier($con, $partyName);
                    if ($supplierGuess > 0) {
                        $partyType = "supplier";
                        $partyId = $supplierGuess;
                    }
                }
            } else {
                $partyId = payment_find_supplier($con, $partyName);
                if ($partyId <= 0) {
                    $expenseGuess = payment_find_named($con, "expense_master", $partyName);
                    if ($expenseGuess > 0) {
                        $partyType = "expense";
                        $partyId = $expenseGuess;
                    }
                }
            }
        }
        if ($partyType === "supplier") {
            $check = $con->prepare("SELECT supplier_name FROM supplier_master WHERE supp_id = ?");
            $check->bind_param("i", $partyId);
            $check->execute();
            $found = $check->get_result()->fetch_assoc();
            if (!$found) {
                return array("ok" => false, "error" => "Select Paid To from supplier or expense master", "lines" => array());
            }
            $partyName = $found["supplier_name"];
        } else {
            $check = $con->prepare("SELECT name FROM expense_master WHERE id = ?");
            $check->bind_param("i", $partyId);
            $check->execute();
            $found = $check->get_result()->fetch_assoc();
            if (!$found) {
                return array("ok" => false, "error" => "Select Paid To from supplier or expense master", "lines" => array());
            }
            $partyName = $found["name"];
        }
        $amount = purchase_money($amountRaw);
        if ($amount === null || (float) $amount <= 0) {
            return array("ok" => false, "error" => "Paid amount must be greater than zero", "lines" => array());
        }
        if (strlen($particulars) > 255) {
            return array("ok" => false, "error" => "Particulars must be 255 characters or less", "lines" => array());
        }
        $lines[] = array(
            "sno" => $sno,
            "party_type" => $partyType,
            "party_id" => $partyId,
            "party_name" => $partyName,
            "amount" => $amount,
            "particulars" => $particulars,
        );
        $sno++;
    }
    if (count($lines) === 0) {
        return array("ok" => false, "error" => "Add at least one payment line", "lines" => array());
    }
    return array("ok" => true, "error" => "", "lines" => $lines);
}

function payment_insert_lines($con, $paymentId, $lines) {
    $stmt = $con->prepare("INSERT INTO payment_voucher_lines (payment_id, sno, party_type, supplier_id, expense_id, amount, particulars) VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), ?, ?)");
    foreach ($lines as $line) {
        $supplierBind = $line["party_type"] === "supplier" ? (int) $line["party_id"] : 0;
        $expenseBind = $line["party_type"] === "expense" ? (int) $line["party_id"] : 0;
        $stmt->bind_param("iisiiss", $paymentId, $line["sno"], $line["party_type"], $supplierBind, $expenseBind, $line["amount"], $line["particulars"]);
        if (!$stmt->execute()) {
            return false;
        }
    }
    return true;
}

function payment_save($con, $input, $id) {
    $payDate = payment_valid_date(isset($input["pay_date"]) ? $input["pay_date"] : "");
    $mode = payment_parse_mode(isset($input["pay_mode"]) ? $input["pay_mode"] : "");
    if ($mode["through"] === "" && isset($input["pay_through"])) {
        $mode["through"] = $input["pay_through"] === "cash" ? "cash" : ($input["pay_through"] === "bank" ? "bank" : "");
        $mode["bank_id"] = isset($input["bank_id"]) ? (int) $input["bank_id"] : 0;
    }
    $rawLines = array();
    if (isset($input["lines_json"])) {
        $decoded = json_decode((string) $input["lines_json"], true);
        if (is_array($decoded)) {
            $rawLines = $decoded;
        }
    } elseif (isset($input["lines"]) && is_array($input["lines"])) {
        $rawLines = $input["lines"];
    }

    if ($payDate === "") {
        return array("ok" => false, "error" => "Voucher date is required");
    }
    if ($mode["through"] === "") {
        return array("ok" => false, "error" => "Choose a payment mode");
    }
    $bankId = 0;
    if ($mode["through"] === "bank") {
        $bankId = (int) $mode["bank_id"];
        if (!payment_bank($con, $bankId)) {
            return array("ok" => false, "error" => "Select a bank from Bank Master");
        }
    }

    $normalized = payment_normalize_lines($con, $rawLines);
    if (!$normalized["ok"]) {
        return array("ok" => false, "error" => $normalized["error"]);
    }
    $lines = $normalized["lines"];
    $total = 0.0;
    foreach ($lines as $line) {
        $total += (float) $line["amount"];
    }
    $amount = number_format(round($total, 2), 2, ".", "");
    $through = $mode["through"];

    $con->begin_transaction();
    if ($id > 0) {
        $existing = payment_fetch($con, $id);
        if (!$existing) {
            $con->rollback();
            return array("ok" => false, "error" => "Payment was not found");
        }
        $stmt = $con->prepare("UPDATE payment_voucher SET pay_date = ?, amount = ?, pay_through = ?, bank_id = NULLIF(?, 0) WHERE id = ?");
        $stmt->bind_param("sssii", $payDate, $amount, $through, $bankId, $id);
        if (!$stmt->execute()) {
            $con->rollback();
            return array("ok" => false, "error" => "Could not save the payment");
        }
        $del = $con->prepare("DELETE FROM payment_voucher_lines WHERE payment_id = ?");
        $del->bind_param("i", $id);
        if (!$del->execute() || !payment_insert_lines($con, $id, $lines)) {
            $con->rollback();
            return array("ok" => false, "error" => "Could not save the payment");
        }
        $con->commit();
        return array("ok" => true, "id" => $id);
    }

    $voucherNo = payment_next_no($con, "payment_voucher", true, $payDate);
    $stmt = $con->prepare("INSERT INTO payment_voucher (voucher_no, pay_date, amount, pay_through, bank_id) VALUES (?, ?, ?, ?, NULLIF(?, 0))");
    $stmt->bind_param("ssssi", $voucherNo, $payDate, $amount, $through, $bankId);
    if (!$stmt->execute()) {
        $con->rollback();
        return array("ok" => false, "error" => "Could not save the payment");
    }
    $newId = (int) $con->insert_id;
    if (!payment_insert_lines($con, $newId, $lines)) {
        $con->rollback();
        return array("ok" => false, "error" => "Could not save the payment");
    }
    $con->commit();
    return array("ok" => true, "id" => $newId);
}

function payment_save_receipt($con, $input, $id) {
    $ledgerName = isset($input["ledger_name"]) ? trim($input["ledger_name"]) : "";
    $ledgerId = isset($input["ledger_id"]) ? (int) $input["ledger_id"] : 0;
    $amount = purchase_money(isset($input["amount"]) ? $input["amount"] : "");
    $receiptDate = payment_valid_date(isset($input["receipt_date"]) ? $input["receipt_date"] : "");
    $mode = payment_parse_mode(isset($input["receive_mode"]) ? $input["receive_mode"] : "");
    if ($mode["through"] === "" && isset($input["receive_through"])) {
        $mode["through"] = $input["receive_through"] === "cash" ? "cash" : ($input["receive_through"] === "bank" ? "bank" : "");
        $mode["bank_id"] = isset($input["bank_id"]) ? (int) $input["bank_id"] : payment_default_bank_id($con);
    }
    $particulars = isset($input["particulars"]) ? trim($input["particulars"]) : "";

    if ($ledgerId <= 0) {
        $ledgerId = payment_find_named($con, "receipt_master", $ledgerName);
    }
    $check = $con->prepare("SELECT name FROM receipt_master WHERE id = ?");
    $check->bind_param("i", $ledgerId);
    $check->execute();
    $found = $check->get_result()->fetch_assoc();
    if (!$found) {
        return array("ok" => false, "error" => "Select a ledger from the list");
    }
    if ($amount === null || (float) $amount <= 0) {
        return array("ok" => false, "error" => "Received amount must be greater than zero");
    }
    if ($receiptDate === "") {
        return array("ok" => false, "error" => "Received date is required");
    }
    if ($mode["through"] === "") {
        return array("ok" => false, "error" => "Choose Cash or a bank");
    }
    $bankId = 0;
    if ($mode["through"] === "bank") {
        $bankId = (int) $mode["bank_id"];
        if (!payment_bank($con, $bankId)) {
            return array("ok" => false, "error" => "Select a bank from Bank Master");
        }
    }
    if (strlen($particulars) > 255) {
        return array("ok" => false, "error" => "Particulars must be 255 characters or less");
    }
    $through = $mode["through"];

    $con->begin_transaction();
    if ($id > 0) {
        $existing = payment_fetch_receipt($con, $id);
        if (!$existing) {
            $con->rollback();
            return array("ok" => false, "error" => "Receipt was not found");
        }
        $stmt = $con->prepare("UPDATE receipt_voucher SET receipt_date = ?, receipt_ledger_id = ?, amount = ?, receive_through = ?, bank_id = NULLIF(?, 0), particulars = ? WHERE id = ?");
        $stmt->bind_param("sissisi", $receiptDate, $ledgerId, $amount, $through, $bankId, $particulars, $id);
        if (!$stmt->execute()) {
            $con->rollback();
            return array("ok" => false, "error" => "Could not save the receipt");
        }
        $con->commit();
        return array("ok" => true, "id" => $id);
    }

    $voucherNo = payment_next_no($con, "receipt_voucher", true);
    $stmt = $con->prepare("INSERT INTO receipt_voucher (voucher_no, receipt_date, receipt_ledger_id, amount, receive_through, bank_id, particulars) VALUES (?, ?, ?, ?, ?, NULLIF(?, 0), ?)");
    $stmt->bind_param("ssissis", $voucherNo, $receiptDate, $ledgerId, $amount, $through, $bankId, $particulars);
    if (!$stmt->execute()) {
        $con->rollback();
        return array("ok" => false, "error" => "Could not save the receipt");
    }
    $newId = (int) $con->insert_id;
    $con->commit();
    return array("ok" => true, "id" => $newId);
}

function payment_delete($con, $id) {
    $stmt = $con->prepare("DELETE FROM payment_voucher WHERE id = ?");
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
        return array("ok" => false, "error" => "Could not delete the payment");
    }
    return array("ok" => true);
}

function payment_delete_receipt($con, $id) {
    $stmt = $con->prepare("DELETE FROM receipt_voucher WHERE id = ?");
    $stmt->bind_param("i", $id);
    if (!$stmt->execute()) {
        return array("ok" => false, "error" => "Could not delete the receipt");
    }
    return array("ok" => true);
}

function payment_blank_row() {
    return array(
        "date" => "",
        "marker" => "",
        "particulars" => "",
        "vch_type" => "",
        "debit" => "",
        "credit" => "",
        "href" => "",
        "kind" => "line",
    );
}

function payment_ledger_mode_name($row) {
    if ($row["pay_through"] === "cash") {
        return "Cash";
    }
    $name = isset($row["bank_name"]) ? trim((string) $row["bank_name"]) : "";
    return $name !== "" ? $name : "Bank";
}

function payment_supplier_ledger($con, $supplierId, $from, $to) {
    $supplier = null;
    $stmt = $con->prepare("SELECT supplier_name, opening_balance FROM supplier_master WHERE supp_id = ?");
    $stmt->bind_param("i", $supplierId);
    $stmt->execute();
    $supplier = $stmt->get_result()->fetch_assoc();
    if (!$supplier) {
        return null;
    }

    $opening = (float) $supplier["opening_balance"];
    $opening += payment_scalar($con, "SELECT COALESCE(SUM(net_amount), 0) FROM purchase_header WHERE supplier_id = ? AND invoice_date < ?", "is", array($supplierId, $from));
    $opening -= payment_scalar(
        $con,
        "SELECT COALESCE(SUM(l.amount), 0) FROM payment_voucher_lines l JOIN payment_voucher v ON v.id = l.payment_id WHERE l.party_type = 'supplier' AND l.supplier_id = ? AND v.pay_date < ?",
        "is",
        array($supplierId, $from)
    );
    $opening = round($opening, 2);

    $purchases = $con->prepare("SELECT id, invoice_no, invoice_date, net_amount FROM purchase_header WHERE supplier_id = ? AND invoice_date >= ? AND invoice_date <= ? ORDER BY invoice_date, id");
    $purchases->bind_param("iss", $supplierId, $from, $to);
    $purchases->execute();
    $purchaseRows = $purchases->get_result();

    $payments = $con->prepare("SELECT v.id, v.pay_date, v.pay_through, l.amount, b.name AS bank_name
        FROM payment_voucher_lines l
        JOIN payment_voucher v ON v.id = l.payment_id
        LEFT JOIN bank_master b ON b.id = v.bank_id
        WHERE l.party_type = 'supplier' AND l.supplier_id = ? AND v.pay_date >= ? AND v.pay_date <= ?
        ORDER BY v.pay_date, v.id, l.sno");
    $payments->bind_param("iss", $supplierId, $from, $to);
    $payments->execute();
    $paymentRows = $payments->get_result();

    $lines = array();
    if ($purchaseRows) {
        while ($row = $purchaseRows->fetch_assoc()) {
            $line = payment_blank_row();
            $line["date"] = $row["invoice_date"];
            $line["sort"] = $row["invoice_date"] . "-0-" . str_pad((string) $row["id"], 10, "0", STR_PAD_LEFT);
            $line["marker"] = "Dr";
            $line["particulars"] = $row["invoice_no"];
            $line["vch_type"] = "GST Purchase";
            $line["credit"] = payment_money_label($row["net_amount"]);
            $line["href"] = BASE_URL . "pages/purchase/purchase-entry.php?id=" . (int) $row["id"];
            $lines[] = $line;
        }
    }
    if ($paymentRows) {
        while ($row = $paymentRows->fetch_assoc()) {
            $modeName = payment_ledger_mode_name($row);
            $line = payment_blank_row();
            $line["date"] = $row["pay_date"];
            $line["sort"] = $row["pay_date"] . "-1-" . str_pad((string) $row["id"], 10, "0", STR_PAD_LEFT);
            $line["marker"] = "Cr";
            $line["particulars"] = $modeName;
            $line["vch_type"] = $row["pay_through"] === "cash" ? "Cash Payment" : "Bank Payment";
            $line["debit"] = payment_money_label($row["amount"]);
            $line["href"] = BASE_URL . "pages/payments/payment-entry.php?id=" . (int) $row["id"];
            $lines[] = $line;
        }
    }
    usort($lines, function ($a, $b) {
        return strcmp($a["sort"], $b["sort"]);
    });

    $debit = 0.0;
    $credit = 0.0;
    if ($opening >= 0) {
        $credit += $opening;
    } else {
        $debit += abs($opening);
    }
    foreach ($lines as $line) {
        $debit += $line["debit"] === "" ? 0 : (float) $line["debit"];
        $credit += $line["credit"] === "" ? 0 : (float) $line["credit"];
    }
    $debit = round($debit, 2);
    $credit = round($credit, 2);

    $openingRow = payment_blank_row();
    $openingRow["date"] = $from;
    $openingRow["kind"] = "opening";
    if ($opening >= 0) {
        $openingRow["marker"] = "Dr";
        $openingRow["particulars"] = "Opening Balance";
        $openingRow["credit"] = payment_money_label($opening);
    } else {
        $openingRow["marker"] = "Cr";
        $openingRow["particulars"] = "Opening Balance";
        $openingRow["debit"] = payment_money_label(abs($opening));
    }

    $closing = payment_blank_row();
    $closing["kind"] = "closing";
    $closing["particulars"] = "Closing Balance";
    if ($credit >= $debit) {
        $closing["marker"] = "Cr";
        $closing["debit"] = payment_money_label($credit - $debit);
        $debit = $credit;
    } else {
        $closing["marker"] = "Dr";
        $closing["credit"] = payment_money_label($debit - $credit);
        $credit = $debit;
    }

    return array(
        "name" => $supplier["supplier_name"],
        "opening" => $openingRow,
        "lines" => $lines,
        "closing" => $closing,
        "debit" => payment_money_label($debit),
        "credit" => payment_money_label($credit),
    );
}

function payment_expense_ledger($con, $expenseId, $from, $to) {
    $stmt = $con->prepare("SELECT name FROM expense_master WHERE id = ?");
    $stmt->bind_param("i", $expenseId);
    $stmt->execute();
    $expense = $stmt->get_result()->fetch_assoc();
    if (!$expense) {
        return null;
    }
    $payments = $con->prepare("SELECT v.id, v.pay_date, v.pay_through, l.amount, b.name AS bank_name
        FROM payment_voucher_lines l
        JOIN payment_voucher v ON v.id = l.payment_id
        LEFT JOIN bank_master b ON b.id = v.bank_id
        WHERE l.party_type = 'expense' AND l.expense_id = ? AND v.pay_date >= ? AND v.pay_date <= ?
        ORDER BY v.pay_date, v.id, l.sno");
    $payments->bind_param("iss", $expenseId, $from, $to);
    $payments->execute();
    $paymentRows = $payments->get_result();
    $lines = array();
    $debit = 0.0;
    if ($paymentRows) {
        while ($row = $paymentRows->fetch_assoc()) {
            $modeName = payment_ledger_mode_name($row);
            $line = payment_blank_row();
            $line["date"] = $row["pay_date"];
            $line["marker"] = "Cr";
            $line["particulars"] = $modeName;
            $line["vch_type"] = $row["pay_through"] === "cash" ? "Cash Payment" : "Bank Payment";
            $line["debit"] = payment_money_label($row["amount"]);
            $line["href"] = BASE_URL . "pages/payments/payment-entry.php?id=" . (int) $row["id"];
            $debit += (float) $row["amount"];
            $lines[] = $line;
        }
    }
    $debit = round($debit, 2);
    $closing = payment_blank_row();
    $closing["kind"] = "closing";
    $closing["marker"] = "Dr";
    $closing["particulars"] = "Closing Balance";
    $closing["credit"] = payment_money_label($debit);
    return array(
        "name" => $expense["name"],
        "opening" => null,
        "lines" => $lines,
        "closing" => $closing,
        "debit" => payment_money_label($debit),
        "credit" => payment_money_label($debit),
    );
}

function payment_ledger_sheet($title, $ledger) {
    $rows = array(
        array($title),
        array("Date", "Particulars", "Vch Type", "Debit", "Credit"),
    );
    $push = function ($line) use (&$rows) {
        if (!$line) {
            return;
        }
        $rows[] = array(
            $line["date"] !== "" ? payment_show_date($line["date"]) : "",
            trim($line["marker"] . " " . $line["particulars"]),
            $line["vch_type"],
            $line["debit"] === "" ? "" : (float) $line["debit"],
            $line["credit"] === "" ? "" : (float) $line["credit"],
        );
    };
    $push($ledger["opening"]);
    foreach ($ledger["lines"] as $line) {
        $push($line);
    }
    $rows[] = array("", "", "", (float) $ledger["debit"], (float) $ledger["credit"]);
    $push($ledger["closing"]);
    $rows[] = array("", "", "", (float) $ledger["debit"], (float) $ledger["credit"]);
    return $rows;
}

function payment_bank_in_use($con, $bankId) {
    $pays = payment_scalar($con, "SELECT COUNT(*) FROM payment_voucher WHERE bank_id = ?", "i", array($bankId));
    $receipts = payment_scalar($con, "SELECT COUNT(*) FROM receipt_voucher WHERE bank_id = ?", "i", array($bankId));
    return ($pays + $receipts) > 0;
}
