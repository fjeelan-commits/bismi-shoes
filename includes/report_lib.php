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

function report_xlsx_col($index) {
    $name = "";
    $index = (int) $index + 1;
    while ($index > 0) {
        $index--;
        $name = chr(65 + ($index % 26)) . $name;
        $index = intdiv($index, 26);
    }
    return $name;
}

function report_xlsx_crc($data) {
    return crc32($data) & 0xFFFFFFFF;
}

function report_zip_store($files) {
    $now = getdate();
    $dosTime = ($now["hours"] << 11) | ($now["minutes"] << 5) | intdiv($now["seconds"], 2);
    $dosDate = (($now["year"] - 1980) << 9) | ($now["mon"] << 5) | $now["mday"];
    $local = "";
    $central = "";
    $offset = 0;
    foreach ($files as $name => $content) {
        $name = str_replace("\\", "/", (string) $name);
        $size = strlen($content);
        $crc = report_xlsx_crc($content);
        $nameLen = strlen($name);
        $localHeader = pack("VvvvvvVVVvv", 0x04034b50, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $nameLen, 0) . $name;
        $central .= pack("VvvvvvvVVVvvvvvVV", 0x02014b50, 20, 20, 0, 0, $dosTime, $dosDate, $crc, $size, $size, $nameLen, 0, 0, 0, 0, 0, $offset) . $name;
        $local .= $localHeader . $content;
        $offset += strlen($localHeader) + $size;
    }
    $count = count($files);
    return $local . $central . pack("VvvvvVVv", 0x06054b50, 0, 0, $count, $count, strlen($central), $offset, 0);
}

function report_xlsx_bytes($sheetName, $rows, $pictures = array(), $pictureCol = 1) {
    $sheetName = substr(preg_replace("/[\\\\\\/\\?\\*\\[\\]:]/", " ", (string) $sheetName), 0, 31);
    if ($sheetName === "") {
        $sheetName = "Sheet1";
    }
    $media = array();
    $mediaByPath = array();
    $anchors = array();
    $pictureRows = array();
    $imageTypes = array(
        IMAGETYPE_JPEG => array("ext" => "jpg", "type" => "image/jpeg"),
        IMAGETYPE_PNG => array("ext" => "png", "type" => "image/png"),
        IMAGETYPE_GIF => array("ext" => "gif", "type" => "image/gif"),
    );
    foreach ($pictures as $rowIndex => $path) {
        $rowIndex = (int) $rowIndex;
        if ($rowIndex < 1 || !is_string($path) || !is_file($path)) {
            continue;
        }
        $info = @getimagesize($path);
        if (!$info || !isset($imageTypes[$info[2]])) {
            continue;
        }
        $real = realpath($path);
        if ($real === false) {
            continue;
        }
        if (!isset($mediaByPath[$real])) {
            $bytes = @file_get_contents($real);
            if ($bytes === false || $bytes === "") {
                continue;
            }
            $id = count($media) + 1;
            $mediaByPath[$real] = $id;
            $media[$id] = array(
                "name" => "image" . $id . "." . $imageTypes[$info[2]]["ext"],
                "type" => $imageTypes[$info[2]]["type"],
                "ext" => $imageTypes[$info[2]]["ext"],
                "bytes" => $bytes,
            );
        }
        $anchors[] = array("row" => $rowIndex, "media" => $mediaByPath[$real]);
        $pictureRows[$rowIndex] = true;
    }

    $sheet = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n";
    $sheet .= "<worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\">";
    $sheet .= "<sheetViews><sheetView workbookViewId=\"0\"/></sheetViews>";
    $sheet .= "<sheetFormatPr defaultRowHeight=\"15\"/>";
    if (count($anchors) > 0) {
        $col = (int) $pictureCol + 1;
        $sheet .= "<cols><col min=\"" . $col . "\" max=\"" . $col . "\" width=\"12\" customWidth=\"1\"/></cols>";
    }
    $sheet .= "<sheetData>";
    foreach ($rows as $rowIndex => $row) {
        $excelRow = (int) $rowIndex + 1;
        $height = isset($pictureRows[$rowIndex]) ? " ht=\"48\" customHeight=\"1\"" : "";
        $sheet .= "<row r=\"" . $excelRow . "\"" . $height . ">";
        $colIndex = 0;
        foreach ($row as $cell) {
            $ref = report_xlsx_col($colIndex) . $excelRow;
            if (is_int($cell) || is_float($cell)) {
                $value = is_float($cell) ? report_money($cell) : (string) $cell;
                $sheet .= "<c r=\"" . $ref . "\"><v>" . $value . "</v></c>";
            } else {
                $sheet .= "<c r=\"" . $ref . "\" t=\"inlineStr\"><is><t>" . report_xml($cell) . "</t></is></c>";
            }
            $colIndex++;
        }
        $sheet .= "</row>";
    }
    $sheet .= "</sheetData>";
    if (count($anchors) > 0) {
        $sheet .= "<drawing r:id=\"rId1\"/>";
    }
    $sheet .= "</worksheet>";

    $files = array(
        "[Content_Types].xml" => "",
        "_rels/.rels" => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
        "xl/workbook.xml" => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets><sheet name=\"" . report_xml($sheetName) . "\" sheetId=\"1\" r:id=\"rId1\"/></sheets></workbook>",
        "xl/_rels/workbook.xml.rels" => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet1.xml\"/><Relationship Id=\"rId2\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/></Relationships>",
        "xl/styles.xml" => "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><fonts count=\"1\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"1\"><fill><patternFill patternType=\"none\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"1\"><xf/></cellXfs></styleSheet>",
        "xl/worksheets/sheet1.xml" => $sheet,
    );

    $types = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\">";
    $types .= "<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>";
    $types .= "<Default Extension=\"xml\" ContentType=\"application/xml\"/>";
    $types .= "<Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>";
    $types .= "<Override PartName=\"/xl/worksheets/sheet1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
    $types .= "<Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>";
    if (count($anchors) > 0) {
        $seenExt = array();
        foreach ($media as $item) {
            if (!isset($seenExt[$item["ext"]])) {
                $types .= "<Default Extension=\"" . $item["ext"] . "\" ContentType=\"" . $item["type"] . "\"/>";
                $seenExt[$item["ext"]] = true;
            }
        }
        $types .= "<Override PartName=\"/xl/drawings/drawing1.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.drawing+xml\"/>";

        $drawing = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n";
        $drawing .= "<xdr:wsDr xmlns:xdr=\"http://schemas.openxmlformats.org/drawingml/2006/spreadsheetDrawing\" xmlns:a=\"http://schemas.openxmlformats.org/drawingml/2006/main\">";
        $drawingRels = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">";
        $relForMedia = array();
        $relId = 1;
        foreach ($media as $id => $item) {
            $relForMedia[$id] = "rId" . $relId;
            $drawingRels .= "<Relationship Id=\"rId" . $relId . "\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/image\" Target=\"../media/" . $item["name"] . "\"/>";
            $files["xl/media/" . $item["name"]] = $item["bytes"];
            $relId++;
        }
        $drawingRels .= "</Relationships>";
        $picId = 1;
        foreach ($anchors as $anchor) {
            $drawing .= "<xdr:oneCellAnchor>";
            $drawing .= "<xdr:from><xdr:col>" . (int) $pictureCol . "</xdr:col><xdr:colOff>19050</xdr:colOff><xdr:row>" . (int) $anchor["row"] . "</xdr:row><xdr:rowOff>19050</xdr:rowOff></xdr:from>";
            $drawing .= "<xdr:ext cx=\"571500\" cy=\"571500\"/>";
            $drawing .= "<xdr:pic><xdr:nvPicPr><xdr:cNvPr id=\"" . $picId . "\" name=\"Picture " . $picId . "\"/><xdr:cNvPicPr><a:picLocks noChangeAspect=\"1\"/></xdr:cNvPicPr></xdr:nvPicPr>";
            $drawing .= "<xdr:blipFill><a:blip xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\" r:embed=\"" . $relForMedia[$anchor["media"]] . "\"/><a:stretch><a:fillRect/></a:stretch></xdr:blipFill>";
            $drawing .= "<xdr:spPr><a:xfrm><a:off x=\"0\" y=\"0\"/><a:ext cx=\"571500\" cy=\"571500\"/></a:xfrm><a:prstGeom prst=\"rect\"><a:avLst/></a:prstGeom></xdr:spPr></xdr:pic>";
            $drawing .= "<xdr:clientData/></xdr:oneCellAnchor>";
            $picId++;
        }
        $drawing .= "</xdr:wsDr>";
        $files["xl/drawings/drawing1.xml"] = $drawing;
        $files["xl/drawings/_rels/drawing1.xml.rels"] = $drawingRels;
        $files["xl/worksheets/_rels/sheet1.xml.rels"] = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/drawing\" Target=\"../drawings/drawing1.xml\"/></Relationships>";
    }
    $types .= "</Types>";
    $files["[Content_Types].xml"] = $types;
    return report_zip_store($files);
}

function report_xlsx($filename, $sheetName, $rows, $pictures = array(), $pictureCol = 1) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
    echo report_xlsx_bytes($sheetName, $rows, $pictures, $pictureCol);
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
