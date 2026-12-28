<?php

require_once DIR_URL . "includes/purchase_lib.php";

function payment_h($value) {
    return purchase_h($value);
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
        "CREATE TABLE IF NOT EXISTS payment_voucher (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS receipt_voucher (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    foreach ($statements as $sql) {
        if (!$con->query($sql)) {
            return $con->error;
        }
    }

    $column = $con->query("SHOW COLUMNS FROM supplier_master LIKE 'opening_balance'");
    if ($column && $column->num_rows === 0) {
        if (!$con->query("ALTER TABLE supplier_master ADD COLUMN opening_balance DECIMAL(12,2) NOT NULL DEFAULT 0.00")) {
            return $con->error;
        }
    }

    payment_seed_names($con, "expense_master", array("Rent", "Salary", "Printing and Stationary", "Bank Charges"));
    payment_seed_names($con, "receipt_master", array("Capital", "Cash", "Bank", "Loan"));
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

function payment_next_no($con, $table, $forUpdate) {
    $prefix = $table === "receipt_voucher" ? "REC" : "PAY";
    $lock = $forUpdate ? " FOR UPDATE" : "";
    $stmt = $con->prepare("SELECT voucher_no FROM `$table` WHERE voucher_no LIKE ? ORDER BY voucher_no DESC LIMIT 1" . $lock);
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

function payment_books($con, $excludePaymentId, $excludeReceiptId) {
    $cashIn = payment_scalar($con, "SELECT COALESCE(SUM(amount), 0) FROM sales_payments WHERE pay_mode = 'cash'", "", array());
    $bankIn = payment_scalar($con, "SELECT COALESCE(SUM(amount), 0) FROM sales_payments WHERE pay_mode IN ('card', 'upi')", "", array());

    $receiptTypes = "";
    $receiptParams = array();
    $receiptWhere = "";
    if ($excludeReceiptId > 0) {
        $receiptWhere = " AND id <> ?";
        $receiptTypes = "i";
        $receiptParams[] = $excludeReceiptId;
    }
    $cashIn += payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receive_through = 'cash'" . $receiptWhere,
        $receiptTypes,
        $receiptParams
    );
    $bankIn += payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM receipt_voucher WHERE receive_through = 'bank'" . $receiptWhere,
        $receiptTypes,
        $receiptParams
    );

    $payTypes = "";
    $payParams = array();
    $payWhere = "";
    if ($excludePaymentId > 0) {
        $payWhere = " AND id <> ?";
        $payTypes = "i";
        $payParams[] = $excludePaymentId;
    }
    $cashOut = payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE pay_through = 'cash'" . $payWhere,
        $payTypes,
        $payParams
    );
    $bankOut = payment_scalar(
        $con,
        "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE pay_through = 'bank'" . $payWhere,
        $payTypes,
        $payParams
    );

    return array(
        "cash" => number_format(round($cashIn - $cashOut, 2), 2, ".", ""),
        "bank" => number_format(round($bankIn - $bankOut, 2), 2, ".", ""),
    );
}

function payment_supplier_balance($con, $supplierId, $excludePaymentId = 0) {
    if ($supplierId <= 0) {
        return "0.00";
    }
    $opening = payment_scalar($con, "SELECT COALESCE(opening_balance, 0) FROM supplier_master WHERE supp_id = ?", "i", array($supplierId));
    $purchases = payment_scalar($con, "SELECT COALESCE(SUM(net_amount), 0) FROM purchase_header WHERE supplier_id = ?", "i", array($supplierId));
    if ($excludePaymentId > 0) {
        $paid = payment_scalar($con, "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE party_type = 'supplier' AND supplier_id = ? AND id <> ?", "ii", array($supplierId, $excludePaymentId));
    } else {
        $paid = payment_scalar($con, "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE party_type = 'supplier' AND supplier_id = ?", "i", array($supplierId));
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
            "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE party_type = 'expense' AND expense_id = ? AND pay_date >= ? AND pay_date <= ? AND id <> ?",
            "issi",
            array($expenseId, $bounds[0], $bounds[1], $excludePaymentId)
        );
    } else {
        $total = payment_scalar(
            $con,
            "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE party_type = 'expense' AND expense_id = ? AND pay_date >= ? AND pay_date <= ?",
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

function payment_fetch($con, $id) {
    $stmt = $con->prepare("SELECT v.*, s.supplier_name, e.name AS expense_name
        FROM payment_voucher v
        LEFT JOIN supplier_master s ON s.supp_id = v.supplier_id
        LEFT JOIN expense_master e ON e.id = v.expense_id
        WHERE v.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    if (!$row) {
        return null;
    }
    $row["party_name"] = $row["party_type"] === "expense" ? (string) $row["expense_name"] : (string) $row["supplier_name"];
    $row["party_id"] = $row["party_type"] === "expense" ? (int) $row["expense_id"] : (int) $row["supplier_id"];
    return $row;
}

function payment_fetch_receipt($con, $id) {
    $stmt = $con->prepare("SELECT v.*, m.name AS ledger_name
        FROM receipt_voucher v
        JOIN receipt_master m ON m.id = v.receipt_ledger_id
        WHERE v.id = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function payment_save($con, $input, $id) {
    $partyType = isset($input["party_type"]) && $input["party_type"] === "expense" ? "expense" : "supplier";
    $partyName = isset($input["party_name"]) ? trim($input["party_name"]) : "";
    $partyId = isset($input["party_id"]) ? (int) $input["party_id"] : 0;
    $amount = purchase_money(isset($input["amount"]) ? $input["amount"] : "");
    $payDate = payment_valid_date(isset($input["pay_date"]) ? $input["pay_date"] : "");
    $through = isset($input["pay_through"]) && $input["pay_through"] === "cash" ? "cash" : "";
    if ($through === "" && isset($input["pay_through"]) && $input["pay_through"] === "bank") {
        $through = "bank";
    }
    $particulars = isset($input["particulars"]) ? trim($input["particulars"]) : "";

    if ($partyName === "" && $partyId <= 0) {
        return array("ok" => false, "error" => "Party / Ledger Name is required");
    }
    if ($partyType === "supplier") {
        if ($partyId <= 0) {
            $partyId = payment_find_supplier($con, $partyName);
        }
        $check = $con->prepare("SELECT supplier_name FROM supplier_master WHERE supp_id = ?");
        $check->bind_param("i", $partyId);
        $check->execute();
        $found = $check->get_result()->fetch_assoc();
        if (!$found) {
            return array("ok" => false, "error" => "Select a supplier from the list");
        }
        $partyName = $found["supplier_name"];
    } else {
        if ($partyId <= 0) {
            $partyId = payment_find_named($con, "expense_master", $partyName);
        }
        $check = $con->prepare("SELECT name FROM expense_master WHERE id = ?");
        $check->bind_param("i", $partyId);
        $check->execute();
        $found = $check->get_result()->fetch_assoc();
        if (!$found) {
            return array("ok" => false, "error" => "Select an expense from the list");
        }
        $partyName = $found["name"];
    }
    if ($amount === null || (float) $amount <= 0) {
        return array("ok" => false, "error" => "Paid amount must be greater than zero");
    }
    if ($payDate === "") {
        return array("ok" => false, "error" => "Paid date is required");
    }
    if ($through === "") {
        return array("ok" => false, "error" => "Choose Cash or Bank");
    }
    if (strlen($particulars) > 255) {
        return array("ok" => false, "error" => "Particulars must be 255 characters or less");
    }

    $supplierBind = $partyType === "supplier" ? $partyId : 0;
    $expenseBind = $partyType === "expense" ? $partyId : 0;

    $con->begin_transaction();
    if ($id > 0) {
        $existing = payment_fetch($con, $id);
        if (!$existing) {
            $con->rollback();
            return array("ok" => false, "error" => "Payment was not found");
        }
        $stmt = $con->prepare("UPDATE payment_voucher SET pay_date = ?, party_type = ?, supplier_id = NULLIF(?, 0), expense_id = NULLIF(?, 0), amount = ?, pay_through = ?, particulars = ? WHERE id = ?");
        $stmt->bind_param("ssiisssi", $payDate, $partyType, $supplierBind, $expenseBind, $amount, $through, $particulars, $id);
        if (!$stmt->execute()) {
            $con->rollback();
            return array("ok" => false, "error" => "Could not save the payment");
        }
        $con->commit();
        return array("ok" => true, "id" => $id);
    }

    $voucherNo = payment_next_no($con, "payment_voucher", true);
    $stmt = $con->prepare("INSERT INTO payment_voucher (voucher_no, pay_date, party_type, supplier_id, expense_id, amount, pay_through, particulars) VALUES (?, ?, ?, NULLIF(?, 0), NULLIF(?, 0), ?, ?, ?)");
    $stmt->bind_param("sssiisss", $voucherNo, $payDate, $partyType, $supplierBind, $expenseBind, $amount, $through, $particulars);
    if (!$stmt->execute()) {
        $con->rollback();
        return array("ok" => false, "error" => "Could not save the payment");
    }
    $newId = (int) $con->insert_id;
    $con->commit();
    return array("ok" => true, "id" => $newId);
}

function payment_save_receipt($con, $input, $id) {
    $ledgerName = isset($input["ledger_name"]) ? trim($input["ledger_name"]) : "";
    $ledgerId = isset($input["ledger_id"]) ? (int) $input["ledger_id"] : 0;
    $amount = purchase_money(isset($input["amount"]) ? $input["amount"] : "");
    $receiptDate = payment_valid_date(isset($input["receipt_date"]) ? $input["receipt_date"] : "");
    $through = isset($input["receive_through"]) && $input["receive_through"] === "cash" ? "cash" : "";
    if ($through === "" && isset($input["receive_through"]) && $input["receive_through"] === "bank") {
        $through = "bank";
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
    if ($through === "") {
        return array("ok" => false, "error" => "Choose Cash or Bank");
    }
    if (strlen($particulars) > 255) {
        return array("ok" => false, "error" => "Particulars must be 255 characters or less");
    }

    $con->begin_transaction();
    if ($id > 0) {
        $existing = payment_fetch_receipt($con, $id);
        if (!$existing) {
            $con->rollback();
            return array("ok" => false, "error" => "Receipt was not found");
        }
        $stmt = $con->prepare("UPDATE receipt_voucher SET receipt_date = ?, receipt_ledger_id = ?, amount = ?, receive_through = ?, particulars = ? WHERE id = ?");
        $stmt->bind_param("sisssi", $receiptDate, $ledgerId, $amount, $through, $particulars, $id);
        if (!$stmt->execute()) {
            $con->rollback();
            return array("ok" => false, "error" => "Could not save the receipt");
        }
        $con->commit();
        return array("ok" => true, "id" => $id);
    }

    $voucherNo = payment_next_no($con, "receipt_voucher", true);
    $stmt = $con->prepare("INSERT INTO receipt_voucher (voucher_no, receipt_date, receipt_ledger_id, amount, receive_through, particulars) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssisss", $voucherNo, $receiptDate, $ledgerId, $amount, $through, $particulars);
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
    $opening -= payment_scalar($con, "SELECT COALESCE(SUM(amount), 0) FROM payment_voucher WHERE party_type = 'supplier' AND supplier_id = ? AND pay_date < ?", "is", array($supplierId, $from));
    $opening = round($opening, 2);

    $purchases = $con->prepare("SELECT id, invoice_no, invoice_date, net_amount FROM purchase_header WHERE supplier_id = ? AND invoice_date >= ? AND invoice_date <= ? ORDER BY invoice_date, id");
    $purchases->bind_param("iss", $supplierId, $from, $to);
    $purchases->execute();
    $purchaseRows = $purchases->get_result();

    $payments = $con->prepare("SELECT id, pay_date, pay_through, amount FROM payment_voucher WHERE party_type = 'supplier' AND supplier_id = ? AND pay_date >= ? AND pay_date <= ? ORDER BY pay_date, id");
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
            $line = payment_blank_row();
            $line["date"] = $row["pay_date"];
            $line["sort"] = $row["pay_date"] . "-1-" . str_pad((string) $row["id"], 10, "0", STR_PAD_LEFT);
            $line["marker"] = "Cr";
            $line["particulars"] = $row["pay_through"] === "cash" ? "Cash" : "Bank";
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
    $payments = $con->prepare("SELECT id, pay_date, pay_through, amount FROM payment_voucher WHERE party_type = 'expense' AND expense_id = ? AND pay_date >= ? AND pay_date <= ? ORDER BY pay_date, id");
    $payments->bind_param("iss", $expenseId, $from, $to);
    $payments->execute();
    $paymentRows = $payments->get_result();
    $lines = array();
    $debit = 0.0;
    if ($paymentRows) {
        while ($row = $paymentRows->fetch_assoc()) {
            $line = payment_blank_row();
            $line["date"] = $row["pay_date"];
            $line["marker"] = "Cr";
            $line["particulars"] = $row["pay_through"] === "cash" ? "Cash" : "Bank";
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
