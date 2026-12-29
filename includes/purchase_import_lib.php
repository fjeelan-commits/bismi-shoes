<?php

// Supplier Excel import for Purchase Entry.

require_once DIR_URL . "includes/sales_lib.php";
require_once DIR_URL . "includes/xlsx_reader.php";

define("PURCHASE_IMPORT_BRAND", "STATE OF JOY");
define("PURCHASE_IMPORT_MAX_FILE", 30 * 1024 * 1024);
define("PURCHASE_IMPORT_MAX_ROWS", 2000);

// Header key => label shown in messages.
function purchase_import_columns() {
    return array(
        "article" => "Article",
        "ean" => "EAN",
        "color" => "Color",
        "size" => "Size",
        "gender" => "Gender",
        "category" => "Category",
        "invoiceno" => "INVOICE NO",
        "billedquantity" => "Billed Quantity",
        "hsncode" => "HSN CODE",
        "mrp" => "MRP",
        "cost" => "Cost",
        "netvalue" => "Net value",
        "taxamount" => "Tax amount",
        "gsv" => "GSV",
    );
}

function purchase_import_header_key($text) {
    return preg_replace("/[^a-z0-9]/", "", strtolower((string) $text));
}

// Finds the first sheet and row carrying every required header.
function purchase_import_locate($reader) {
    $required = purchase_import_columns();
    $bestMissing = array_values($required);
    foreach ($reader->sheets() as $info) {
        $sheet = $reader->readSheet($info["path"]);
        foreach (array_slice($sheet["rows"], 0, 20, true) as $rowNo => $cells) {
            $map = array();
            $pictureCols = array();
            foreach ($cells as $col => $text) {
                $key = purchase_import_header_key($text);
                if ($key === "picture") {
                    $pictureCols[] = $col;
                } elseif (isset($required[$key]) && !isset($map[$key])) {
                    $map[$key] = $col;
                }
            }
            $missing = array_values(array_diff_key($required, $map));
            if (!$missing) {
                return array("sheet" => $sheet, "header" => $rowNo, "map" => $map, "pictureCols" => $pictureCols);
            }
            if (count($missing) < count($bestMissing)) {
                $bestMissing = $missing;
            }
        }
    }
    if (count($bestMissing) === count($required)) {
        throw new RuntimeException("No sheet in this file has the supplier purchase columns (" . implode(", ", $required) . ")");
    }
    throw new RuntimeException("Missing Excel column" . (count($bestMissing) > 1 ? "s" : "") . ": " . implode(", ", $bestMissing));
}

function purchase_import_number($text) {
    $clean = str_replace(array(",", "₹", " "), "", (string) $text);
    return is_numeric($clean) ? (float) $clean : null;
}

function purchase_import_plain($number) {
    $text = number_format(round($number, 4), 4, ".", "");
    return rtrim(rtrim($text, "0"), ".");
}

function purchase_import_file($con, $path) {
    $reader = new XlsxReader($path);
    $found = purchase_import_locate($reader);
    $sheet = $found["sheet"];
    $labels = purchase_import_columns();
    $textMap = array("category" => "product", "article" => "article", "color" => "color", "gender" => "category", "size" => "size", "hsncode" => "hsn");

    $items = array();
    $errors = array();
    $invoices = array();
    $taxByRate = array();
    $gsvTotal = 0.0;
    $gridTotal = 0.0;
    $quantity = 0.0;

    foreach ($sheet["rows"] as $rowNo => $cells) {
        if ($rowNo <= $found["header"]) {
            continue;
        }
        $v = array();
        foreach ($found["map"] as $key => $col) {
            $v[$key] = isset($cells[$col]) ? $cells[$col] : "";
        }
        // Skip rows with nothing in the mapped columns and footer total rows.
        $identity = $v["ean"] . $v["article"] . $v["color"] . $v["size"] . $v["category"];
        if ($identity === "" || ($v["ean"] === "" && preg_grep("/^(grand\s+)?total/i", $cells))) {
            continue;
        }
        if (count($items) >= PURCHASE_IMPORT_MAX_ROWS) {
            throw new RuntimeException("A file can have at most " . PURCHASE_IMPORT_MAX_ROWS . " item rows");
        }

        $problems = array();
        foreach ($v as $key => $value) {
            if ($value === "") {
                $problems[] = $labels[$key] . " is blank";
            }
        }
        foreach (array("ean", "category", "article", "color", "gender", "size", "hsncode", "invoiceno") as $key) {
            if (strlen($v[$key]) > 50) {
                $problems[] = $labels[$key] . " is longer than 50 characters";
            }
        }
        $n = array();
        foreach (array("billedquantity", "mrp", "cost", "netvalue", "taxamount", "gsv") as $key) {
            $n[$key] = purchase_import_number($v[$key]);
            if ($v[$key] !== "" && ($n[$key] === null || $n[$key] < 0 || $n[$key] > 9999999999)) {
                $problems[] = $labels[$key] . " \"" . $v[$key] . "\" is not a valid number";
            }
        }
        if (!$problems) {
            if ($n["billedquantity"] <= 0 || floor($n["billedquantity"]) != $n["billedquantity"]) {
                $problems[] = "Billed Quantity must be a whole number above 0";
            }
            if ($n["netvalue"] <= 0) {
                $problems[] = "Net value must be above 0 to calculate tax";
            } elseif ($n["taxamount"] / $n["netvalue"] > 1) {
                $problems[] = "Tax amount gives a rate above 100%";
            }
        }
        if ($problems) {
            $errors[] = "Row " . $rowNo . ": " . implode(", ", $problems);
            continue;
        }

        $invoices[$v["invoiceno"]] = true;
        $rate = (int) round($n["taxamount"] / $n["netvalue"] * 100);
        $cost = purchase_money($n["cost"]);
        $item = array(
            "barcode" => $v["ean"],
            "brand" => PURCHASE_IMPORT_BRAND,
            "tax" => "G" . $rate,
            "mrp" => purchase_import_plain($n["mrp"]),
            "selling_price" => purchase_money($n["mrp"]),
            "cost" => $cost,
            "qty" => (string) (int) $n["billedquantity"],
            "picture" => "",
            "item_id" => "",
        );
        foreach ($textMap as $from => $to) {
            $item[$to] = $v[$from];
        }
        $items[$rowNo] = $item;
        $taxByRate[$rate] = (isset($taxByRate[$rate]) ? $taxByRate[$rate] : 0.0) + $n["taxamount"];
        $gsvTotal += $n["gsv"];
        $quantity += $n["billedquantity"];
        $gridTotal += (float) purchase_money((float) $cost * $n["billedquantity"]);
    }

    if ($errors) {
        $more = count($errors) - 15;
        $errors = array_slice($errors, 0, 15);
        if ($more > 0) {
            $errors[] = "...and " . $more . " more row" . ($more > 1 ? "s" : "");
        }
        throw new RuntimeException("Nothing was imported. Fix these rows and try again:\n" . implode("\n", $errors));
    }
    if (!$items) {
        throw new RuntimeException("No item rows were found below the header");
    }
    if (count($invoices) > 1) {
        throw new RuntimeException("This file has more than one invoice number: " . implode(", ", array_slice(array_keys($invoices), 0, 5)));
    }

    $warnings = array();

    // Pictures: prefer those over a Picture column, and the topmost one wins.
    $chosen = array();
    $overlap = array();
    $pictures = $reader->pictures($sheet, $found["header"] + 1, max(array_keys($items)));
    $inColumn = array();
    foreach ($pictures as $pic) {
        if (in_array($pic["col"], $found["pictureCols"], true)) {
            $inColumn[] = $pic;
        }
    }
    foreach ($inColumn ? $inColumn : $pictures as $pic) {
        if (!isset($items[$pic["row"]])) {
            continue;
        }
        if (isset($chosen[$pic["row"]]) && $chosen[$pic["row"]] !== $pic["path"]) {
            $overlap[$pic["row"]] = true;
        }
        $chosen[$pic["row"]] = $pic["path"];
    }
    $stored = array();
    $badPictures = array();
    foreach ($chosen as $rowNo => $media) {
        if (!isset($stored[$media])) {
            $stored[$media] = item_picture_store($reader->media($media));
        }
        if ($stored[$media]["ok"]) {
            $items[$rowNo]["picture"] = $stored[$media]["name"];
        } else {
            $badPictures[] = $rowNo;
        }
    }
    if ($overlap) {
        $count = count($overlap);
        $warnings[] = ($count === 1 ? "1 row has" : $count . " rows have") . " overlapping pictures in the file. The topmost picture was used.";
    }
    if ($badPictures) {
        $warnings[] = "Some pictures could not be read and were left blank (Excel rows " . implode(", ", array_slice($badPictures, 0, 10)) . (count($badPictures) > 10 ? ", ..." : "") . ").";
    }

    purchase_import_resolve_items($con, $items);

    ksort($taxByRate);
    $taxes = array();
    $taxTotal = 0.0;
    foreach ($taxByRate as $rate => $amount) {
        $amount = purchase_money($amount);
        if ((float) $amount > 0) {
            $taxes[] = array("rate" => (int) $rate, "amount" => $amount);
            $taxTotal += (float) $amount;
        }
    }
    $invoiceAmount = purchase_money($gsvTotal);
    $net = purchase_money($gridTotal + $taxTotal);
    $difference = purchase_money((float) $invoiceAmount - (float) $net);
    // Rounding each unit cost to paise can shift the total by up to half a paisa per pair.
    $tolerance = max(1.0, $quantity * 0.005 + 0.01 * count($taxes));
    $roundoff = "0.00";
    if (abs((float) $difference) <= $tolerance) {
        $roundoff = $difference;
    } else {
        $warnings[] = "The Excel GSV total (" . $invoiceAmount . ") differs from cost plus tax (" . $net . "). Check the amounts before saving.";
    }

    return array(
        "ok" => true,
        "invoice_no" => (string) key($invoices),
        "invoice_amount" => $invoiceAmount,
        "items" => array_values($items),
        "taxes" => $taxes,
        "roundoff" => $roundoff,
        "warnings" => $warnings,
    );
}

// Fills item_id for rows that already exist in the item master.
function purchase_import_resolve_items($con, &$items) {
    $keys = array_keys(name_master_map());
    $cache = array();
    foreach ($items as $rowNo => $item) {
        $ids = array();
        foreach ($keys as $key) {
            $lookup = strtolower($item[$key]);
            if (!isset($cache[$key][$lookup])) {
                $config = name_master_config($key);
                $cache[$key][$lookup] = purchase_find_name_id($con, $config["table"], $item[$key]);
            }
            if ($cache[$key][$lookup] === 0) {
                continue 2;
            }
            $ids[$key] = $cache[$key][$lookup];
        }
        $id = purchase_find_item_id($con, $item["barcode"], $ids, $item["cost"]);
        if ($id > 0) {
            $items[$rowNo]["item_id"] = $id;
            $items[$rowNo]["saved_picture"] = purchase_item_picture($con, $id);
        }
    }
}

// Returns the canonical key of a GST ledger such as "c9" for "CGST @ 9%", or "".
function purchase_import_gst_key($description) {
    if (!preg_match("/^\s*([csi])gst\s*[@\-]?\s*(\d+(?:\.\d+)?)\s*%?\s*$/i", $description, $m)) {
        return "";
    }
    return strtolower($m[1]) . purchase_import_plain((float) $m[2]);
}

function purchase_import_ledgers($con) {
    $ledgers = array("gst" => array(), "round" => array(), "names" => array());
    $result = $con->query("SELECT id, description, ledger_type FROM addless_master ORDER BY id");
    while ($row = $result->fetch_assoc()) {
        $row["id"] = (int) $row["id"];
        $ledgers["names"][strtolower($row["description"])] = true;
        $key = purchase_import_gst_key($row["description"]);
        if ($key !== "" && $row["ledger_type"] === "add" && !isset($ledgers["gst"][$key])) {
            $ledgers["gst"][$key] = $row;
        }
        if (preg_match("/round[\s\-_]*off/i", $row["description"]) && !isset($ledgers["round"][$row["ledger_type"]])) {
            $ledgers["round"][$row["ledger_type"]] = $row;
        }
    }
    return $ledgers;
}

function purchase_import_create_ledger($con, &$ledgers, $description, $type) {
    while (isset($ledgers["names"][strtolower($description)])) {
        $description .= " (" . $type . ")";
        if (strlen($description) > 50) {
            throw new RuntimeException("Could not create a ledger in the add/less master");
        }
    }
    $stmt = $con->prepare("INSERT INTO addless_master (description, ledger_type) VALUES (?, ?)");
    $stmt->bind_param("ss", $description, $type);
    if (!$stmt->execute()) {
        throw new RuntimeException("Could not create the ledger " . $description);
    }
    $ledgers["names"][strtolower($description)] = true;
    return array("id" => (int) $con->insert_id, "description" => $description, "ledger_type" => $type);
}

function purchase_import_line($ledger, $cents) {
    $amount = number_format($cents / 100, 2, ".", "");
    return array(
        "addless_id" => $ledger["id"],
        "description" => $ledger["description"],
        "ledger_type" => $ledger["ledger_type"],
        "add_amount" => $ledger["ledger_type"] === "add" ? $amount : "0",
        "less_amount" => $ledger["ledger_type"] === "less" ? $amount : "0",
    );
}

// Builds the GST and round-off lines for the chosen supplier.
function purchase_import_charges($con, $supplierId, $taxes, $roundoff) {
    $state = "";
    if ($supplierId > 0) {
        $stmt = $con->prepare("SELECT state FROM supplier_master WHERE supp_id = ?");
        $stmt->bind_param("i", $supplierId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $state = $row ? (string) $row["state"] : "";
    }
    $local = sales_is_local($state, sales_shop_state($con));
    $ledgers = purchase_import_ledgers($con);
    $lines = array();
    foreach (array_slice((array) $taxes, 0, 20) as $tax) {
        if (!is_array($tax) || !isset($tax["rate"], $tax["amount"])) {
            continue;
        }
        $rate = (int) $tax["rate"];
        $amount = purchase_money(is_scalar($tax["amount"]) ? $tax["amount"] : "");
        if ($rate < 0 || $rate > 100 || $amount === null || (float) $amount <= 0) {
            continue;
        }
        $cents = (int) round((float) $amount * 100);
        if ($local) {
            $half = (int) round($cents / 2);
            $parts = array(array("c", $rate / 2, $half), array("s", $rate / 2, $cents - $half));
        } else {
            $parts = array(array("i", $rate, $cents));
        }
        foreach ($parts as $part) {
            if ($part[2] <= 0) {
                continue;
            }
            $percent = purchase_import_plain($part[1]);
            $key = $part[0] . $percent;
            if (!isset($ledgers["gst"][$key])) {
                $ledgers["gst"][$key] = purchase_import_create_ledger($con, $ledgers, strtoupper($part[0]) . "GST @ " . $percent . "%", "add");
            }
            $lines[] = purchase_import_line($ledgers["gst"][$key], $part[2]);
        }
    }
    $roundoff = purchase_money($roundoff);
    $cents = $roundoff === null ? 0 : (int) round((float) $roundoff * 100);
    if ($cents !== 0) {
        $type = $cents > 0 ? "add" : "less";
        $ledger = isset($ledgers["round"][$type])
            ? $ledgers["round"][$type]
            : purchase_import_create_ledger($con, $ledgers, $cents > 0 ? "Roundoff" : "Roundoff (-)", $type);
        $lines[] = purchase_import_line($ledger, abs($cents));
    }
    return array("local" => $local, "lines" => $lines);
}
