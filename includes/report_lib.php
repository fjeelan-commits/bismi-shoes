<?php

require_once DIR_URL . "includes/sales_lib.php";

function report_date($value) {
    $value = trim((string) $value);
    if ($value !== "" && preg_match("/^\d{4}-\d{2}-\d{2}$/", $value)) {
        return $value;
    }
    return "";
}

function report_text($value) {
    return trim((string) $value);
}

function report_money($value) {
    return number_format((float) $value, 2, ".", "");
}

function report_qty($value) {
    $number = (float) $value;
    if (abs($number - round($number)) < 0.001) {
        return (string) (int) round($number);
    }
    return number_format($number, 2, ".", "");
}

function report_xml($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, "UTF-8");
}

function report_state_codes() {
    return array(
        "jammu and kashmir" => "01",
        "himachal pradesh" => "02",
        "punjab" => "03",
        "chandigarh" => "04",
        "uttarakhand" => "05",
        "haryana" => "06",
        "delhi" => "07",
        "new delhi" => "07",
        "rajasthan" => "08",
        "uttar pradesh" => "09",
        "bihar" => "10",
        "sikkim" => "11",
        "arunachal pradesh" => "12",
        "nagaland" => "13",
        "manipur" => "14",
        "mizoram" => "15",
        "tripura" => "16",
        "meghalaya" => "17",
        "assam" => "18",
        "west bengal" => "19",
        "jharkhand" => "20",
        "odisha" => "21",
        "orissa" => "21",
        "chhattisgarh" => "22",
        "madhya pradesh" => "23",
        "gujarat" => "24",
        "dadra and nagar haveli and daman and diu" => "26",
        "maharashtra" => "27",
        "karnataka" => "29",
        "goa" => "30",
        "lakshadweep" => "31",
        "kerala" => "32",
        "tamil nadu" => "33",
        "puducherry" => "34",
        "pondicherry" => "34",
        "andaman and nicobar islands" => "35",
        "telangana" => "36",
        "andhra pradesh" => "37",
        "ladakh" => "38",
    );
}

function report_state_code($state, $gstin) {
    $gstin = strtoupper(trim((string) $gstin));
    if (preg_match("/^(\d{2})/", $gstin, $match)) {
        return $match[1];
    }
    $key = sales_norm_state($state);
    $codes = report_state_codes();
    return isset($codes[$key]) ? $codes[$key] : "";
}

function report_place($state, $gstin) {
    $name = trim((string) $state);
    if ($name === "") {
        $name = "Tamil Nadu";
    }
    $code = report_state_code($name, $gstin);
    if ($code === "") {
        return $name;
    }
    return $code . "-" . $name;
}

function report_is_gstin($gstin) {
    return (bool) preg_match("/^[0-9]{2}[A-Z0-9]{13}$/", strtoupper(trim((string) $gstin)));
}

function report_company($con) {
    $result = $con->query("SELECT company_name, gst, state FROM company_master ORDER BY id LIMIT 1");
    if ($result && ($row = $result->fetch_assoc())) {
        return $row;
    }
    return array("company_name" => "BISMI SHOES.", "gst" => "", "state" => "Tamil Nadu");
}

function report_sales_lines($con, $from, $to) {
    $where = array("1=1");
    $types = "";
    $params = array();
    if ($from !== "") {
        $where[] = "h.bill_date >= ?";
        $types .= "s";
        $params[] = $from;
    }
    if ($to !== "") {
        $where[] = "h.bill_date <= ?";
        $types .= "s";
        $params[] = $to;
    }
    $sql = "SELECT h.bill_no, h.bill_date, h.bill_amount, c.customer_name, c.gst, c.state,
        sl.line_type, sl.qty, sl.taxable, sl.tax_rate, sl.igst, sl.cgst, sl.sgst,
        hsn.name AS hsn, p.name AS product
        FROM sales_header h
        JOIN customer_master c ON c.cust_id = h.customer_id
        JOIN sales_lines sl ON sl.sales_id = h.id
        JOIN item_master im ON im.id = sl.item_id
        JOIN hsn_master hsn ON hsn.id = im.hsn_id
        JOIN product_master p ON p.id = im.product_id
        WHERE " . implode(" AND ", $where) . "
        ORDER BY h.bill_date, h.bill_no, sl.line_type, sl.sno";
    $stmt = $con->prepare($sql);
    purchase_bind($stmt, $types, $params);
    $stmt->execute();
    $rows = array();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
    return $rows;
}

function report_gstr1($con, $from, $to) {
    $lines = report_sales_lines($con, $from, $to);
    $b2b = array();
    $b2cs = array();
    $hsn = array();
    $bills = array();
    foreach ($lines as $line) {
        $sign = $line["line_type"] === "return" ? -1 : 1;
        $rate = report_money($line["tax_rate"]);
        $gstin = strtoupper(trim((string) $line["gst"]));
        $place = report_place($line["state"], $gstin);
        $billKey = $line["bill_no"];
        if (!isset($bills[$billKey])) {
            $bills[$billKey] = $line["bill_no"];
        }
        $taxable = (float) $line["taxable"] * $sign;
        $igst = (float) $line["igst"] * $sign;
        $cgst = (float) $line["cgst"] * $sign;
        $sgst = (float) $line["sgst"] * $sign;
        $qty = (float) $line["qty"] * $sign;
        if (report_is_gstin($gstin)) {
            $key = $gstin . "|" . $line["bill_no"] . "|" . $rate;
            if (!isset($b2b[$key])) {
                $b2b[$key] = array(
                    "gstin" => $gstin,
                    "name" => $line["customer_name"],
                    "bill_no" => $line["bill_no"],
                    "bill_date" => $line["bill_date"],
                    "invoice_value" => (float) $line["bill_amount"],
                    "place" => $place,
                    "rate" => $rate,
                    "taxable" => 0.0,
                    "igst" => 0.0,
                    "cgst" => 0.0,
                    "sgst" => 0.0,
                );
            }
            $b2b[$key]["taxable"] += $taxable;
            $b2b[$key]["igst"] += $igst;
            $b2b[$key]["cgst"] += $cgst;
            $b2b[$key]["sgst"] += $sgst;
        } else {
            $key = $place . "|" . $rate;
            if (!isset($b2cs[$key])) {
                $b2cs[$key] = array(
                    "place" => $place,
                    "rate" => $rate,
                    "taxable" => 0.0,
                    "igst" => 0.0,
                    "cgst" => 0.0,
                    "sgst" => 0.0,
                );
            }
            $b2cs[$key]["taxable"] += $taxable;
            $b2cs[$key]["igst"] += $igst;
            $b2cs[$key]["cgst"] += $cgst;
            $b2cs[$key]["sgst"] += $sgst;
        }
        $hsnCode = trim((string) $line["hsn"]);
        $hsnKey = $hsnCode . "|" . $rate;
        if (!isset($hsn[$hsnKey])) {
            $hsn[$hsnKey] = array(
                "hsn" => $hsnCode,
                "products" => array(),
                "rate" => $rate,
                "qty" => 0.0,
                "taxable" => 0.0,
                "igst" => 0.0,
                "cgst" => 0.0,
                "sgst" => 0.0,
            );
        }
        $product = trim((string) $line["product"]);
        if ($product !== "" && !in_array($product, $hsn[$hsnKey]["products"], true)) {
            $hsn[$hsnKey]["products"][] = $product;
        }
        $hsn[$hsnKey]["qty"] += $qty;
        $hsn[$hsnKey]["taxable"] += $taxable;
        $hsn[$hsnKey]["igst"] += $igst;
        $hsn[$hsnKey]["cgst"] += $cgst;
        $hsn[$hsnKey]["sgst"] += $sgst;
    }
    $billNos = array_values($bills);
    sort($billNos);
    return array(
        "b2b" => array_values($b2b),
        "b2cs" => array_values($b2cs),
        "hsn" => array_values($hsn),
        "bill_from" => count($billNos) ? $billNos[0] : "",
        "bill_to" => count($billNos) ? $billNos[count($billNos) - 1] : "",
        "bill_count" => count($billNos),
    );
}

function report_xls($filename, $sheets) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n";
    $xml .= "<?mso-application progid=\"Excel.Sheet\"?>\n";
    $xml .= "<Workbook xmlns=\"urn:schemas-microsoft-com:office:spreadsheet\" xmlns:ss=\"urn:schemas-microsoft-com:office:spreadsheet\">\n";
    foreach ($sheets as $name => $rows) {
        $sheetName = substr(preg_replace("/[\\\\\\/\\?\\*\\[\\]:]/", " ", (string) $name), 0, 31);
        $xml .= "<Worksheet ss:Name=\"" . report_xml($sheetName) . "\"><Table>\n";
        foreach ($rows as $row) {
            $xml .= "<Row>";
            foreach ($row as $cell) {
                $type = "String";
                $value = $cell;
                if (is_int($cell) || is_float($cell)) {
                    $type = "Number";
                    $value = is_float($cell) ? report_money($cell) : (string) $cell;
                }
                $xml .= "<Cell><Data ss:Type=\"" . $type . "\">" . report_xml($value) . "</Data></Cell>";
            }
            $xml .= "</Row>\n";
        }
        $xml .= "</Table></Worksheet>\n";
    }
    $xml .= "</Workbook>";
    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
    echo $xml;
    exit;
}

function report_gstr1_sheets($con, $from, $to) {
    $company = report_company($con);
    $data = report_gstr1($con, $from, $to);
    $taxable = 0.0;
    $igst = 0.0;
    $cgst = 0.0;
    $sgst = 0.0;
    $b2bRows = array(array(
        "GSTIN/UIN of Recipient", "Receiver Name", "Invoice Number", "Invoice date", "Invoice Value",
        "Place Of Supply", "Reverse Charge", "Applicable % of Tax Rate", "Invoice Type", "E-Commerce GSTIN",
        "Rate", "Taxable Value", "Integrated Tax", "Central Tax", "State/UT Tax", "Cess Amount",
    ));
    foreach ($data["b2b"] as $row) {
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $b2bRows[] = array(
            $row["gstin"], $row["name"], $row["bill_no"], $row["bill_date"], $row["invoice_value"],
            $row["place"], "N", "", "Regular", "",
            (float) $row["rate"], $row["taxable"], $row["igst"], $row["cgst"], $row["sgst"], 0,
        );
    }
    $b2csRows = array(array(
        "Type", "Place Of Supply", "Rate", "Taxable Value", "Integrated Tax", "Central Tax", "State/UT Tax", "Cess Amount", "E-Commerce GSTIN",
    ));
    foreach ($data["b2cs"] as $row) {
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $b2csRows[] = array(
            "OE", $row["place"], (float) $row["rate"], $row["taxable"], $row["igst"], $row["cgst"], $row["sgst"], 0, "",
        );
    }
    $hsnRows = array(array(
        "HSN", "Description", "UQC", "Total Quantity", "Total Value", "Rate", "Taxable Value", "Integrated Tax", "Central Tax", "State/UT Tax", "Cess Amount",
    ));
    foreach ($data["hsn"] as $row) {
        $description = implode(", ", array_slice($row["products"], 0, 3));
        $totalValue = $row["taxable"] + $row["igst"] + $row["cgst"] + $row["sgst"];
        $hsnRows[] = array(
            $row["hsn"], $description, "NOS-NUMBERS", $row["qty"], $totalValue, (float) $row["rate"],
            $row["taxable"], $row["igst"], $row["cgst"], $row["sgst"], 0,
        );
    }
    $summary = array(
        array("GSTR-1"),
        array("Legal name", $company["company_name"]),
        array("GSTIN", $company["gst"]),
        array("From Date", $from),
        array("To Date", $to),
        array("Invoices", $data["bill_count"]),
        array("Taxable Value", $taxable),
        array("Integrated Tax", $igst),
        array("Central Tax", $cgst),
        array("State/UT Tax", $sgst),
        array("Note", "Sales return lines on a bill are reduced from that invoice. Tax is taken from the saved bill."),
    );
    $docs = array(
        array("Nature of Document", "Sr. No. From", "Sr. No. To", "Total Number", "Cancelled"),
        array("Invoices for outward supply", $data["bill_from"], $data["bill_to"], $data["bill_count"], 0),
    );
    return array(
        "summary" => $summary,
        "b2b" => $b2bRows,
        "b2cs" => $b2csRows,
        "hsn" => $hsnRows,
        "docs" => $docs,
        "totals" => array(
            "taxable" => $taxable,
            "igst" => $igst,
            "cgst" => $cgst,
            "sgst" => $sgst,
            "bills" => $data["bill_count"],
        ),
    );
}
