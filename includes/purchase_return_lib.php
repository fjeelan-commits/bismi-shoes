<?php

require_once DIR_URL . "includes/purchase_lib.php";

function purchase_return_ensure_schema($con) {
    $statements = array(
        "CREATE TABLE IF NOT EXISTS purchase_return_header (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS purchase_return_items (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
        "CREATE TABLE IF NOT EXISTS purchase_return_addless (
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
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    );
    foreach ($statements as $sql) {
        if (!$con->query($sql)) {
            return $con->error;
        }
    }
    return "";
}

function purchase_return_fail($con, $message) {
    $con->rollback();
    return array("ok" => false, "error" => $message);
}

function purchase_return_next_no($con, $lock) {
    $prefix = "PR" . purchase_fy_prefix();
    $pattern = $prefix . "______";
    $sql = "SELECT return_no FROM purchase_return_header WHERE return_no LIKE ? ORDER BY return_no DESC LIMIT 1";
    if ($lock) {
        $sql .= " FOR UPDATE";
    }
    $stmt = $con->prepare($sql);
    $stmt->bind_param("s", $pattern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["return_no"]) >= 12) {
        $seq = (int) substr($row["return_no"], 6);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function purchase_return_preview_no($con) {
    return purchase_return_next_no($con, false);
}

function purchase_return_item_select_sql() {
    return "SELECT im.id, im.barcode, im.selling_price, im.cost, im.picture,
        COALESCE(st.qty_on_hand, 0) AS qty_on_hand,
        b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
        cat.name AS category, s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp
        FROM item_master im
        LEFT JOIN stock st ON st.item_id = im.id
        JOIN brand_master b ON b.id = im.brand_id
        JOIN product_master p ON p.id = im.product_id
        JOIN article_master a ON a.id = im.article_id
        JOIN color_master c ON c.id = im.color_id
        JOIN category_master cat ON cat.id = im.category_id
        JOIN size_master s ON s.id = im.size_id
        JOIN hsn_master h ON h.id = im.hsn_id
        JOIN tax_master t ON t.id = im.tax_id
        JOIN mrp_master m ON m.id = im.mrp_id";
}

function purchase_return_available_sql($returnId) {
    $returnId = (int) $returnId;
    $held = "0";
    if ($returnId > 0) {
        $held = "COALESCE((SELECT SUM(pri.qty) FROM purchase_return_items pri WHERE pri.return_id = " . $returnId . " AND pri.item_id = im.id), 0)";
    }
    return "(COALESCE(st.qty_on_hand, 0) + " . $held . ")";
}

function purchase_return_old_qty_map($con, $returnId) {
    $map = array();
    $returnId = (int) $returnId;
    if ($returnId <= 0) {
        return $map;
    }
    $stmt = $con->prepare("SELECT item_id, SUM(qty) AS qty FROM purchase_return_items WHERE return_id = ? GROUP BY item_id");
    $stmt->bind_param("i", $returnId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $map[(int) $row["item_id"]] = purchase_money($row["qty"]);
    }
    return $map;
}

function purchase_return_item_row($con, $itemId) {
    $itemId = (int) $itemId;
    $stmt = $con->prepare(purchase_return_item_select_sql() . " WHERE im.id = ? LIMIT 1");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? $row : null;
}

function purchase_return_whole_qty($value) {
    $money = purchase_money($value);
    if ($money === null || (float) $money <= 0) {
        return null;
    }
    if ((float) $money != (int) $money) {
        return null;
    }
    return $money;
}

function purchase_return_save($con, $post) {
    $schemaError = purchase_return_ensure_schema($con);
    if ($schemaError !== "") {
        return array("ok" => false, "error" => $schemaError);
    }

    $returnId = isset($post["return_id"]) ? (int) $post["return_id"] : 0;
    $supplierId = isset($post["supplier_id"]) ? (int) $post["supplier_id"] : 0;
    $debitNoteNo = isset($post["debit_note_no"]) ? trim($post["debit_note_no"]) : "";
    $debitNoteDate = isset($post["debit_note_date"]) ? trim($post["debit_note_date"]) : "";

    if ($supplierId <= 0) {
        return array("ok" => false, "error" => "Choose a supplier");
    }
    if (strlen($debitNoteNo) > 50) {
        return array("ok" => false, "error" => "Debit note number must be 50 characters or less");
    }
    if ($debitNoteDate !== "" && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $debitNoteDate)) {
        return array("ok" => false, "error" => "Debit note date is not valid");
    }
    if ($debitNoteNo === "") {
        $debitNoteNo = null;
    }
    if ($debitNoteDate === "") {
        $debitNoteDate = null;
    }

    $supplierStmt = $con->prepare("SELECT supp_id FROM supplier_master WHERE supp_id = ?");
    $supplierStmt->bind_param("i", $supplierId);
    $supplierStmt->execute();
    if (!$supplierStmt->get_result()->fetch_assoc()) {
        return array("ok" => false, "error" => "Choose a supplier");
    }

    $savedDate = date("Y-m-d");
    if ($returnId > 0) {
        $exists = $con->prepare("SELECT id, return_date FROM purchase_return_header WHERE id = ?");
        $exists->bind_param("i", $returnId);
        $exists->execute();
        $existing = $exists->get_result()->fetch_assoc();
        if (!$existing) {
            return array("ok" => false, "error" => "Purchase return was not found");
        }
        $savedDate = $existing["return_date"];
    }

    $con->begin_transaction();

    $resolvedItems = array();
    $rawItems = isset($post["items"]) && is_array($post["items"]) ? $post["items"] : array();
    $sno = 0;
    $newQty = array();
    foreach ($rawItems as $line) {
        if (!is_array($line)) {
            continue;
        }
        $itemId = isset($line["item_id"]) ? (int) $line["item_id"] : 0;
        $barcode = isset($line["barcode"]) ? trim($line["barcode"]) : "";
        if ($itemId <= 0 && $barcode === "") {
            continue;
        }
        if ($itemId <= 0) {
            return purchase_return_fail($con, "Pick an item that is in stock");
        }
        $item = purchase_return_item_row($con, $itemId);
        if (!$item) {
            return purchase_return_fail($con, "Item was not found");
        }
        if ($barcode !== "" && strcasecmp($barcode, $item["barcode"]) !== 0) {
            return purchase_return_fail($con, "Barcode does not match the chosen item");
        }
        $qty = purchase_return_whole_qty(isset($line["qty"]) ? $line["qty"] : "");
        if ($qty === null) {
            return purchase_return_fail($con, "Quantity must be a whole number greater than zero");
        }
        $cost = purchase_money($item["cost"]);
        $selling = purchase_money($item["selling_price"]);
        $amount = purchase_money((float) $cost * (float) $qty);
        $sno++;
        $resolvedItems[] = array(
            "sno" => $sno,
            "item_id" => $itemId,
            "selling_price" => $selling,
            "cost" => $cost,
            "qty" => $qty,
            "amount" => $amount,
        );
        if (!isset($newQty[$itemId])) {
            $newQty[$itemId] = 0.0;
        }
        $newQty[$itemId] += (float) $qty;
    }
    if (count($resolvedItems) === 0) {
        return purchase_return_fail($con, "Add a return item");
    }

    $resolvedAddless = array();
    $rawAddless = isset($post["addless"]) && is_array($post["addless"]) ? $post["addless"] : array();
    $addSno = 0;
    $totalAddon = 0.0;
    $totalDeduction = 0.0;
    foreach ($rawAddless as $line) {
        if (!is_array($line)) {
            continue;
        }
        $addlessId = isset($line["addless_id"]) ? (int) $line["addless_id"] : 0;
        $addAmount = purchase_money(isset($line["add_amount"]) ? $line["add_amount"] : "0");
        $lessAmount = purchase_money(isset($line["less_amount"]) ? $line["less_amount"] : "0");
        if ($addlessId <= 0 && ($addAmount === null || $addAmount === "0.00") && ($lessAmount === null || $lessAmount === "0.00")) {
            continue;
        }
        if ($addlessId <= 0) {
            return purchase_return_fail($con, "Choose an add/less description");
        }
        if ($addAmount === null || $lessAmount === null || (float) $addAmount < 0 || (float) $lessAmount < 0) {
            return purchase_return_fail($con, "Add and less amounts must be zero or more");
        }
        if ((float) $addAmount > 0 && (float) $lessAmount > 0) {
            return purchase_return_fail($con, "Enter either add or less on a line");
        }
        if ($addAmount === "0.00" && $lessAmount === "0.00") {
            continue;
        }
        $ledgerStmt = $con->prepare("SELECT ledger_type FROM addless_master WHERE id = ?");
        $ledgerStmt->bind_param("i", $addlessId);
        $ledgerStmt->execute();
        $ledger = $ledgerStmt->get_result()->fetch_assoc();
        if (!$ledger) {
            return purchase_return_fail($con, "Choose an add/less description");
        }
        if ($ledger["ledger_type"] === "add" && (float) $lessAmount > 0) {
            return purchase_return_fail($con, "Addition ledgers accept an amount in Add only");
        }
        if ($ledger["ledger_type"] === "less" && (float) $addAmount > 0) {
            return purchase_return_fail($con, "Deduction ledgers accept an amount in Less only");
        }
        $addSno++;
        $totalAddon += (float) $addAmount;
        $totalDeduction += (float) $lessAmount;
        $resolvedAddless[] = array(
            "sno" => $addSno,
            "addless_id" => $addlessId,
            "add_amount" => $addAmount,
            "less_amount" => $lessAmount,
        );
    }

    $totalQty = 0.0;
    $totalAmount = 0.0;
    foreach ($resolvedItems as $line) {
        $totalQty += (float) $line["qty"];
        $totalAmount += (float) $line["amount"];
    }
    $totalQtyMoney = purchase_money($totalQty);
    $totalAmountMoney = purchase_money($totalAmount);
    $totalAddonMoney = purchase_money($totalAddon);
    $totalDeductionMoney = purchase_money($totalDeduction);
    $net = purchase_money((float) $totalAmountMoney - (float) $totalDeductionMoney + (float) $totalAddonMoney);
    if ((float) $net < 0) {
        return purchase_return_fail($con, "Net amount cannot be less than zero");
    }

    $oldQty = purchase_return_old_qty_map($con, $returnId);
    $itemIds = array_unique(array_merge(array_keys($oldQty), array_keys($newQty)));
    foreach ($itemIds as $itemId) {
        $itemId = (int) $itemId;
        $old = isset($oldQty[$itemId]) ? (float) $oldQty[$itemId] : 0.0;
        $new = isset($newQty[$itemId]) ? (float) $newQty[$itemId] : 0.0;
        $stockStmt = $con->prepare("SELECT qty_on_hand FROM stock WHERE item_id = ? FOR UPDATE");
        $stockStmt->bind_param("i", $itemId);
        $stockStmt->execute();
        $stockRow = $stockStmt->get_result()->fetch_assoc();
        $onHand = $stockRow ? (float) $stockRow["qty_on_hand"] : 0.0;
        if ($new > ($onHand + $old) + 0.0001) {
            return purchase_return_fail($con, "Not enough stock to return this item");
        }
        $delta = purchase_money($old - $new);
        if (!purchase_stock_apply($con, $itemId, $delta)) {
            return purchase_return_fail($con, "Not enough stock to save this return");
        }
    }

    if ($returnId > 0) {
        $update = $con->prepare("UPDATE purchase_return_header SET supplier_id = ?, debit_note_no = ?, debit_note_date = ?, total_qty = ?, total_amount = ?, total_deduction = ?, total_addon = ?, net_amount = ? WHERE id = ?");
        $update->bind_param(
            "isssssssi",
            $supplierId,
            $debitNoteNo,
            $debitNoteDate,
            $totalQtyMoney,
            $totalAmountMoney,
            $totalDeductionMoney,
            $totalAddonMoney,
            $net,
            $returnId
        );
        if (!$update->execute()) {
            return purchase_return_fail($con, "Could not save the purchase return");
        }
        $clearItems = $con->prepare("DELETE FROM purchase_return_items WHERE return_id = ?");
        $clearItems->bind_param("i", $returnId);
        $clearAddless = $con->prepare("DELETE FROM purchase_return_addless WHERE return_id = ?");
        $clearAddless->bind_param("i", $returnId);
        if (!$clearItems->execute() || !$clearAddless->execute()) {
            return purchase_return_fail($con, "Could not save the purchase return");
        }
        $savedId = $returnId;
    } else {
        $returnNo = purchase_return_next_no($con, true);
        $insert = $con->prepare("INSERT INTO purchase_return_header (return_no, return_date, supplier_id, debit_note_no, debit_note_date, total_qty, total_amount, total_deduction, total_addon, net_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $insert->bind_param(
            "ssisssssss",
            $returnNo,
            $savedDate,
            $supplierId,
            $debitNoteNo,
            $debitNoteDate,
            $totalQtyMoney,
            $totalAmountMoney,
            $totalDeductionMoney,
            $totalAddonMoney,
            $net
        );
        if (!$insert->execute()) {
            return purchase_return_fail($con, "Could not save the purchase return");
        }
        $savedId = (int) $con->insert_id;
    }

    $itemInsert = $con->prepare("INSERT INTO purchase_return_items (return_id, sno, item_id, selling_price, cost, qty, amount) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($resolvedItems as $line) {
        $itemInsert->bind_param(
            "iiissss",
            $savedId,
            $line["sno"],
            $line["item_id"],
            $line["selling_price"],
            $line["cost"],
            $line["qty"],
            $line["amount"]
        );
        if (!$itemInsert->execute()) {
            return purchase_return_fail($con, "Could not save the return items");
        }
    }

    if (count($resolvedAddless) > 0) {
        $addInsert = $con->prepare("INSERT INTO purchase_return_addless (return_id, sno, addless_id, add_amount, less_amount) VALUES (?, ?, ?, ?, ?)");
        foreach ($resolvedAddless as $line) {
            $addInsert->bind_param(
                "iiiss",
                $savedId,
                $line["sno"],
                $line["addless_id"],
                $line["add_amount"],
                $line["less_amount"]
            );
            if (!$addInsert->execute()) {
                return purchase_return_fail($con, "Could not save add/less lines");
            }
        }
    }

    $con->commit();
    return array("ok" => true, "id" => $savedId);
}

function purchase_return_delete($con, $returnId) {
    $schemaError = purchase_return_ensure_schema($con);
    if ($schemaError !== "") {
        return array("ok" => false, "error" => $schemaError);
    }
    $returnId = (int) $returnId;
    if ($returnId <= 0) {
        return array("ok" => false, "error" => "Purchase return was not found");
    }
    $con->begin_transaction();
    $exists = $con->prepare("SELECT id FROM purchase_return_header WHERE id = ? FOR UPDATE");
    $exists->bind_param("i", $returnId);
    $exists->execute();
    if (!$exists->get_result()->fetch_assoc()) {
        return purchase_return_fail($con, "Purchase return was not found");
    }
    $oldQty = purchase_return_old_qty_map($con, $returnId);
    foreach ($oldQty as $itemId => $qty) {
        if (!purchase_stock_apply($con, (int) $itemId, $qty)) {
            return purchase_return_fail($con, "Could not restore stock for this return");
        }
    }
    $delete = $con->prepare("DELETE FROM purchase_return_header WHERE id = ?");
    $delete->bind_param("i", $returnId);
    if (!$delete->execute()) {
        return purchase_return_fail($con, "Could not delete the purchase return");
    }
    $con->commit();
    return array("ok" => true);
}

function purchase_return_fetch($con, $returnId) {
    $returnId = (int) $returnId;
    $stmt = $con->prepare("SELECT h.*, s.supplier_name FROM purchase_return_header h JOIN supplier_master s ON s.supp_id = h.supplier_id WHERE h.id = ?");
    $stmt->bind_param("i", $returnId);
    $stmt->execute();
    $header = $stmt->get_result()->fetch_assoc();
    if (!$header) {
        return null;
    }
    $available = purchase_return_available_sql($returnId);
    $itemsStmt = $con->prepare(
        "SELECT pi.id AS saved_line_id, pi.sno, pi.item_id, pi.selling_price, pi.cost, pi.qty, pi.amount, im.barcode, im.picture,
            " . $available . " AS qty_on_hand,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
            cat.name AS category, s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp
        FROM purchase_return_items pi
        JOIN item_master im ON im.id = pi.item_id
        LEFT JOIN stock st ON st.item_id = im.id
        JOIN brand_master b ON b.id = im.brand_id
        JOIN product_master p ON p.id = im.product_id
        JOIN article_master a ON a.id = im.article_id
        JOIN color_master c ON c.id = im.color_id
        JOIN category_master cat ON cat.id = im.category_id
        JOIN size_master s ON s.id = im.size_id
        JOIN hsn_master h ON h.id = im.hsn_id
        JOIN tax_master t ON t.id = im.tax_id
        JOIN mrp_master m ON m.id = im.mrp_id
        WHERE pi.return_id = ?
        ORDER BY pi.sno"
    );
    $itemsStmt->bind_param("i", $returnId);
    $itemsStmt->execute();
    $items = array();
    $itemResult = $itemsStmt->get_result();
    while ($row = $itemResult->fetch_assoc()) {
        $items[] = $row;
    }
    $addStmt = $con->prepare(
        "SELECT pa.sno, pa.addless_id, pa.add_amount, pa.less_amount, a.description, a.ledger_type
        FROM purchase_return_addless pa
        JOIN addless_master a ON a.id = pa.addless_id
        WHERE pa.return_id = ?
        ORDER BY pa.sno"
    );
    $addStmt->bind_param("i", $returnId);
    $addStmt->execute();
    $addless = array();
    $addResult = $addStmt->get_result();
    while ($row = $addResult->fetch_assoc()) {
        $addless[] = $row;
    }
    $header["items"] = $items;
    $header["addless"] = $addless;
    return $header;
}

function purchase_return_lookup_items($con, $returnId, $barcode, $like, $search = "barcode") {
    $available = purchase_return_available_sql($returnId);
    $sql = purchase_return_item_select_sql();
    $sql = str_replace("COALESCE(st.qty_on_hand, 0) AS qty_on_hand", $available . " AS qty_on_hand", $sql);
    $column = $search === "article" ? "a.name" : "im.barcode";
    if ($like) {
        $order = $search === "article" ? "a.name, im.barcode, im.id" : "im.barcode, im.id";
        $stmt = $con->prepare($sql . " WHERE " . $column . " LIKE ? AND " . $available . " > 0 ORDER BY " . $order . " LIMIT 40");
        $pattern = "%" . $barcode . "%";
        $stmt->bind_param("s", $pattern);
    } else {
        $stmt = $con->prepare($sql . " WHERE im.barcode = ? AND " . $available . " > 0 ORDER BY im.id LIMIT 30");
        $stmt->bind_param("s", $barcode);
    }
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $rows[] = $row;
    }
    return $rows;
}
