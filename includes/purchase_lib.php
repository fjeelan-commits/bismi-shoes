<?php

require_once DIR_URL . "includes/name_masters.php";
require_once DIR_URL . "includes/item_picture_lib.php";

function purchase_h($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

function purchase_require_login() {
    if (!isset($_SESSION["user_name"])) {
        header("Location: " . BASE_URL);
        exit;
    }
}

function purchase_money($value) {
    if ($value === null || $value === "") {
        return "0.00";
    }
    $normalized = str_replace(",", "", trim((string) $value));
    if (!is_numeric($normalized)) {
        return null;
    }
    return number_format(round((float) $normalized, 2), 2, ".", "");
}

function purchase_fy_prefix() {
    $year = (int) date("Y");
    $month = (int) date("n");
    if ($month < 4) {
        $year--;
    }
    return (string) $year;
}

function purchase_next_grn($con) {
    $prefix = purchase_fy_prefix();
    $pattern = $prefix . "______";
    $stmt = $con->prepare("SELECT grn FROM purchase_header WHERE grn LIKE ? ORDER BY grn DESC LIMIT 1 FOR UPDATE");
    $stmt->bind_param("s", $pattern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["grn"]) >= 10) {
        $seq = (int) substr($row["grn"], 4);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function purchase_preview_grn($con) {
    $prefix = purchase_fy_prefix();
    $pattern = $prefix . "______";
    $stmt = $con->prepare("SELECT grn FROM purchase_header WHERE grn LIKE ? ORDER BY grn DESC LIMIT 1");
    $stmt->bind_param("s", $pattern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["grn"]) >= 10) {
        $seq = (int) substr($row["grn"], 4);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function purchase_bind($stmt, $types, &$params) {
    if ($types === "") {
        return;
    }
    $bind = array($types);
    foreach ($params as $key => $value) {
        $bind[] = &$params[$key];
    }
    call_user_func_array(array($stmt, "bind_param"), $bind);
}

function purchase_find_name_id($con, $table, $name) {
    $stmt = $con->prepare("SELECT id FROM `$table` WHERE name = ? LIMIT 1");
    $stmt->bind_param("s", $name);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int) $row["id"] : 0;
}

function purchase_ensure_name($con, $key, $name) {
    $config = name_master_config($key);
    if (!$config) {
        return array("ok" => false, "error" => "Unknown master");
    }
    $name = trim($name);
    if ($name === "") {
        return array("ok" => false, "error" => $config["label"] . " is required");
    }
    if (strlen($name) > 50) {
        return array("ok" => false, "error" => $config["label"] . " must be 50 characters or less");
    }
    $table = $config["table"];
    $existing = purchase_find_name_id($con, $table, $name);
    if ($existing > 0) {
        return array("ok" => true, "id" => $existing, "name" => $name);
    }
    $stmt = $con->prepare("INSERT INTO `$table` (name) VALUES (?)");
    $stmt->bind_param("s", $name);
    if (!$stmt->execute()) {
        if ($con->errno === 1062) {
            $existing = purchase_find_name_id($con, $table, $name);
            if ($existing > 0) {
                return array("ok" => true, "id" => $existing, "name" => $name);
            }
        }
        return array("ok" => false, "error" => "Could not save " . $config["label"]);
    }
    return array("ok" => true, "id" => (int) $con->insert_id, "name" => $name);
}

function purchase_item_select_sql() {
    return "SELECT im.id, im.barcode, im.selling_price, im.cost, im.picture,
        b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
        cat.name AS category, s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp
        FROM item_master im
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

function purchase_find_item_id($con, $barcode, $ids, $cost) {
    $stmt = $con->prepare("SELECT id FROM item_master WHERE barcode = ? AND brand_id = ? AND product_id = ? AND article_id = ? AND color_id = ? AND category_id = ? AND size_id = ? AND hsn_id = ? AND tax_id = ? AND mrp_id = ? AND cost = ? LIMIT 1");
    $stmt->bind_param(
        "siiiiiiiiis",
        $barcode,
        $ids["brand"],
        $ids["product"],
        $ids["article"],
        $ids["color"],
        $ids["category"],
        $ids["size"],
        $ids["hsn"],
        $ids["tax"],
        $ids["mrp"],
        $cost
    );
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row ? (int) $row["id"] : 0;
}

function purchase_ensure_item($con, $barcode, $ids, $sellingPrice, $cost) {
    $itemId = purchase_find_item_id($con, $barcode, $ids, $cost);
    if ($itemId === 0) {
        $stmt = $con->prepare("INSERT INTO item_master (barcode, brand_id, product_id, article_id, color_id, category_id, size_id, hsn_id, tax_id, mrp_id, selling_price, cost) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param(
            "siiiiiiiiiss",
            $barcode,
            $ids["brand"],
            $ids["product"],
            $ids["article"],
            $ids["color"],
            $ids["category"],
            $ids["size"],
            $ids["hsn"],
            $ids["tax"],
            $ids["mrp"],
            $sellingPrice,
            $cost
        );
        if (!$stmt->execute()) {
            if ($con->errno === 1062) {
                $itemId = purchase_find_item_id($con, $barcode, $ids, $cost);
            }
            if ($itemId === 0) {
                return 0;
            }
        } else {
            $itemId = (int) $con->insert_id;
        }
    }
    $update = $con->prepare("UPDATE item_master SET selling_price = ? WHERE id = ?");
    $update->bind_param("si", $sellingPrice, $itemId);
    $update->execute();
    return $itemId;
}

function purchase_item_picture($con, $itemId) {
    $stmt = $con->prepare("SELECT picture FROM item_master WHERE id = ?");
    $stmt->bind_param("i", $itemId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return $row && $row["picture"] !== null ? $row["picture"] : "";
}

function purchase_set_item_picture($con, $itemId, $picture) {
    $stmt = $con->prepare("UPDATE item_master SET picture = NULLIF(?, '') WHERE id = ?");
    $stmt->bind_param("si", $picture, $itemId);
    return $stmt->execute();
}

function purchase_stock_apply($con, $itemId, $delta) {
    $deltaMoney = purchase_money($delta);
    if ($deltaMoney === null || $deltaMoney === "0.00") {
        return true;
    }
    if ((float) $deltaMoney > 0) {
        $stmt = $con->prepare("INSERT INTO stock (item_id, qty_on_hand) VALUES (?, ?) ON DUPLICATE KEY UPDATE qty_on_hand = qty_on_hand + VALUES(qty_on_hand)");
        $stmt->bind_param("is", $itemId, $deltaMoney);
        return $stmt->execute();
    }
    $qty = purchase_money(abs((float) $deltaMoney));
    $stmt = $con->prepare("UPDATE stock SET qty_on_hand = qty_on_hand - ? WHERE item_id = ? AND qty_on_hand >= ?");
    $stmt->bind_param("sis", $qty, $itemId, $qty);
    if (!$stmt->execute() || $stmt->affected_rows !== 1) {
        return false;
    }
    return true;
}

function purchase_fail($con, $message) {
    $con->rollback();
    return array("ok" => false, "error" => $message);
}

function purchase_old_qty_map($con, $purchaseId) {
    $map = array();
    if ($purchaseId <= 0) {
        return $map;
    }
    $stmt = $con->prepare("SELECT item_id, SUM(qty) AS qty FROM purchase_items WHERE purchase_id = ? GROUP BY item_id");
    $stmt->bind_param("i", $purchaseId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $map[(int) $row["item_id"]] = purchase_money($row["qty"]);
    }
    return $map;
}

// Rolls back and reports the other item that already has this barcode, attributes and cost.
function purchase_item_conflict($con, $itemId, $barcode, $ids, $cost) {
    $con->rollback();
    $otherId = purchase_find_item_id($con, $barcode, $ids, $cost);
    if ($otherId <= 0 || $otherId === $itemId) {
        return array("ok" => false, "error" => "Another item already has the same barcode, attributes and cost");
    }
    return array("ok" => false, "error" => "Item ID " . $otherId . " already has the same barcode, attributes and cost");
}

// Updates one item_master row in place, so its ID and stock stay the same.
function purchase_update_item($con, $itemId, $post) {
    $itemId = (int) $itemId;
    if ($itemId <= 0) {
        return array("ok" => false, "error" => "Item was not found");
    }

    $textFields = array("barcode" => "Barcode");
    foreach (name_master_map() as $key => $config) {
        $textFields[$key] = $config["label"];
    }
    $values = array();
    foreach ($textFields as $key => $label) {
        $values[$key] = isset($post[$key]) && is_scalar($post[$key]) ? trim((string) $post[$key]) : "";
        if ($values[$key] === "") {
            return array("ok" => false, "error" => $label . " is required");
        }
        if (strlen($values[$key]) > 50) {
            return array("ok" => false, "error" => $label . " must be 50 characters or less");
        }
    }

    $amounts = array();
    foreach (array("cost" => "Cost", "selling_price" => "Selling price") as $key => $label) {
        $raw = isset($post[$key]) && is_scalar($post[$key]) ? trim((string) $post[$key]) : "";
        if ($raw === "") {
            return array("ok" => false, "error" => $label . " is required");
        }
        $amount = purchase_money($raw);
        if ($amount === null || (float) str_replace(",", "", $raw) < 0) {
            return array("ok" => false, "error" => $label . " must be a valid amount of zero or more");
        }
        if ((float) $amount > 9999999999.99) {
            return array("ok" => false, "error" => $label . " is too large");
        }
        $amounts[$key] = $amount;
    }

    $barcode = $values["barcode"];
    $cost = $amounts["cost"];
    $selling = $amounts["selling_price"];
    $ids = array();
    $updating = false;

    $con->begin_transaction();
    try {
        $exists = $con->prepare("SELECT id, picture FROM item_master WHERE id = ? FOR UPDATE");
        $exists->bind_param("i", $itemId);
        $exists->execute();
        $current = $exists->get_result()->fetch_assoc();
        if (!$current) {
            return purchase_fail($con, "Item was not found");
        }
        $currentPicture = $current["picture"] !== null ? $current["picture"] : "";
        $picture = isset($post["picture"]) && is_string($post["picture"]) ? trim($post["picture"]) : $currentPicture;
        if ($picture !== "" && $picture !== $currentPicture && !item_picture_exists($picture)) {
            return purchase_fail($con, "The picture is missing. Upload it again or remove it");
        }

        foreach (array_keys(name_master_map()) as $key) {
            $made = purchase_ensure_name($con, $key, $values[$key]);
            if (!$made["ok"]) {
                return purchase_fail($con, $made["error"]);
            }
            $ids[$key] = $made["id"];
        }

        $otherId = purchase_find_item_id($con, $barcode, $ids, $cost);
        if ($otherId > 0 && $otherId !== $itemId) {
            return purchase_fail($con, "Item ID " . $otherId . " already has the same barcode, attributes and cost");
        }

        $updating = true;
        $update = $con->prepare("UPDATE item_master SET barcode = ?, brand_id = ?, product_id = ?, article_id = ?, color_id = ?, category_id = ?, size_id = ?, hsn_id = ?, tax_id = ?, mrp_id = ?, cost = ?, selling_price = ?, picture = NULLIF(?, '') WHERE id = ?");
        $update->bind_param(
            "siiiiiiiiisssi",
            $barcode,
            $ids["brand"],
            $ids["product"],
            $ids["article"],
            $ids["color"],
            $ids["category"],
            $ids["size"],
            $ids["hsn"],
            $ids["tax"],
            $ids["mrp"],
            $cost,
            $selling,
            $picture,
            $itemId
        );
        if (!$update->execute()) {
            if ($con->errno === 1062) {
                return purchase_item_conflict($con, $itemId, $barcode, $ids, $cost);
            }
            return purchase_fail($con, "Could not save the item");
        }
        $updating = false;
        if (!$con->commit()) {
            return purchase_fail($con, "Could not save the item");
        }
    } catch (mysqli_sql_exception $e) {
        if ($updating && (int) $e->getCode() === 1062) {
            return purchase_item_conflict($con, $itemId, $barcode, $ids, $cost);
        }
        error_log($e->getMessage());
        return purchase_fail($con, "Could not save the item");
    }
    return array("ok" => true, "id" => $itemId);
}

// Saved lines of a purchase bill, joined with the current identity of their item.
function purchase_saved_lines($con, $purchaseId, $lineId = 0) {
    $lines = array();
    $purchaseId = (int) $purchaseId;
    $lineId = (int) $lineId;
    if ($purchaseId <= 0) {
        return $lines;
    }
    $sql = "SELECT pi.id, pi.item_id, pi.selling_price, pi.cost, im.barcode,
            im.brand_id, im.product_id, im.article_id, im.color_id, im.category_id, im.size_id, im.hsn_id, im.tax_id, im.mrp_id
        FROM purchase_items pi
        JOIN item_master im ON im.id = pi.item_id
        WHERE pi.purchase_id = ?";
    if ($lineId > 0) {
        $stmt = $con->prepare($sql . " AND pi.id = ?");
        $stmt->bind_param("ii", $purchaseId, $lineId);
    } else {
        $stmt = $con->prepare($sql);
        $stmt->bind_param("i", $purchaseId);
    }
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $lines[(int) $row["id"]] = $row;
    }
    return $lines;
}

// Returns the original item ID when a saved line keeps its barcode, attributes and cost.
// The item's own cost may have been edited in Item Master since the bill was saved.
function purchase_kept_item_id($saved, $barcode, $ids, $cost) {
    if (!$saved || purchase_money($saved["cost"]) !== $cost) {
        return 0;
    }
    if (strcasecmp(trim($saved["barcode"]), $barcode) !== 0) {
        return 0;
    }
    foreach ($ids as $key => $id) {
        if ((int) $saved[$key . "_id"] !== (int) $id) {
            return 0;
        }
    }
    return (int) $saved["item_id"];
}

function purchase_save($con, $post) {
    $purchaseId = isset($post["purchase_id"]) ? (int) $post["purchase_id"] : 0;
    $supplierId = isset($post["supplier_id"]) ? (int) $post["supplier_id"] : 0;
    $invoiceNo = isset($post["invoice_no"]) ? trim($post["invoice_no"]) : "";
    $invoiceDate = isset($post["invoice_date"]) ? trim($post["invoice_date"]) : "";
    $invoiceAmount = purchase_money(isset($post["invoice_amount"]) ? $post["invoice_amount"] : "");

    if ($supplierId <= 0) {
        return array("ok" => false, "error" => "Choose a supplier");
    }
    if ($invoiceNo === "" || strlen($invoiceNo) > 50) {
        return array("ok" => false, "error" => "Invoice number is required");
    }
    if (!preg_match("/^\d{4}-\d{2}-\d{2}$/", $invoiceDate)) {
        return array("ok" => false, "error" => "Invoice date is required");
    }
    if ($invoiceAmount === null || (float) $invoiceAmount < 0) {
        return array("ok" => false, "error" => "Invoice amount is required");
    }

    $supplierStmt = $con->prepare("SELECT supp_id FROM supplier_master WHERE supp_id = ?");
    $supplierStmt->bind_param("i", $supplierId);
    $supplierStmt->execute();
    if (!$supplierStmt->get_result()->fetch_assoc()) {
        return array("ok" => false, "error" => "Choose a supplier");
    }

    if ($purchaseId > 0) {
        $exists = $con->prepare("SELECT id FROM purchase_header WHERE id = ?");
        $exists->bind_param("i", $purchaseId);
        $exists->execute();
        if (!$exists->get_result()->fetch_assoc()) {
            return array("ok" => false, "error" => "Purchase bill was not found");
        }
    }

    $con->begin_transaction();

    $savedLines = purchase_saved_lines($con, $purchaseId);
    $attributeKeys = array("brand", "product", "article", "color", "category", "size", "hsn", "tax", "mrp");
    $resolvedItems = array();
    $rawItems = isset($post["items"]) && is_array($post["items"]) ? $post["items"] : array();
    $sno = 0;
    foreach ($rawItems as $line) {
        if (!is_array($line)) {
            continue;
        }
        $barcode = isset($line["barcode"]) ? trim($line["barcode"]) : "";
        if ($barcode === "") {
            continue;
        }
        if (strlen($barcode) > 50) {
            return purchase_fail($con, "Barcode must be 50 characters or less");
        }
        $ids = array();
        foreach ($attributeKeys as $key) {
            $made = purchase_ensure_name($con, $key, isset($line[$key]) ? $line[$key] : "");
            if (!$made["ok"]) {
                return purchase_fail($con, $made["error"]);
            }
            $ids[$key] = $made["id"];
        }
        $selling = purchase_money(isset($line["selling_price"]) ? $line["selling_price"] : "");
        $cost = purchase_money(isset($line["cost"]) ? $line["cost"] : "");
        $qty = purchase_money(isset($line["qty"]) ? $line["qty"] : "");
        if ($selling === null || (float) $selling < 0) {
            return purchase_fail($con, "Selling price is required");
        }
        if ($cost === null || (float) $cost < 0) {
            return purchase_fail($con, "Cost is required");
        }
        if ($qty === null || (float) $qty <= 0) {
            return purchase_fail($con, "Quantity is required");
        }
        $amount = purchase_money((float) $cost * (float) $qty);
        $savedLineId = isset($line["saved_line_id"]) ? (int) $line["saved_line_id"] : 0;
        $saved = isset($savedLines[$savedLineId]) ? $savedLines[$savedLineId] : null;
        unset($savedLines[$savedLineId]);
        // An unchanged line price must not undo a selling price edited in Item Master.
        $keepSelling = $saved && purchase_money($saved["selling_price"]) === $selling;
        $itemId = purchase_kept_item_id($saved, $barcode, $ids, $cost);
        if ($itemId > 0) {
            if (!$keepSelling) {
                $update = $con->prepare("UPDATE item_master SET selling_price = ? WHERE id = ?");
                $update->bind_param("si", $selling, $itemId);
                if (!$update->execute()) {
                    return purchase_fail($con, "Could not save the item");
                }
            }
        } elseif ($keepSelling && purchase_find_item_id($con, $barcode, $ids, $cost) === (int) $saved["item_id"]) {
            $itemId = (int) $saved["item_id"];
        } else {
            $itemId = purchase_ensure_item($con, $barcode, $ids, $selling, $cost);
        }
        if ($itemId <= 0) {
            return purchase_fail($con, "Could not save the item");
        }
        $picture = isset($line["picture"]) && is_string($line["picture"]) ? trim($line["picture"]) : "";
        $pictureRemoved = isset($line["picture_removed"]) && (string) $line["picture_removed"] === "1";
        if ($picture !== "" || $pictureRemoved) {
            if ($picture !== "" && !item_picture_exists($picture) && purchase_item_picture($con, $itemId) !== $picture) {
                return purchase_fail($con, "The picture for barcode " . $barcode . " is missing. Upload it again or remove it");
            }
            if (!purchase_set_item_picture($con, $itemId, $picture)) {
                return purchase_fail($con, "Could not save the item picture");
            }
        }
        $sno++;
        $resolvedItems[] = array(
            "sno" => $sno,
            "item_id" => $itemId,
            "selling_price" => $selling,
            "cost" => $cost,
            "qty" => $qty,
            "amount" => $amount,
        );
    }
    if (count($resolvedItems) === 0) {
        return purchase_fail($con, "Add a purchase item");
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
            return purchase_fail($con, "Choose an add/less description");
        }
        if ($addAmount === null || $lessAmount === null || (float) $addAmount < 0 || (float) $lessAmount < 0) {
            return purchase_fail($con, "Add and less amounts must be zero or more");
        }
        if ((float) $addAmount > 0 && (float) $lessAmount > 0) {
            return purchase_fail($con, "Enter either add or less on a line");
        }
        if ($addAmount === "0.00" && $lessAmount === "0.00") {
            continue;
        }
        $ledgerStmt = $con->prepare("SELECT ledger_type FROM addless_master WHERE id = ?");
        $ledgerStmt->bind_param("i", $addlessId);
        $ledgerStmt->execute();
        $ledger = $ledgerStmt->get_result()->fetch_assoc();
        if (!$ledger) {
            return purchase_fail($con, "Choose an add/less description");
        }
        if ($ledger["ledger_type"] === "add" && (float) $lessAmount > 0) {
            return purchase_fail($con, "Addition ledgers accept an amount in Add only");
        }
        if ($ledger["ledger_type"] === "less" && (float) $addAmount > 0) {
            return purchase_fail($con, "Deduction ledgers accept an amount in Less only");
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
    $newQty = array();
    foreach ($resolvedItems as $line) {
        $totalQty += (float) $line["qty"];
        $totalAmount += (float) $line["amount"];
        $itemKey = $line["item_id"];
        if (!isset($newQty[$itemKey])) {
            $newQty[$itemKey] = 0.0;
        }
        $newQty[$itemKey] += (float) $line["qty"];
    }
    $totalQtyMoney = purchase_money($totalQty);
    $totalAmountMoney = purchase_money($totalAmount);
    $totalAddonMoney = purchase_money($totalAddon);
    $totalDeductionMoney = purchase_money($totalDeduction);
    $net = purchase_money((float) $totalAmountMoney - (float) $totalDeductionMoney + (float) $totalAddonMoney);
    if ($net !== $invoiceAmount) {
        return purchase_fail($con, "Invoice amount must match the net amount (" . $net . ")");
    }

    $oldQty = purchase_old_qty_map($con, $purchaseId);
    $itemIds = array_unique(array_merge(array_keys($oldQty), array_keys($newQty)));
    foreach ($itemIds as $itemId) {
        $old = isset($oldQty[$itemId]) ? (float) $oldQty[$itemId] : 0.0;
        $new = isset($newQty[$itemId]) ? (float) $newQty[$itemId] : 0.0;
        $delta = purchase_money($new - $old);
        if (!purchase_stock_apply($con, (int) $itemId, $delta)) {
            return purchase_fail($con, "Not enough stock to change this bill");
        }
    }

    if ($purchaseId > 0) {
        $update = $con->prepare("UPDATE purchase_header SET supplier_id = ?, invoice_no = ?, invoice_date = ?, invoice_amount = ?, total_qty = ?, total_amount = ?, total_deduction = ?, total_addon = ?, net_amount = ? WHERE id = ?");
        $update->bind_param(
            "issssssssi",
            $supplierId,
            $invoiceNo,
            $invoiceDate,
            $invoiceAmount,
            $totalQtyMoney,
            $totalAmountMoney,
            $totalDeductionMoney,
            $totalAddonMoney,
            $net,
            $purchaseId
        );
        if (!$update->execute()) {
            return purchase_fail($con, "Could not save the purchase");
        }
        $clearItems = $con->prepare("DELETE FROM purchase_items WHERE purchase_id = ?");
        $clearItems->bind_param("i", $purchaseId);
        $clearAddless = $con->prepare("DELETE FROM purchase_addless WHERE purchase_id = ?");
        $clearAddless->bind_param("i", $purchaseId);
        if (!$clearItems->execute() || !$clearAddless->execute()) {
            return purchase_fail($con, "Could not save the purchase");
        }
        $savedId = $purchaseId;
    } else {
        $grn = purchase_next_grn($con);
        $grnDate = date("Y-m-d");
        $insert = $con->prepare("INSERT INTO purchase_header (grn, grn_date, supplier_id, invoice_no, invoice_date, invoice_amount, total_qty, total_amount, total_deduction, total_addon, net_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $insert->bind_param(
            "ssissssssss",
            $grn,
            $grnDate,
            $supplierId,
            $invoiceNo,
            $invoiceDate,
            $invoiceAmount,
            $totalQtyMoney,
            $totalAmountMoney,
            $totalDeductionMoney,
            $totalAddonMoney,
            $net
        );
        if (!$insert->execute()) {
            return purchase_fail($con, "Could not save the purchase");
        }
        $savedId = (int) $con->insert_id;
    }

    $itemInsert = $con->prepare("INSERT INTO purchase_items (purchase_id, sno, item_id, selling_price, cost, qty, amount) VALUES (?, ?, ?, ?, ?, ?, ?)");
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
            return purchase_fail($con, "Could not save the purchase items");
        }
    }

    if (count($resolvedAddless) > 0) {
        $addInsert = $con->prepare("INSERT INTO purchase_addless (purchase_id, sno, addless_id, add_amount, less_amount) VALUES (?, ?, ?, ?, ?)");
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
                return purchase_fail($con, "Could not save add/less lines");
            }
        }
    }

    $con->commit();
    return array("ok" => true, "id" => $savedId);
}

function purchase_delete($con, $purchaseId) {
    $purchaseId = (int) $purchaseId;
    if ($purchaseId <= 0) {
        return array("ok" => false, "error" => "Purchase bill was not found");
    }
    $con->begin_transaction();
    $exists = $con->prepare("SELECT id FROM purchase_header WHERE id = ? FOR UPDATE");
    $exists->bind_param("i", $purchaseId);
    $exists->execute();
    if (!$exists->get_result()->fetch_assoc()) {
        return purchase_fail($con, "Purchase bill was not found");
    }
    $oldQty = purchase_old_qty_map($con, $purchaseId);
    foreach ($oldQty as $itemId => $qty) {
        if (!purchase_stock_apply($con, (int) $itemId, purchase_money(0 - (float) $qty))) {
            return purchase_fail($con, "Not enough stock to delete this bill");
        }
    }
    $delete = $con->prepare("DELETE FROM purchase_header WHERE id = ?");
    $delete->bind_param("i", $purchaseId);
    if (!$delete->execute()) {
        return purchase_fail($con, "Could not delete the purchase");
    }
    $con->commit();
    return array("ok" => true);
}

function purchase_fetch($con, $purchaseId) {
    $purchaseId = (int) $purchaseId;
    $stmt = $con->prepare("SELECT h.*, s.supplier_name FROM purchase_header h JOIN supplier_master s ON s.supp_id = h.supplier_id WHERE h.id = ?");
    $stmt->bind_param("i", $purchaseId);
    $stmt->execute();
    $header = $stmt->get_result()->fetch_assoc();
    if (!$header) {
        return null;
    }
    $itemsStmt = $con->prepare(
        "SELECT pi.id AS saved_line_id, pi.sno, pi.item_id, pi.selling_price, pi.cost, pi.qty, pi.amount, im.barcode, im.picture,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
            cat.name AS category, s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp
        FROM purchase_items pi
        JOIN item_master im ON im.id = pi.item_id
        JOIN brand_master b ON b.id = im.brand_id
        JOIN product_master p ON p.id = im.product_id
        JOIN article_master a ON a.id = im.article_id
        JOIN color_master c ON c.id = im.color_id
        JOIN category_master cat ON cat.id = im.category_id
        JOIN size_master s ON s.id = im.size_id
        JOIN hsn_master h ON h.id = im.hsn_id
        JOIN tax_master t ON t.id = im.tax_id
        JOIN mrp_master m ON m.id = im.mrp_id
        WHERE pi.purchase_id = ?
        ORDER BY pi.sno"
    );
    $itemsStmt->bind_param("i", $purchaseId);
    $itemsStmt->execute();
    $items = array();
    $itemResult = $itemsStmt->get_result();
    while ($row = $itemResult->fetch_assoc()) {
        $items[] = $row;
    }
    $addStmt = $con->prepare(
        "SELECT pa.sno, pa.addless_id, pa.add_amount, pa.less_amount, a.description, a.ledger_type
        FROM purchase_addless pa
        JOIN addless_master a ON a.id = pa.addless_id
        WHERE pa.purchase_id = ?
        ORDER BY pa.sno"
    );
    $addStmt->bind_param("i", $purchaseId);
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
