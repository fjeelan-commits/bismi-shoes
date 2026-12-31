<?php

function sales_hold_save($con, $post) {
    $holdId = isset($post["hold_id"]) ? (int) $post["hold_id"] : 0;
    $salesId = isset($post["sales_id"]) ? (int) $post["sales_id"] : 0;
    $customerId = isset($post["customer_id"]) ? (int) $post["customer_id"] : 0;
    $salesmanId = isset($post["salesman_id"]) ? (int) $post["salesman_id"] : 0;
    $printBill = (isset($post["print_bill"]) && (string) $post["print_bill"] === "1") ? 1 : 0;

    if ($salesId > 0) {
        return array("ok" => false, "error" => "A saved bill cannot be held");
    }
    if ($customerId <= 0) {
        return array("ok" => false, "error" => "Choose a customer");
    }
    if ($salesmanId <= 0) {
        return array("ok" => false, "error" => "Choose a salesman");
    }

    $customerStmt = $con->prepare("SELECT cust_id, state FROM customer_master WHERE cust_id = ?");
    $customerStmt->bind_param("i", $customerId);
    $customerStmt->execute();
    $customer = $customerStmt->get_result()->fetch_assoc();
    if (!$customer) {
        return array("ok" => false, "error" => "Choose a customer");
    }
    $salesmanStmt = $con->prepare("SELECT id FROM salesman_master WHERE id = ?");
    $salesmanStmt->bind_param("i", $salesmanId);
    $salesmanStmt->execute();
    if (!$salesmanStmt->get_result()->fetch_assoc()) {
        return array("ok" => false, "error" => "Choose a salesman");
    }

    $local = sales_is_local($customer["state"], sales_shop_state($con));
    $saleBuilt = sales_price_lines($con, isset($post["sales"]) ? $post["sales"] : array(), "sale", $local, 0);
    if (!$saleBuilt["ok"]) {
        return $saleBuilt;
    }
    $returnBuilt = sales_price_lines($con, isset($post["returns"]) ? $post["returns"] : array(), "return", $local, 0);
    if (!$returnBuilt["ok"]) {
        return $returnBuilt;
    }
    if (count($saleBuilt["lines"]) === 0 && count($returnBuilt["lines"]) === 0) {
        return array("ok" => false, "error" => "Add a sales or sales return line");
    }

    $salePercent = sales_side_money($post, "sale_discount_percent");
    $returnPercent = sales_side_money($post, "return_discount_percent");
    if ($salePercent === null || (float) $salePercent < 0 || (float) $salePercent > 99) {
        return array("ok" => false, "error" => "Sale discount percent must be between 0 and 99");
    }
    if ($returnPercent === null || (float) $returnPercent < 0 || (float) $returnPercent > 100) {
        return array("ok" => false, "error" => "Discount percent must be between 0 and 100");
    }

    $saleSide = sales_finish_side(
        $saleBuilt["lines"],
        $salePercent,
        isset($post["sale_others"]) ? $post["sale_others"] : "0",
        $local,
        false
    );
    if (!$saleSide["ok"]) {
        return $saleSide;
    }
    $returnSide = sales_finish_side(
        $returnBuilt["lines"],
        $returnPercent,
        isset($post["return_others"]) ? $post["return_others"] : "0",
        $local,
        true
    );
    if (!$returnSide["ok"]) {
        return $returnSide;
    }

    $billAmount = sales_rupee((float) $saleSide["amount"] - (float) $returnSide["amount"]);
    $qtyTotal = 0.0;
    foreach ($saleBuilt["lines"] as $line) {
        $qtyTotal += (float) $line["qty"];
    }
    foreach ($returnBuilt["lines"] as $line) {
        $qtyTotal -= (float) $line["qty"];
    }
    $qtyTotal = purchase_money($qtyTotal);

    $payments = array("cash" => "0.00", "card" => "0.00", "upi" => "0.00");
    foreach (array("cash", "card", "upi") as $mode) {
        $raw = isset($post["pay_" . $mode]) ? $post["pay_" . $mode] : "0";
        $amount = purchase_money($raw === "" ? "0" : $raw);
        if ($amount === null || (float) $amount < 0 || (float) $amount != round((float) $amount, 0)) {
            return array("ok" => false, "error" => "Cash, card, and UPI must be whole numbers of 0 or more");
        }
        $payments[$mode] = sales_rupee($amount);
    }

    $saleOthers = purchase_money(isset($post["sale_others"]) ? $post["sale_others"] : "0");
    $returnOthers = purchase_money(isset($post["return_others"]) ? $post["return_others"] : "0");
    if ($saleOthers === null || $returnOthers === null) {
        return array("ok" => false, "error" => "Others amount is not a number");
    }

    $con->begin_transaction();
    if ($holdId > 0) {
        $lock = $con->prepare("SELECT id FROM sales_hold WHERE id = ? FOR UPDATE");
        $lock->bind_param("i", $holdId);
        $lock->execute();
        if (!$lock->get_result()->fetch_assoc()) {
            return purchase_fail($con, "Held bill was not found");
        }
        $update = $con->prepare("UPDATE sales_hold SET customer_id = ?, salesman_id = ?, print_bill = ?, sale_discount_percent = ?, sale_others = ?, return_discount_percent = ?, return_others = ?, pay_cash = ?, pay_card = ?, pay_upi = ?, bill_amount = ?, qty_total = ? WHERE id = ?");
        $update->bind_param(
            "iiisssssssssi",
            $customerId,
            $salesmanId,
            $printBill,
            $salePercent,
            $saleOthers,
            $returnPercent,
            $returnOthers,
            $payments["cash"],
            $payments["card"],
            $payments["upi"],
            $billAmount,
            $qtyTotal,
            $holdId
        );
        if (!$update->execute()) {
            return purchase_fail($con, "Could not hold the bill");
        }
        $clear = $con->prepare("DELETE FROM sales_hold_lines WHERE hold_id = ?");
        $clear->bind_param("i", $holdId);
        if (!$clear->execute()) {
            return purchase_fail($con, "Could not hold the bill");
        }
    } else {
        $insert = $con->prepare("INSERT INTO sales_hold (customer_id, salesman_id, print_bill, sale_discount_percent, sale_others, return_discount_percent, return_others, pay_cash, pay_card, pay_upi, bill_amount, qty_total) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $insert->bind_param(
            "iiisssssssss",
            $customerId,
            $salesmanId,
            $printBill,
            $salePercent,
            $saleOthers,
            $returnPercent,
            $returnOthers,
            $payments["cash"],
            $payments["card"],
            $payments["upi"],
            $billAmount,
            $qtyTotal
        );
        if (!$insert->execute()) {
            return purchase_fail($con, "Could not hold the bill");
        }
        $holdId = (int) $con->insert_id;
    }

    $lineInsert = $con->prepare("INSERT INTO sales_hold_lines (hold_id, line_type, sno, item_id, selling_price, land_cost, qty, discount_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $sno = array("sale" => 0, "return" => 0);
    $allLines = array_merge($saleBuilt["lines"], $returnBuilt["lines"]);
    foreach ($allLines as $line) {
        $sno[$line["line_type"]]++;
        $lineNo = $sno[$line["line_type"]];
        $lineDiscount = isset($line["discount_amount"]) ? $line["discount_amount"] : "0.00";
        $lineInsert->bind_param(
            "isiissss",
            $holdId,
            $line["line_type"],
            $lineNo,
            $line["item_id"],
            $line["selling_price"],
            $line["land_cost"],
            $line["qty"],
            $lineDiscount
        );
        if (!$lineInsert->execute()) {
            return purchase_fail($con, "Could not hold the bill lines");
        }
    }

    $con->commit();
    return array("ok" => true, "id" => $holdId);
}

function sales_hold_list($con) {
    $rows = array();
    $result = $con->query(
        "SELECT h.id, h.upd_date, h.qty_total, h.bill_amount, c.customer_name, sm.salesman_name
        FROM sales_hold h
        JOIN customer_master c ON c.cust_id = h.customer_id
        JOIN salesman_master sm ON sm.id = h.salesman_id
        ORDER BY h.upd_date DESC, h.id DESC"
    );
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $rows[] = array(
                "id" => (int) $row["id"],
                "held_at" => $row["upd_date"],
                "customer_name" => $row["customer_name"],
                "salesman_name" => $row["salesman_name"],
                "qty_total" => $row["qty_total"],
                "bill_amount" => $row["bill_amount"],
            );
        }
    }
    return $rows;
}

function sales_hold_fetch($con, $holdId) {
    $holdId = (int) $holdId;
    $stmt = $con->prepare(
        "SELECT h.*, c.customer_name, c.state AS customer_state, sm.salesman_name
        FROM sales_hold h
        JOIN customer_master c ON c.cust_id = h.customer_id
        JOIN salesman_master sm ON sm.id = h.salesman_id
        WHERE h.id = ?"
    );
    $stmt->bind_param("i", $holdId);
    $stmt->execute();
    $header = $stmt->get_result()->fetch_assoc();
    if (!$header) {
        return null;
    }

    $linesStmt = $con->prepare(
        "SELECT sl.*, im.barcode, im.picture,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
            cat.name AS category, s.name AS size, hsn.name AS hsn, m.name AS mrp,
            COALESCE(st.qty_on_hand, 0) AS qty_on_hand
        FROM sales_hold_lines sl
        JOIN item_master im ON im.id = sl.item_id
        JOIN brand_master b ON b.id = im.brand_id
        JOIN product_master p ON p.id = im.product_id
        JOIN article_master a ON a.id = im.article_id
        JOIN color_master c ON c.id = im.color_id
        JOIN category_master cat ON cat.id = im.category_id
        JOIN size_master s ON s.id = im.size_id
        JOIN hsn_master hsn ON hsn.id = im.hsn_id
        JOIN mrp_master m ON m.id = im.mrp_id
        LEFT JOIN stock st ON st.item_id = im.id
        WHERE sl.hold_id = ?
        ORDER BY sl.line_type, sl.sno"
    );
    $linesStmt->bind_param("i", $holdId);
    $linesStmt->execute();
    $sales = array();
    $returns = array();
    $result = $linesStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["description"] = sales_describe($row);
        $row["discount_amount"] = purchase_money($row["discount_amount"]);
        if ($row["line_type"] === "return") {
            $returns[] = $row;
        } else {
            $sales[] = $row;
        }
    }
    $header["sales"] = $sales;
    $header["returns"] = $returns;
    return $header;
}

function sales_hold_delete($con, $holdId) {
    $holdId = (int) $holdId;
    if ($holdId <= 0) {
        return array("ok" => false, "error" => "Held bill was not found");
    }
    $stmt = $con->prepare("DELETE FROM sales_hold WHERE id = ?");
    $stmt->bind_param("i", $holdId);
    if (!$stmt->execute() || $stmt->affected_rows < 1) {
        return array("ok" => false, "error" => "Held bill was not found");
    }
    return array("ok" => true);
}
