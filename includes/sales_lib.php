<?php

require_once DIR_URL . "includes/purchase_lib.php";
require_once DIR_URL . "includes/sales_hold_lib.php";

function sales_h($value) {
    return purchase_h($value);
}

// Footwear GST uses the pair's tax-inclusive sale value after discount, not MRP.
// 5% applies when that pair value is Rs 2,500 or less before GST (Rs 2,625 inclusive).
function sales_footwear_slab($pairInclusive) {
    $inclusive = (float) purchase_money($pairInclusive);
    $taxableAt5 = round($inclusive / 1.05, 2);
    if ($taxableAt5 <= 2500) {
        return array("tax_rate" => 5.0, "tax_name" => "G5");
    }
    return array("tax_rate" => 18.0, "tax_name" => "G18");
}

function sales_pair_inclusive($lineNet, $qty) {
    $qtyValue = (float) $qty;
    if ($qtyValue <= 0) {
        return "0.00";
    }
    return purchase_money((float) $lineNet / $qtyValue);
}

function sales_norm_state($state) {
    $state = strtolower(trim(preg_replace("/\s+/", " ", (string) $state)));
    if ($state === "tn" || $state === "tamilnadu" || $state === "tamil nadu") {
        return "tamil nadu";
    }
    return $state;
}

function sales_shop_state($con) {
    $result = $con->query("SELECT state FROM company_master ORDER BY id LIMIT 1");
    if ($result && ($row = $result->fetch_assoc()) && trim((string) $row["state"]) !== "") {
        return $row["state"];
    }
    return "Tamil Nadu";
}

function sales_is_local($customerState, $shopState) {
    $customer = sales_norm_state($customerState);
    if ($customer === "") {
        return true;
    }
    return $customer === sales_norm_state($shopState);
}

function sales_split_inclusive($inclusive, $ratePercent, $local) {
    $net = (float) purchase_money($inclusive);
    $rate = (float) $ratePercent;
    if ($rate < 0) {
        $rate = 0;
    }
    $taxable = round($net / (1 + ($rate / 100)), 2);
    $gst = round($net - $taxable, 2);
    if ($local) {
        $cgst = round($gst / 2, 2);
        $sgst = round($gst - $cgst, 2);
        $igst = 0.0;
    } else {
        $igst = $gst;
        $cgst = 0.0;
        $sgst = 0.0;
    }
    return array(
        "taxable" => purchase_money($taxable),
        "tax_rate" => purchase_money($rate),
        "igst" => purchase_money($igst),
        "cgst" => purchase_money($cgst),
        "sgst" => purchase_money($sgst),
    );
}

function sales_next_bill($con) {
    $prefix = purchase_fy_prefix();
    $pattern = $prefix . "______";
    $stmt = $con->prepare("SELECT bill_no FROM sales_header WHERE bill_no LIKE ? ORDER BY bill_no DESC LIMIT 1 FOR UPDATE");
    $stmt->bind_param("s", $pattern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["bill_no"]) >= 10) {
        $seq = (int) substr($row["bill_no"], 4);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function sales_preview_bill($con) {
    $prefix = purchase_fy_prefix();
    $pattern = $prefix . "______";
    $stmt = $con->prepare("SELECT bill_no FROM sales_header WHERE bill_no LIKE ? ORDER BY bill_no DESC LIMIT 1");
    $stmt->bind_param("s", $pattern);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $seq = 0;
    if ($row && strlen($row["bill_no"]) >= 10) {
        $seq = (int) substr($row["bill_no"], 4);
    }
    $seq++;
    return $prefix . str_pad((string) $seq, 6, "0", STR_PAD_LEFT);
}

function sales_item_select_sql() {
    return "SELECT im.id, im.barcode, im.picture, im.selling_price, im.cost AS land_cost,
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

function sales_describe($row) {
    // return $row["barcode"]."/".$row["brand"] . "/" . $row["product"] . "/" . $row["article"] . "/" . $row["color"] . "/" . $row["category"] . "/" . $row["size"];
    // return $row["barcode"] ."/". $row["article"] . "/" . $row["color"]." ";
    return $row["article"] ."/". $row["color"] . "/" . $row["size"]." ";
}

function sales_old_qty_map($con, $salesId) {
    $map = array();
    if ($salesId <= 0) {
        return $map;
    }
    $stmt = $con->prepare("SELECT item_id, line_type, SUM(qty) AS qty FROM sales_lines WHERE sales_id = ? GROUP BY item_id, line_type");
    $stmt->bind_param("i", $salesId);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $itemId = (int) $row["item_id"];
        if (!isset($map[$itemId])) {
            $map[$itemId] = array("sale" => 0.0, "return" => 0.0);
        }
        $map[$itemId][$row["line_type"]] = (float) $row["qty"];
    }
    return $map;
}

function sales_side_money($post, $key) {
    $raw = isset($post[$key]) ? $post[$key] : "0";
    return purchase_money($raw);
}

function sales_allocate($lines, $discountAmount) {
    $gross = 0.0;
    $last = -1;
    foreach ($lines as $index => $line) {
        $gross += (float) $line["amount"];
        if ((float) $line["amount"] > 0) {
            $last = $index;
        }
    }
    $discount = (float) purchase_money($discountAmount);
    $shares = array();
    foreach ($lines as $index => $line) {
        $shares[$index] = 0.0;
    }
    if ($gross <= 0 || $discount <= 0 || $last < 0) {
        return $shares;
    }
    $assigned = 0.0;
    foreach ($lines as $index => $line) {
        if ($index === $last) {
            $shares[$index] = round($discount - $assigned, 2);
        } else {
            $share = round((float) $line["amount"] / $gross * $discount, 2);
            $shares[$index] = $share;
            $assigned += $share;
        }
    }
    return $shares;
}

function sales_shows_cost($line, $cost) {
    $shownCost = isset($line["land_cost"]) && is_scalar($line["land_cost"]) ? trim((string) $line["land_cost"]) : "";
    return $shownCost !== "" && purchase_money($shownCost) === purchase_money($cost);
}

// Pairs submitted lines with the lines already saved on the bill, keyed by submitted index.
// The cost shown on screen only chooses between saved lines; it is never trusted as a value.
function sales_match_saved_lines($con, $salesId, $rawLines, $lineType) {
    $salesId = (int) $salesId;
    $matched = array();
    if ($salesId <= 0 || !is_array($rawLines)) {
        return $matched;
    }
    $stmt = $con->prepare(
        "SELECT sl.item_id, sl.land_cost, sl.tax_name, sl.tax_rate, im.cost AS master_cost
        FROM sales_lines sl
        JOIN item_master im ON im.id = sl.item_id
        WHERE sl.sales_id = ? AND sl.line_type = ?
        ORDER BY sl.sno"
    );
    $stmt->bind_param("is", $salesId, $lineType);
    $stmt->execute();
    $saved = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    foreach (array(true, false) as $exact) {
        foreach ($rawLines as $index => $line) {
            if (!is_array($line) || isset($matched[$index])) {
                continue;
            }
            $itemId = isset($line["item_id"]) ? (int) $line["item_id"] : 0;
            foreach ($saved as $key => $row) {
                if ((int) $row["item_id"] !== $itemId) {
                    continue;
                }
                if ($exact && !sales_shows_cost($line, $row["land_cost"])) {
                    continue;
                }
                // A line freshly picked from the lookup shows the current master cost.
                if (!$exact && sales_shows_cost($line, $row["master_cost"])) {
                    break;
                }
                $matched[$index] = $row;
                unset($saved[$key]);
                break;
            }
        }
    }
    return $matched;
}

function sales_price_lines($con, $rawLines, $lineType, $local, $salesId = 0) {
    $resolved = array();
    if (!is_array($rawLines)) {
        return array("ok" => true, "lines" => $resolved);
    }
    $label = $lineType === "return" ? "Sales return" : "Sales";
    $savedLines = sales_match_saved_lines($con, $salesId, $rawLines, $lineType);
    foreach ($rawLines as $index => $line) {
        if (!is_array($line)) {
            continue;
        }
        $itemId = isset($line["item_id"]) ? (int) $line["item_id"] : 0;
        $barcode = isset($line["barcode"]) ? trim($line["barcode"]) : "";
        $qtyRaw = isset($line["qty"]) ? trim((string) $line["qty"]) : "";
        $priceRaw = isset($line["selling_price"]) ? trim((string) $line["selling_price"]) : "";
        $discRaw = isset($line["discount_amount"]) ? trim((string) $line["discount_amount"]) : "";
        if ($itemId <= 0 && $barcode === "" && $qtyRaw === "" && $priceRaw === "") {
            continue;
        }
        if ($itemId <= 0) {
            return array("ok" => false, "error" => $label . ": pick the item from the barcode list");
        }
        $selling = purchase_money($priceRaw);
        $qty = purchase_money($qtyRaw);
        $lineDiscount = purchase_money($discRaw === "" ? "0" : $discRaw);
        if ($selling === null || (float) $selling < 0) {
            return array("ok" => false, "error" => $label . ": selling price is required");
        }
        if ($qty === null || (float) $qty <= 0) {
            return array("ok" => false, "error" => $label . ": quantity is required");
        }
        $gross = (float) $selling * (float) $qty;
        if ($lineDiscount === null || (float) $lineDiscount < 0 || (float) $lineDiscount != round((float) $lineDiscount, 0) || ((float) $lineDiscount >= $gross && ($gross > 0 || (float) $lineDiscount > 0))) {
            return array("ok" => false, "error" => $label . ": discount amount must be a whole number less than the selling amount");
        }
        $lineDiscount = sales_rupee($lineDiscount);
        $stmt = $con->prepare("SELECT im.id, im.cost FROM item_master im WHERE im.id = ?");
        $stmt->bind_param("i", $itemId);
        $stmt->execute();
        $item = $stmt->get_result()->fetch_assoc();
        if (!$item) {
            return array("ok" => false, "error" => $label . ": item was not found");
        }
        $land = purchase_money($item["cost"]);
        if (isset($savedLines[$index])) {
            $land = purchase_money($savedLines[$index]["land_cost"]);
        }
        $amount = purchase_money($gross - (float) $lineDiscount);
        $resolved[] = array(
            "line_type" => $lineType,
            "item_id" => $itemId,
            "selling_price" => $selling,
            "land_cost" => $land,
            "qty" => $qty,
            "amount" => $amount,
            "discount_percent" => "0.00",
            "discount_amount" => $lineDiscount,
            "tax_name" => "",
            "tax_rate_number" => 0.0,
            "profit_amount" => "0.00",
            "profit_percent" => "0.00",
        );
    }
    return array("ok" => true, "lines" => $resolved);
}

function sales_rupee($value) {
    return purchase_money(round((float) $value, 0));
}

function sales_finish_side($lines, $discountPercent, $others, $local, $roundGross = false) {
    $gross = 0.0;
    foreach ($lines as $line) {
        $gross += (float) $line["amount"];
    }
    $grossMoney = $roundGross ? sales_rupee($gross) : purchase_money($gross);
    $percent = purchase_money($discountPercent);
    if ($percent === null || (float) $percent < 0 || (float) $percent > 100) {
        return array("ok" => false, "error" => "Discount percent must be between 0 and 100");
    }
    $othersMoney = purchase_money($others);
    if ($othersMoney === null) {
        return array("ok" => false, "error" => "Others amount is not a number");
    }
    $discount = sales_rupee((float) $grossMoney * (float) $percent / 100);
    $discountCap = $roundGross ? (float) $grossMoney : floor((float) $grossMoney);
    if ((float) $discount > $discountCap) {
        $discount = purchase_money($discountCap);
    }
    $shares = sales_allocate($lines, $discount);
    $taxable = 0.0;
    $cgst = 0.0;
    $sgst = 0.0;
    $igst = 0.0;
    foreach ($lines as $index => $line) {
        $share = purchase_money($shares[$index]);
        $net = purchase_money((float) $line["amount"] - (float) $share);
        $slab = sales_footwear_slab(sales_pair_inclusive($net, $line["qty"]));
        $tax = sales_split_inclusive($net, $slab["tax_rate"], $local);
        $costTotal = (float) $line["land_cost"] * (float) $line["qty"];
        $profitAmount = purchase_money((float) $net - $costTotal);
        $profitPercent = "0.00";
        if ((float) $net > 0) {
            $profitPercent = purchase_money((((float) $net - $costTotal) / (float) $net) * 100);
        }
        $lines[$index]["discount_share"] = $share;
        $lines[$index]["taxable"] = $tax["taxable"];
        $lines[$index]["tax_name"] = $slab["tax_name"];
        $lines[$index]["tax_rate"] = $tax["tax_rate"];
        $lines[$index]["tax_rate_number"] = $slab["tax_rate"];
        $lines[$index]["igst"] = $tax["igst"];
        $lines[$index]["cgst"] = $tax["cgst"];
        $lines[$index]["sgst"] = $tax["sgst"];
        $lines[$index]["profit_amount"] = $profitAmount;
        $lines[$index]["profit_percent"] = $profitPercent;
        $taxable += (float) $tax["taxable"];
        $cgst += (float) $tax["cgst"];
        $sgst += (float) $tax["sgst"];
        $igst += (float) $tax["igst"];
    }
    $amount = sales_rupee((float) $grossMoney - (float) $discount + (float) $othersMoney);
    return array(
        "ok" => true,
        "lines" => $lines,
        "gross" => $grossMoney,
        "discount_percent" => $percent,
        "discount_amount" => $discount,
        "others" => $othersMoney,
        "amount" => $amount,
        "taxable" => purchase_money($taxable),
        "cgst" => purchase_money($cgst),
        "sgst" => purchase_money($sgst),
        "igst" => purchase_money($igst),
    );
}

function sales_save($con, $post) {
    $salesId = isset($post["sales_id"]) ? (int) $post["sales_id"] : 0;
    $customerId = isset($post["customer_id"]) ? (int) $post["customer_id"] : 0;
    $salesmanId = isset($post["salesman_id"]) ? (int) $post["salesman_id"] : 0;
    $printBill = (isset($post["print_bill"]) && (string) $post["print_bill"] === "1") ? 1 : 0;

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

    if ($salesId > 0) {
        $exists = $con->prepare("SELECT id FROM sales_header WHERE id = ?");
        $exists->bind_param("i", $salesId);
        $exists->execute();
        if (!$exists->get_result()->fetch_assoc()) {
            return array("ok" => false, "error" => "Sales bill was not found");
        }
    }

    $local = sales_is_local($customer["state"], sales_shop_state($con));
    $saleBuilt = sales_price_lines($con, isset($post["sales"]) ? $post["sales"] : array(), "sale", $local, $salesId);
    if (!$saleBuilt["ok"]) {
        return $saleBuilt;
    }
    $returnBuilt = sales_price_lines($con, isset($post["returns"]) ? $post["returns"] : array(), "return", $local, $salesId);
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
    if ((float) $saleSide["discount_amount"] != round((float) $saleSide["discount_amount"], 0)) {
        return array("ok" => false, "error" => "Sale discount must be a whole number");
    }
    if ((float) $saleSide["discount_amount"] > 0 && (float) $saleSide["discount_amount"] >= (float) $billAmount) {
        return array("ok" => false, "error" => "Sale discount must be a whole number less than Bill amount");
    }
    $payments = array();
    $paid = 0.0;
    foreach (array("cash", "card", "upi") as $mode) {
        $raw = isset($post["pay_" . $mode]) ? $post["pay_" . $mode] : "0";
        $amount = purchase_money($raw === "" ? "0" : $raw);
        if ($amount === null) {
            return array("ok" => false, "error" => "Payment amounts must be numbers");
        }
        if ((float) $amount < 0 || (float) $amount != round((float) $amount, 0)) {
            return array("ok" => false, "error" => "Cash, card, and UPI must be whole numbers of 0 or more");
        }
        $amount = sales_rupee($amount);
        $payments[$mode] = $amount;
        $paid += (float) $amount;
    }
    if (purchase_money($paid) !== $billAmount) {
        return array("ok" => false, "error" => "Cash, card, and UPI must add up to the bill amount (" . $billAmount . ")");
    }

    $con->begin_transaction();

    $oldMap = array();
    if ($salesId > 0) {
        $lock = $con->prepare("SELECT id FROM sales_header WHERE id = ? FOR UPDATE");
        $lock->bind_param("i", $salesId);
        $lock->execute();
        if (!$lock->get_result()->fetch_assoc()) {
            return purchase_fail($con, "Sales bill was not found");
        }
        $oldMap = sales_old_qty_map($con, $salesId);
    }

    $newMap = array();
    $allLines = array_merge($saleSide["lines"], $returnSide["lines"]);
    foreach ($allLines as $line) {
        $itemId = $line["item_id"];
        if (!isset($newMap[$itemId])) {
            $newMap[$itemId] = array("sale" => 0.0, "return" => 0.0);
        }
        $newMap[$itemId][$line["line_type"]] += (float) $line["qty"];
    }
    $itemIds = array_unique(array_merge(array_keys($oldMap), array_keys($newMap)));
    foreach ($itemIds as $itemId) {
        $oldSale = isset($oldMap[$itemId]) ? $oldMap[$itemId]["sale"] : 0.0;
        $oldReturn = isset($oldMap[$itemId]) ? $oldMap[$itemId]["return"] : 0.0;
        $newSale = isset($newMap[$itemId]) ? $newMap[$itemId]["sale"] : 0.0;
        $newReturn = isset($newMap[$itemId]) ? $newMap[$itemId]["return"] : 0.0;
        $delta = ($newReturn - $newSale) - ($oldReturn - $oldSale);
        if (!purchase_stock_apply($con, (int) $itemId, $delta)) {
            return purchase_fail($con, "Not enough stock for this bill");
        }
    }

    if ($salesId > 0) {
        $update = $con->prepare("UPDATE sales_header SET customer_id = ?, salesman_id = ?, print_bill = ?, sale_discount_percent = ?, sale_discount_amount = ?, sale_others = ?, sale_gross = ?, sale_amount = ?, return_discount_percent = ?, return_discount_amount = ?, return_others = ?, return_gross = ?, return_amount = ?, bill_amount = ? WHERE id = ?");
        $update->bind_param(
            "iiisssssssssssi",
            $customerId,
            $salesmanId,
            $printBill,
            $saleSide["discount_percent"],
            $saleSide["discount_amount"],
            $saleSide["others"],
            $saleSide["gross"],
            $saleSide["amount"],
            $returnSide["discount_percent"],
            $returnSide["discount_amount"],
            $returnSide["others"],
            $returnSide["gross"],
            $returnSide["amount"],
            $billAmount,
            $salesId
        );
        if (!$update->execute()) {
            return purchase_fail($con, "Could not save the bill");
        }
        $clearLines = $con->prepare("DELETE FROM sales_lines WHERE sales_id = ?");
        $clearLines->bind_param("i", $salesId);
        $clearPay = $con->prepare("DELETE FROM sales_payments WHERE sales_id = ?");
        $clearPay->bind_param("i", $salesId);
        if (!$clearLines->execute() || !$clearPay->execute()) {
            return purchase_fail($con, "Could not save the bill");
        }
        $savedId = $salesId;
    } else {
        $billNo = sales_next_bill($con);
        $billDate = date("Y-m-d");
        $insert = $con->prepare("INSERT INTO sales_header (bill_no, bill_date, customer_id, salesman_id, print_bill, sale_discount_percent, sale_discount_amount, sale_others, sale_gross, sale_amount, return_discount_percent, return_discount_amount, return_others, return_gross, return_amount, bill_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $insert->bind_param(
            "ssiiisssssssssss",
            $billNo,
            $billDate,
            $customerId,
            $salesmanId,
            $printBill,
            $saleSide["discount_percent"],
            $saleSide["discount_amount"],
            $saleSide["others"],
            $saleSide["gross"],
            $saleSide["amount"],
            $returnSide["discount_percent"],
            $returnSide["discount_amount"],
            $returnSide["others"],
            $returnSide["gross"],
            $returnSide["amount"],
            $billAmount
        );
        if (!$insert->execute()) {
            return purchase_fail($con, "Could not save the bill");
        }
        $savedId = (int) $con->insert_id;
    }

    $lineInsert = $con->prepare("INSERT INTO sales_lines (sales_id, line_type, sno, item_id, selling_price, land_cost, qty, amount, discount_percent, discount_amount, discount_share, taxable, tax_name, tax_rate, igst, cgst, sgst, profit_amount, profit_percent) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $sno = array("sale" => 0, "return" => 0);
    foreach ($allLines as $line) {
        $sno[$line["line_type"]]++;
        $lineNo = $sno[$line["line_type"]];
        $linePercent = isset($line["discount_percent"]) ? $line["discount_percent"] : "0.00";
        $lineDiscountAmount = isset($line["discount_amount"]) ? $line["discount_amount"] : "0.00";
        $lineInsert->bind_param(
            "isiisssssssssssssss",
            $savedId,
            $line["line_type"],
            $lineNo,
            $line["item_id"],
            $line["selling_price"],
            $line["land_cost"],
            $line["qty"],
            $line["amount"],
            $linePercent,
            $lineDiscountAmount,
            $line["discount_share"],
            $line["taxable"],
            $line["tax_name"],
            $line["tax_rate"],
            $line["igst"],
            $line["cgst"],
            $line["sgst"],
            $line["profit_amount"],
            $line["profit_percent"]
        );
        if (!$lineInsert->execute()) {
            return purchase_fail($con, "Could not save the bill lines");
        }
    }

    $payInsert = $con->prepare("INSERT INTO sales_payments (sales_id, pay_mode, amount) VALUES (?, ?, ?)");
    foreach ($payments as $mode => $amount) {
        if ($amount === "0.00") {
            continue;
        }
        $payInsert->bind_param("iss", $savedId, $mode, $amount);
        if (!$payInsert->execute()) {
            return purchase_fail($con, "Could not save the payment split");
        }
    }

    $holdId = isset($post["hold_id"]) ? (int) $post["hold_id"] : 0;
    if ($salesId <= 0 && $holdId > 0) {
        $holdDelete = $con->prepare("DELETE FROM sales_hold WHERE id = ?");
        $holdDelete->bind_param("i", $holdId);
        if (!$holdDelete->execute()) {
            return purchase_fail($con, "Could not clear the held bill");
        }
    }

    $con->commit();
    return array("ok" => true, "id" => $savedId, "print" => $printBill === 1);
}

function sales_delete($con, $salesId) {
    $salesId = (int) $salesId;
    if ($salesId <= 0) {
        return array("ok" => false, "error" => "Sales bill was not found");
    }
    $con->begin_transaction();
    $exists = $con->prepare("SELECT id FROM sales_header WHERE id = ? FOR UPDATE");
    $exists->bind_param("i", $salesId);
    $exists->execute();
    if (!$exists->get_result()->fetch_assoc()) {
        return purchase_fail($con, "Sales bill was not found");
    }
    $oldMap = sales_old_qty_map($con, $salesId);
    foreach ($oldMap as $itemId => $qty) {
        $delta = $qty["sale"] - $qty["return"];
        if (!purchase_stock_apply($con, (int) $itemId, $delta)) {
            return purchase_fail($con, "Not enough stock to delete this bill");
        }
    }
    $delete = $con->prepare("DELETE FROM sales_header WHERE id = ?");
    $delete->bind_param("i", $salesId);
    if (!$delete->execute()) {
        return purchase_fail($con, "Could not delete the bill");
    }
    $con->commit();
    return array("ok" => true);
}

function sales_fetch($con, $salesId) {
    $salesId = (int) $salesId;
    $stmt = $con->prepare(
        "SELECT h.*, c.customer_name, c.state AS customer_state, c.gst AS customer_gst, c.contact AS customer_contact,
        c.city AS customer_city,
            sm.salesman_name, sm.contact AS salesman_contact
        FROM sales_header h
        JOIN customer_master c ON c.cust_id = h.customer_id
        JOIN salesman_master sm ON sm.id = h.salesman_id
        WHERE h.id = ?"
    );
    $stmt->bind_param("i", $salesId);
    $stmt->execute();
    $header = $stmt->get_result()->fetch_assoc();
    if (!$header) {
        return null;
    }
    $linesStmt = $con->prepare(
        "SELECT sl.*, im.barcode, im.picture,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color,
            cat.name AS category, s.name AS size, h.name AS hsn, m.name AS mrp,
            COALESCE(st.qty_on_hand, 0) AS qty_on_hand
        FROM sales_lines sl
        JOIN item_master im ON im.id = sl.item_id
        JOIN brand_master b ON b.id = im.brand_id
        JOIN product_master p ON p.id = im.product_id
        JOIN article_master a ON a.id = im.article_id
        JOIN color_master c ON c.id = im.color_id
        JOIN category_master cat ON cat.id = im.category_id
        JOIN size_master s ON s.id = im.size_id
        JOIN hsn_master h ON h.id = im.hsn_id
        JOIN mrp_master m ON m.id = im.mrp_id
        LEFT JOIN stock st ON st.item_id = im.id
        WHERE sl.sales_id = ?
        ORDER BY sl.line_type, sl.sno"
    );
    $linesStmt->bind_param("i", $salesId);
    $linesStmt->execute();
    $sales = array();
    $returns = array();
    $result = $linesStmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row["description"] = sales_describe($row);
        $savedDiscount = isset($row["discount_amount"]) ? (float) $row["discount_amount"] : 0.0;
        $savedPercent = isset($row["discount_percent"]) ? (float) $row["discount_percent"] : 0.0;
        if ($savedDiscount == 0.0 && $savedPercent > 0.0) {
            $row["discount_amount"] = purchase_money((float) $row["selling_price"] * (float) $row["qty"] * $savedPercent / 100);
        } else {
            $row["discount_amount"] = purchase_money($savedDiscount);
        }
        if ($row["line_type"] === "return") {
            $returns[] = $row;
        } else {
            $sales[] = $row;
        }
    }
    $payStmt = $con->prepare("SELECT pay_mode, amount FROM sales_payments WHERE sales_id = ?");
    $payStmt->bind_param("i", $salesId);
    $payStmt->execute();
    $payments = array("cash" => "0.00", "card" => "0.00", "upi" => "0.00");
    $payResult = $payStmt->get_result();
    while ($row = $payResult->fetch_assoc()) {
        $payments[$row["pay_mode"]] = $row["amount"];
    }
    $header["sales"] = $sales;
    $header["returns"] = $returns;
    $header["payments"] = $payments;
    $header["local_gst"] = sales_is_local($header["customer_state"], sales_shop_state($con));
    return $header;
}
