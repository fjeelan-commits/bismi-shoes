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

function report_state_label($code) {
    static $labels = null;
    if ($labels === null) {
        $labels = array(
            "01" => "Jammu & Kashmir",
            "26" => "Dadra & Nagar Haveli & Daman & Diu",
            "35" => "Andaman & Nicobar Islands",
            "96" => "Foreign Country",
            "97" => "Other Territory",
        );
        foreach (report_state_codes() as $name => $stateCode) {
            if (!isset($labels[$stateCode])) {
                $labels[$stateCode] = ucwords($name);
            }
        }
    }
    return isset($labels[$code]) ? $labels[$code] : "";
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
    $label = report_state_label($code);
    return $code . "-" . ($label !== "" ? $label : $name);
}

function report_gstr_date($value) {
    $time = strtotime((string) $value);
    return $time ? date("d-M-Y", $time) : "";
}

function report_gstr_row($width, $values) {
    $row = array_fill(0, $width, "");
    foreach ($values as $index => $value) {
        $row[$index] = $value;
    }
    return $row;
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
    $company = report_company($con);
    $shopCode = report_state_code($company["state"], $company["gst"]);
    $lines = report_sales_lines($con, $from, $to);
    $b2b = array();
    $b2cl = array();
    $b2cs = array();
    $hsnB2b = array();
    $hsnB2c = array();
    $bills = array();
    foreach ($lines as $line) {
        $sign = $line["line_type"] === "return" ? -1 : 1;
        $rate = report_money($line["tax_rate"]);
        $gstin = strtoupper(trim((string) $line["gst"]));
        $place = report_place($line["state"], $gstin);
        $placeCode = substr($place, 0, 2);
        $billKey = $line["bill_no"];
        if (!isset($bills[$billKey])) {
            $bills[$billKey] = $line["bill_no"];
        }
        $taxable = (float) $line["taxable"] * $sign;
        $igst = (float) $line["igst"] * $sign;
        $cgst = (float) $line["cgst"] * $sign;
        $sgst = (float) $line["sgst"] * $sign;
        $qty = (float) $line["qty"] * $sign;
        $registered = report_is_gstin($gstin);
        $invoiceValue = (float) $line["bill_amount"];
        $interstate = $shopCode !== "" && ctype_digit($placeCode) && $placeCode !== $shopCode;
        if ($registered) {
            $key = $gstin . "|" . $line["bill_no"] . "|" . $rate;
            if (!isset($b2b[$key])) {
                $b2b[$key] = array(
                    "gstin" => $gstin,
                    "name" => $line["customer_name"],
                    "bill_no" => $line["bill_no"],
                    "bill_date" => $line["bill_date"],
                    "invoice_value" => $invoiceValue,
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
        } elseif ($interstate && $invoiceValue > 100000) {
            $key = $line["bill_no"] . "|" . $rate;
            if (!isset($b2cl[$key])) {
                $b2cl[$key] = array(
                    "bill_no" => $line["bill_no"],
                    "bill_date" => $line["bill_date"],
                    "invoice_value" => $invoiceValue,
                    "place" => $place,
                    "rate" => $rate,
                    "taxable" => 0.0,
                    "igst" => 0.0,
                    "cgst" => 0.0,
                    "sgst" => 0.0,
                );
            }
            $b2cl[$key]["taxable"] += $taxable;
            $b2cl[$key]["igst"] += $igst;
            $b2cl[$key]["cgst"] += $cgst;
            $b2cl[$key]["sgst"] += $sgst;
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
        $hsnTarget = $registered ? "b2b" : "b2c";
        if ($hsnTarget === "b2b") {
            if (!isset($hsnB2b[$hsnKey])) {
                $hsnB2b[$hsnKey] = array(
                    "hsn" => $hsnCode,
                    "rate" => $rate,
                    "qty" => 0.0,
                    "taxable" => 0.0,
                    "igst" => 0.0,
                    "cgst" => 0.0,
                    "sgst" => 0.0,
                );
            }
            $hsnB2b[$hsnKey]["qty"] += $qty;
            $hsnB2b[$hsnKey]["taxable"] += $taxable;
            $hsnB2b[$hsnKey]["igst"] += $igst;
            $hsnB2b[$hsnKey]["cgst"] += $cgst;
            $hsnB2b[$hsnKey]["sgst"] += $sgst;
        } else {
            if (!isset($hsnB2c[$hsnKey])) {
                $hsnB2c[$hsnKey] = array(
                    "hsn" => $hsnCode,
                    "rate" => $rate,
                    "qty" => 0.0,
                    "taxable" => 0.0,
                    "igst" => 0.0,
                    "cgst" => 0.0,
                    "sgst" => 0.0,
                );
            }
            $hsnB2c[$hsnKey]["qty"] += $qty;
            $hsnB2c[$hsnKey]["taxable"] += $taxable;
            $hsnB2c[$hsnKey]["igst"] += $igst;
            $hsnB2c[$hsnKey]["cgst"] += $cgst;
            $hsnB2c[$hsnKey]["sgst"] += $sgst;
        }
    }
    $billNos = array_values($bills);
    sort($billNos);
    return array(
        "b2b" => array_values($b2b),
        "b2cl" => array_values($b2cl),
        "b2cs" => array_values($b2cs),
        "hsn_b2b" => array_values($hsnB2b),
        "hsn_b2c" => array_values($hsnB2c),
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

function report_xlsx_sheet_name($name) {
    $sheetName = substr(preg_replace("/[\\\\\\/\\?\\*\\[\\]:]/", " ", (string) $name), 0, 31);
    return $sheetName === "" ? "Sheet1" : $sheetName;
}

function report_xlsx_sheet_xml($rows) {
    $sheet = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n";
    $sheet .= "<worksheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><sheetData>";
    foreach ($rows as $rowIndex => $row) {
        $excelRow = (int) $rowIndex + 1;
        $sheet .= "<row r=\"" . $excelRow . "\">";
        $colIndex = 0;
        foreach ($row as $cell) {
            if ($cell !== "" && $cell !== null) {
                $ref = report_xlsx_col($colIndex) . $excelRow;
                if (is_int($cell) || is_float($cell)) {
                    $value = is_float($cell) ? report_money($cell) : (string) $cell;
                    $sheet .= "<c r=\"" . $ref . "\"><v>" . $value . "</v></c>";
                } else {
                    $sheet .= "<c r=\"" . $ref . "\" t=\"inlineStr\"><is><t>" . report_xml($cell) . "</t></is></c>";
                }
            }
            $colIndex++;
        }
        $sheet .= "</row>";
    }
    $sheet .= "</sheetData></worksheet>";
    return $sheet;
}

function report_xlsx_book_bytes($sheets) {
    $files = array();
    $workbookSheets = "";
    $workbookRels = "";
    $types = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Types xmlns=\"http://schemas.openxmlformats.org/package/2006/content-types\">";
    $types .= "<Default Extension=\"rels\" ContentType=\"application/vnd.openxmlformats-package.relationships+xml\"/>";
    $types .= "<Default Extension=\"xml\" ContentType=\"application/xml\"/>";
    $types .= "<Override PartName=\"/xl/workbook.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml\"/>";
    $types .= "<Override PartName=\"/xl/styles.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml\"/>";
    $index = 1;
    foreach ($sheets as $name => $rows) {
        $sheetName = report_xlsx_sheet_name($name);
        $workbookSheets .= "<sheet name=\"" . report_xml($sheetName) . "\" sheetId=\"" . $index . "\" r:id=\"rId" . $index . "\"/>";
        $workbookRels .= "<Relationship Id=\"rId" . $index . "\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet" . $index . ".xml\"/>";
        $types .= "<Override PartName=\"/xl/worksheets/sheet" . $index . ".xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        $files["xl/worksheets/sheet" . $index . ".xml"] = report_xlsx_sheet_xml($rows);
        $index++;
    }
    $styleId = $index;
    $workbookRels .= "<Relationship Id=\"rId" . $styleId . "\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles\" Target=\"styles.xml\"/>";
    $types .= "</Types>";
    $files["[Content_Types].xml"] = $types;
    $files["_rels/.rels"] = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\"><Relationship Id=\"rId1\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>";
    $files["xl/workbook.xml"] = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<workbook xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\" xmlns:r=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships\"><sheets>" . $workbookSheets . "</sheets></workbook>";
    $files["xl/_rels/workbook.xml.rels"] = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<Relationships xmlns=\"http://schemas.openxmlformats.org/package/2006/relationships\">" . $workbookRels . "</Relationships>";
    $files["xl/styles.xml"] = "<?xml version=\"1.0\" encoding=\"UTF-8\" standalone=\"yes\"?>\n<styleSheet xmlns=\"http://schemas.openxmlformats.org/spreadsheetml/2006/main\"><fonts count=\"1\"><font><sz val=\"11\"/><name val=\"Calibri\"/></font></fonts><fills count=\"1\"><fill><patternFill patternType=\"none\"/></fill></fills><borders count=\"1\"><border/></borders><cellStyleXfs count=\"1\"><xf/></cellStyleXfs><cellXfs count=\"1\"><xf/></cellXfs></styleSheet>";
    return report_zip_store($files);
}

function report_xlsx_book($filename, $sheets) {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
    header("Content-Disposition: attachment; filename=\"" . $filename . "\"");
    echo report_xlsx_book_bytes($sheets);
    exit;
}

function report_gstr1_hsn_rows($rows) {
    $sheet = array(
        report_gstr_row(11, array(0 => "Summary For HSN(12)", 10 => "HELP")),
        report_gstr_row(11, array(0 => "No. of HSN", 4 => "Total Value", 6 => "Total Taxable Value", 7 => "Total Integrated Tax", 8 => "Total Central Tax", 9 => "Total State/UT Tax", 10 => "Total Cess")),
        report_gstr_row(11, array()),
        array("HSN", "Description", "UQC", "Total Quantity", "Total Value", "Rate", "Taxable Value", "Integrated Tax Amount", "Central Tax Amount", "State/UT Tax Amount", "Cess Amount"),
    );
    $count = 0;
    $totalValue = 0.0;
    $taxable = 0.0;
    $igst = 0.0;
    $cgst = 0.0;
    $sgst = 0.0;
    $view = array();
    foreach ($rows as $row) {
        if (abs($row["qty"]) < 0.001 && abs($row["taxable"]) < 0.001 && abs($row["igst"]) < 0.001 && abs($row["cgst"]) < 0.001 && abs($row["sgst"]) < 0.001) {
            continue;
        }
        $value = $row["taxable"] + $row["igst"] + $row["cgst"] + $row["sgst"];
        $count++;
        $totalValue += $value;
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $sheet[] = array($row["hsn"], "", "PRS-PAIRS", (float) $row["qty"], (float) $value, (float) $row["rate"], (float) $row["taxable"], (float) $row["igst"], (float) $row["cgst"], (float) $row["sgst"], 0);
        $view[] = $row + array("total_value" => $value);
    }
    $sheet[2] = report_gstr_row(11, array(0 => $count, 4 => (float) $totalValue, 6 => (float) $taxable, 7 => (float) $igst, 8 => (float) $cgst, 9 => (float) $sgst, 10 => 0));
    return array("sheet" => $sheet, "view" => $view);
}

function report_gstr1_blank_sheets() {
    return array(
        "b2ba" => array(
            report_gstr_row(15, array(0 => "Summary For B2BA", 1 => "Original details", 4 => "Revised Details", 14 => "HELP")),
            report_gstr_row(15, array(0 => "No. of Recipients", 2 => "No. of Invoices", 6 => "Total Invoice Value", 13 => "Total Taxable Value", 14 => "Total Cess")),
            report_gstr_row(15, array(0 => 0, 2 => 0, 6 => 0, 12 => 0, 13 => 0, 14 => 0)),
            array("GSTIN/UIN of Recipient", "Receiver Name", "Original Invoice Number", "Original Invoice date", "Revised Invoice Number", "Revised Invoice date", "Invoice Value", "Place Of Supply", "Reverse Charge", "Applicable % of Tax Rate", "Invoice Type", "E-Commerce GSTIN", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "b2cla" => array(
            report_gstr_row(11, array(0 => "Summary For B2CLA", 1 => "Original details", 4 => "Revised Details", 10 => "HELP")),
            report_gstr_row(11, array(0 => "No. of Invoices", 5 => "Total Inv Value", 8 => "Total Taxable Value", 9 => "Total Cess")),
            report_gstr_row(11, array(0 => 0, 5 => 0, 8 => 0, 9 => 0)),
            array("Original Invoice Number", "Original Invoice date", "Original Place Of Supply", "Revised Invoice Number", "Revised Invoice date", "Invoice Value", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount", "E-Commerce GSTIN"),
        ),
        "b2csa" => array(
            report_gstr_row(9, array(0 => "Summary For B2CSA", 1 => "Original details", 2 => "Revised details", 8 => "HELP")),
            report_gstr_row(9, array(6 => "Total Taxable  Value", 7 => "Total Cess")),
            report_gstr_row(9, array(6 => 0, 7 => 0)),
            array("Financial Year", "Original Month", "Place Of Supply", "Type", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount", "E-Commerce GSTIN"),
        ),
        "cdnr" => array(
            report_gstr_row(13, array(0 => "Summary For CDNR(9B)", 12 => "HELP")),
            report_gstr_row(13, array(0 => "No. of Recipients", 2 => "No. of Notes", 8 => "Total Note Value", 11 => "Total Taxable Value", 12 => "Total Cess")),
            report_gstr_row(13, array(0 => 0, 2 => 0, 8 => 0, 11 => 0, 12 => 0)),
            array("GSTIN/UIN of Recipient", "Receiver Name", "Note Number", "Note Date", "Note Type", "Place Of Supply", "Reverse Charge", "Note Supply Type", "Note Value", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "cdnra" => array(
            report_gstr_row(15, array(0 => "Summary For CDNRA", 1 => "Original details", 4 => "Revised details", 14 => "HELP")),
            report_gstr_row(15, array(0 => "No. of Recipients", 2 => "No. of Notes/Vouchers", 10 => "Total Note Value", 13 => "Total Taxable Value", 14 => "Total Cess")),
            report_gstr_row(15, array(0 => 0, 2 => 0, 10 => 0, 13 => 0, 14 => 0)),
            array("GSTIN/UIN of Recipient", "Receiver Name", "Original Note Number", "Original Note Date", "Revised Note Number", "Revised Note Date", "Note Type", "Place Of Supply", "Reverse Charge", "Note Supply Type", "Note Value", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "cdnur" => array(
            report_gstr_row(10, array(0 => "Summary For CDNUR(9B)", 9 => "HELP")),
            report_gstr_row(10, array(1 => "No. of Notes/Vouchers", 5 => "Total Note Value", 8 => "Total Taxable Value", 9 => "Total Cess")),
            report_gstr_row(10, array(1 => 0, 5 => 0, 8 => 0, 9 => 0)),
            array("UR Type", "Note Number", "Note Date", "Note Type", "Place Of Supply", "Note Value", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "cdnura" => array(
            report_gstr_row(12, array(0 => "Summary For CDNURA", 1 => "Original details", 3 => "Revised details", 11 => "HELP")),
            report_gstr_row(12, array(1 => "No. of Notes/Vouchers", 7 => "Total Note Value", 10 => "Total Taxable Value", 11 => "Total Cess")),
            report_gstr_row(12, array(1 => 0, 7 => 0, 10 => 0, 11 => 0)),
            array("UR Type", "Original Note Number", "Original Note Date", "Revised Note Number", "Revised Note Date", "Note Type", "Place Of Supply", "Note Value", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "exp" => array(
            report_gstr_row(10, array(0 => "Summary For EXP(6)", 9 => "HELP")),
            report_gstr_row(10, array(1 => "No. of Invoices", 3 => "Total Invoice Value", 5 => "No. of Shipping Bill", 9 => "Total Taxable Value")),
            report_gstr_row(10, array(1 => 0, 3 => 0, 5 => 0, 9 => 0)),
            array("Export Type", "Invoice Number", "Invoice date", "Invoice Value", "Port Code", "Shipping Bill Number", "Shipping Bill Date", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "expa" => array(
            report_gstr_row(12, array(0 => "Summary For EXPA", 1 => "Original details", 3 => "Revised details", 11 => "HELP")),
            report_gstr_row(12, array(1 => "No. of Invoices", 5 => "Total Invoice Value", 7 => "No. of Shipping Bill", 10 => "Total Taxable Value", 11 => "Total Cess")),
            report_gstr_row(12, array(1 => 0, 5 => 0, 7 => 0, 10 => 0, 11 => 0)),
            array("Export Type", "Original Invoice Number", "Original Invoice date", "Revised Invoice Number", "Revised Invoice date", "Invoice Value", "Port Code", "Shipping Bill Number", "Shipping Bill Date", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "at" => array(
            report_gstr_row(5, array(0 => "Summary For Advance Received (11B)", 4 => "HELP")),
            report_gstr_row(5, array(3 => "Total Advance Received", 4 => "Total Cess")),
            report_gstr_row(5, array(3 => 0, 4 => 0)),
            array("Place Of Supply", "Applicable % of Tax Rate", "Rate", "Gross Advance Received", "Cess Amount"),
        ),
        "ata" => array(
            report_gstr_row(7, array(0 => "Summary For Amended Tax Liability(Advance Received)", 1 => "Original details", 3 => "Revised details", 6 => "HELP")),
            report_gstr_row(7, array(5 => "Total Advance Received", 6 => "Total Cess")),
            report_gstr_row(7, array(5 => 0, 6 => 0)),
            array("Financial Year", "Original Month", "Original Place Of Supply", "Applicable % of Tax Rate", "Rate", "Gross Advance Received", "Cess Amount"),
        ),
        "atadj" => array(
            report_gstr_row(5, array(0 => "Summary For Advance Adjusted (11B)", 4 => "HELP")),
            report_gstr_row(5, array(3 => "Total Advance Adjusted", 4 => "Total Cess")),
            report_gstr_row(5, array(3 => 0, 4 => 0)),
            array("Place Of Supply", "Applicable % of Tax Rate", "Rate", "Gross Advance Adjusted", "Cess Amount"),
        ),
        "atadja" => array(
            report_gstr_row(7, array(0 => "Summary For Amendement Of Adjustment Advances", 1 => "Original details", 3 => "Revised details", 6 => "HELP")),
            report_gstr_row(7, array(5 => "Total Advance Adjusted", 6 => "Total Cess")),
            report_gstr_row(7, array(5 => 0, 6 => 0)),
            array("Financial Year", "Original Month", "Original Place Of Supply", "Applicable % of Tax Rate", "Rate", "Gross Advance Adjusted", "Cess Amount"),
        ),
        "exemp" => array(
            report_gstr_row(4, array(0 => "Summary For Nil rated, exempted and non GST outward supplies (8)", 3 => "HELP")),
            report_gstr_row(4, array(1 => "Total Nil Rated Supplies", 2 => "Total Exempted Supplies", 3 => "Total Non-GST Supplies")),
            report_gstr_row(4, array(1 => 0, 2 => 0, 3 => 0)),
            array("Description", "Nil Rated Supplies", "Exempted(other than nil rated/non GST supply)", "Non-GST Supplies"),
        ),
        "eco" => array(
            report_gstr_row(8, array(0 => "Summary For Supplies through ECO-14", 7 => "HELP")),
            report_gstr_row(8, array(1 => "No. of E-Commerce Operator", 3 => "Total Net Value of Supplies", 4 => "Total Integrated Tax", 5 => "Total Central Tax", 6 => "Total State/UT Tax", 7 => "Total Cess")),
            report_gstr_row(8, array(1 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0)),
            array("Nature of Supply", "GSTIN of E-Commerce Operator", "E-Commerce Operator Name", "Net value of supplies", "Integrated tax", "Central tax", "State/UT tax", "Cess"),
        ),
        "ecoa" => array(
            report_gstr_row(11, array(0 => "Summary For Amended Supplies through ECO-14A", 1 => "Original details", 3 => "Revised details", 10 => "HELP")),
            report_gstr_row(11, array(3 => "No. of E-Commerce Operator", 6 => "Total Net Value of Supplies", 7 => "Total Integrated Tax", 8 => "Total Central Tax", 9 => "Total State/UT Tax", 10 => "Total Cess")),
            report_gstr_row(11, array(3 => 0, 6 => 0, 7 => 0, 8 => 0, 9 => 0, 10 => 0)),
            array("Nature of Supply", "Financial Year", "Original Month/Quarter", "Original GSTIN of E-Commerce Operator", "Revised GSTIN of E-Commerce Operator", "E-Commerce Operator Name", "Revised Net value of supplies", "Integrated tax", "Central tax", "State/UT tax", "Cess"),
        ),
        "ecob2b" => array(
            report_gstr_row(12, array(0 => "Summary For Supplies U/s 9(5)-15-B2B", 11 => "HELP")),
            report_gstr_row(12, array(0 => "No. of Supplier", 2 => "No. of Recipients", 4 => "No. of Documents", 6 => "Total value of supplies made", 10 => "Total Taxable Value", 11 => "Total Cess")),
            report_gstr_row(12, array(0 => 0, 2 => 0, 4 => 0, 6 => 0, 10 => 0, 11 => 0)),
            array("Supplier GSTIN/UIN", "Supplier Name", "Recipient GSTIN/UIN", "Recipient Name", "Document Number", "Document Date", "Value of supplies made", "Place Of Supply", "Document type", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "ecourp2b" => array(
            report_gstr_row(10, array(0 => "Summary For Supplies U/s 9(5)-15-URP2B", 9 => "HELP")),
            report_gstr_row(10, array(0 => "No. of Recipients", 2 => "No. of Documents", 4 => "Total value of supplies made", 8 => "Total Taxable Value", 9 => "Total Cess")),
            report_gstr_row(10, array(0 => 0, 2 => 0, 4 => 0, 8 => 0, 9 => 0)),
            array("Recipient GSTIN/UIN", "Recipient Name", "Document Number", "Document Date", "Value of supplies made", "Place Of Supply", "Document type", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "ecob2c" => array(
            report_gstr_row(6, array(0 => "Summary For Supplies U/s 9(5)-15-B2C", 5 => "HELP")),
            report_gstr_row(6, array(0 => "No. of Supplier", 3 => "Total Taxable Value", 5 => "Total Cess")),
            report_gstr_row(6, array(0 => 0, 3 => 0, 5 => 0)),
            array("Supplier GSTIN/UIN", "Supplier Name", "Place Of Supply", "Taxable Value", "Rate", "Cess Amount"),
        ),
        "ecourp2c" => array(
            report_gstr_row(4, array(0 => "Summary For Supplies U/s 9(5)-15-URP2C", 3 => "HELP")),
            report_gstr_row(4, array(1 => "Total Taxable Value", 3 => "Total Cess")),
            report_gstr_row(4, array(1 => 0, 3 => 0)),
            array("Place Of Supply", "Taxable Value", "Rate", "Cess Amount"),
        ),
        "ecoab2b" => array(
            report_gstr_row(14, array(0 => "Summary For Supplies U/s 9(5) - 15A-B2B", 1 => "Original details", 6 => "Revised details", 13 => "HELP")),
            report_gstr_row(14, array(0 => "No. of Supplier", 2 => "No. of Recipients", 4 => "No. of Documents", 8 => "Total value of supplies made", 12 => "Total Taxable Value", 13 => "Total Cess")),
            report_gstr_row(14, array(0 => 0, 2 => 0, 4 => 0, 8 => 0, 12 => 0, 13 => 0)),
            array("Supplier GSTIN/UIN", "Supplier Name", "Recipient GSTIN/UIN", "Recipient Name", "Original Document Number", "Original Document Date", "Revised Document Number", "Revised Document Date", "Value of supplies made", "Place Of Supply", "Document type", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "ecoab2c" => array(
            report_gstr_row(8, array(0 => "Summary For Supplies U/s 9(5)-15A-B2C", 1 => "Original details", 4 => "Revised details", 7 => "HELP")),
            report_gstr_row(8, array(2 => "No. of Supplier", 6 => "Total Taxable Value", 7 => "Total Cess")),
            report_gstr_row(8, array(2 => 0, 6 => 0, 7 => 0)),
            array("Financial Year", "Original Month", "Supplier GSTIN/UIN", "Supplier Name", "Place Of Supply", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "ecoaurp2b" => array(
            report_gstr_row(12, array(0 => "Summary For Supplies U/s 9(5)-15A-URP2B", 1 => "Original details", 4 => "Revised details", 11 => "HELP")),
            report_gstr_row(12, array(0 => "No. of Recipients", 2 => "No. of Documents", 6 => "Total value of supplies made", 10 => "Total Taxable Value", 11 => "Total Cess")),
            report_gstr_row(12, array(0 => 0, 2 => 0, 6 => 0, 10 => 0, 11 => 0)),
            array("Recipient GSTIN/UIN", "Recipient Name", "Original Document Number", "Original Document Date", "Revised Document Number", "Revised Document Date", "Value of supplies made", "Document type", "Place Of Supply", "Rate", "Taxable Value", "Cess Amount"),
        ),
        "ecoaurp2c" => array(
            report_gstr_row(6, array(0 => "Summary For Supplies U/s 9(5)-15A-URP2C", 1 => "Original details", 2 => "Revised details", 5 => "HELP")),
            report_gstr_row(6, array(4 => "Total Taxable Value", 5 => "Total Cess")),
            report_gstr_row(6, array(4 => 0, 5 => 0)),
            array("Financial Year", "Original Month", "Place Of Supply", "Rate", "Taxable Value", "Cess Amount"),
        ),
    );
}

function report_gstr1_master_sheet() {
    $columns = array(
        array("UQC", "BAG-BAGS", "BAL-BALE", "BDL-BUNDLES", "BKL-BUCKLES", "BOU-BILLION OF UNITS", "BOX-BOX", "BTL-BOTTLES", "BUN-BUNCHES", "CAN-CANS", "CBM-CUBIC METERS", "CCM-CUBIC CENTIMETERS", "CMS-CENTIMETERS", "CTN-CARTONS", "DOZ-DOZENS", "DRM-DRUMS", "GGK-GREAT GROSS", "GMS-GRAMMES", "GRS-GROSS", "GYD-GROSS YARDS", "KGS-KILOGRAMS", "KLR-KILOLITRE", "KME-KILOMETRE", "LTR-LITRES", "MLT-MILILITRE", "MTR-METERS", "MTS-METRIC TON", "NOS-NUMBERS", "PAC-PACKS", "PCS-PIECES", "PRS-PAIRS", "QTL-QUINTAL", "ROL-ROLLS", "SET-SETS", "SQF-SQUARE FEET", "SQM-SQUARE METERS", "SQY-SQUARE YARDS", "TBS-TABLETS", "TGM-TEN GROSS", "THD-THOUSANDS", "TON-TONNES", "TUB-TUBES", "UGS-US GALLONS", "UNT-UNITS", "YDS-YARDS", "OTH-OTHERS"),
        array("Export Type", "WOPAY", "WPAY"),
        array("Reverse Charge/Provisional Assessment", "N", "Y"),
        array("Note Type", "C", "D"),
        array("Type", "OE", "E"),
        array("Tax Rate", "0", "0.1", "0.25", "1", "1.5", "3", "5", "6", "7.5", "12", "18", "28"),
        array("POS", "01-Jammu & Kashmir", "02-Himachal Pradesh", "03-Punjab", "04-Chandigarh", "05-Uttarakhand", "06-Haryana", "07-Delhi", "08-Rajasthan", "09-Uttar Pradesh", "10-Bihar", "11-Sikkim", "12-Arunachal Pradesh", "13-Nagaland", "14-Manipur", "15-Mizoram", "16-Tripura", "17-Meghalaya", "18-Assam", "19-West Bengal", "20-Jharkhand", "21-Odisha", "22-Chhattisgarh", "23-Madhya Pradesh", "24-Gujarat", "25-Daman & Diu", "26-Dadra & Nagar Haveli & Daman & Diu", "27-Maharashtra", "29-Karnataka", "30-Goa", "31-Lakshdweep", "32-Kerala", "33-Tamil Nadu", "34-Puducherry", "35-Andaman & Nicobar Islands", "36-Telangana", "37-Andhra Pradesh", "38-Ladakh", "97-Other Territory"),
        array("Invoice Type", "Regular B2B", "SEZ supplies with payment", "SEZ supplies without payment", "Deemed Exp", "Intra-State supplies attracting IGST"),
        array("Nature  of Document", "Invoices for outward supply", "Invoices for inward supply from unregistered person", "Revised Invoice", "Debit Note", "Credit Note", "Receipt Voucher", "Payment Voucher", "Refund Voucher", "Delivery Challan for job work", "Delivery Challan for supply on approval", "Delivery Challan in case of liquid gas", "Delivery Challan in case other than by way of supply (excluding at S no. 9 to 11)"),
        array("UR Type", "B2CL", "EXPWP", "EXPWOP"),
        array("Supply Type", "Inter State", "Intra State"),
        array("Month", "JANUARY", "FEBRUARY", "MARCH", "APRIL", "MAY", "JUNE", "JULY", "AUGUST", "SEPTEMBER", "OCTOBER", "NOVEMBER", "DECEMBER"),
        array("Financial Year", "2017-18", "2018-19", "2019-20", "2020-21", "2021-22", "2022-23", "2023-24", "2024-25"),
        array("Differential Percentage", "", "65.00"),
        array("POS96", "01-Jammu & Kashmir", "02-Himachal Pradesh", "03-Punjab", "04-Chandigarh", "05-Uttarakhand", "06-Haryana", "07-Delhi", "08-Rajasthan", "09-Uttar Pradesh", "10-Bihar", "11-Sikkim", "12-Arunachal Pradesh", "13-Nagaland", "14-Manipur", "15-Mizoram", "16-Tripura", "17-Meghalaya", "18-Assam", "19-West Bengal", "20-Jharkhand", "21-Odisha", "22-Chhattisgarh", "23-Madhya Pradesh", "24-Gujarat", "25-Daman & Diu", "26-Dadra & Nagar Haveli & Daman & Diu", "27-Maharashtra", "29-Karnataka", "30-Goa", "31-Lakshdweep", "32-Kerala", "33-Tamil Nadu", "34-Puducherry", "35-Andaman & Nicobar Islands", "36-Telangana", "37-Andhra Pradesh", "38-Ladakh", "96-Foreign Country", "97-Other Territory"),
        array("Nature of Supply", "Liable to collect tax u/s 52(TCS)", "Liable to pay tax u/s 9(5)"),
    );
    $height = 1;
    foreach ($columns as $column) {
        if (count($column) > $height) {
            $height = count($column);
        }
    }
    $rows = array();
    for ($r = 0; $r < $height; $r++) {
        $row = array();
        foreach ($columns as $column) {
            $row[] = isset($column[$r]) ? $column[$r] : "";
        }
        $rows[] = $row;
    }
    return $rows;
}

function report_gstr1_sheets($con, $from, $to) {
    $data = report_gstr1($con, $from, $to);
    $taxable = 0.0;
    $igst = 0.0;
    $cgst = 0.0;
    $sgst = 0.0;
    $blank = report_gstr1_blank_sheets();

    $recipients = array();
    $invoices = array();
    $invoiceValue = 0.0;
    $b2bTaxable = 0.0;
    $b2bRows = array(
        report_gstr_row(13, array(0 => "Summary For B2B, SEZ, DE (4A, 4B, 6B, 6C)", 12 => "HELP")),
        report_gstr_row(13, array(0 => "No. of Recipients", 2 => "No. of Invoices", 4 => "Total Invoice Value", 11 => "Total Taxable Value", 12 => "Total Cess")),
        report_gstr_row(13, array()),
        array("GSTIN/UIN of Recipient", "Receiver Name", "Invoice Number", "Invoice date", "Invoice Value", "Place Of Supply", "Reverse Charge", "Applicable % of Tax Rate", "Invoice Type", "E-Commerce GSTIN", "Rate", "Taxable Value", "Cess Amount"),
    );
    foreach ($data["b2b"] as $row) {
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $b2bTaxable += $row["taxable"];
        $recipients[$row["gstin"]] = true;
        if (!isset($invoices[$row["bill_no"]])) {
            $invoices[$row["bill_no"]] = true;
            $invoiceValue += $row["invoice_value"];
        }
        $b2bRows[] = array(
            $row["gstin"], $row["name"], $row["bill_no"], report_gstr_date($row["bill_date"]), (float) $row["invoice_value"],
            $row["place"], "N", "", "Regular B2B", "",
            (float) $row["rate"], (float) $row["taxable"], 0,
        );
    }
    $b2bRows[2] = report_gstr_row(13, array(0 => count($recipients), 2 => count($invoices), 4 => (float) $invoiceValue, 11 => (float) $b2bTaxable, 12 => 0));

    $b2clInvoices = array();
    $b2clValue = 0.0;
    $b2clTaxable = 0.0;
    $b2clRows = array(
        report_gstr_row(9, array(0 => "Summary For B2CL(5)", 8 => "HELP")),
        report_gstr_row(9, array(0 => "No. of Invoices")),
        report_gstr_row(9, array()),
        array("Invoice Number", "Invoice date", "Invoice Value", "Place Of Supply", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount", "E-Commerce GSTIN"),
    );
    foreach ($data["b2cl"] as $row) {
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $b2clTaxable += $row["taxable"];
        if (!isset($b2clInvoices[$row["bill_no"]])) {
            $b2clInvoices[$row["bill_no"]] = true;
            $b2clValue += $row["invoice_value"];
        }
        $b2clRows[] = array(
            $row["bill_no"], report_gstr_date($row["bill_date"]), (float) $row["invoice_value"], $row["place"], "",
            (float) $row["rate"], (float) $row["taxable"], 0, "",
        );
    }
    $b2clRows[2] = report_gstr_row(9, array(0 => count($b2clInvoices), 2 => (float) $b2clValue, 6 => (float) $b2clTaxable, 7 => 0));

    $b2csTaxable = 0.0;
    $b2csRows = array(
        report_gstr_row(7, array(0 => "Summary For B2CS(7)", 6 => "HELP")),
        report_gstr_row(7, array(4 => "Total Taxable  Value", 5 => "Total Cess")),
        report_gstr_row(7, array()),
        array("Type", "Place Of Supply", "Applicable % of Tax Rate", "Rate", "Taxable Value", "Cess Amount", "E-Commerce GSTIN"),
    );
    foreach ($data["b2cs"] as $row) {
        $taxable += $row["taxable"];
        $igst += $row["igst"];
        $cgst += $row["cgst"];
        $sgst += $row["sgst"];
        $b2csTaxable += $row["taxable"];
        $b2csRows[] = array("OE", $row["place"], "", (float) $row["rate"], (float) $row["taxable"], 0, "");
    }
    $b2csRows[2] = report_gstr_row(7, array(4 => (float) $b2csTaxable, 5 => 0));

    $hsnB2b = report_gstr1_hsn_rows($data["hsn_b2b"]);
    $hsnB2c = report_gstr1_hsn_rows($data["hsn_b2c"]);

    $docsRows = array(
        report_gstr_row(5, array(0 => "Summary of documents issued during the tax period (13)", 4 => "HELP")),
        report_gstr_row(5, array(3 => "Total Number", 4 => "Total Cancelled")),
        report_gstr_row(5, array(3 => (int) $data["bill_count"], 4 => 0)),
        array("Nature of Document", "Sr. No. From", "Sr. No. To", "Total Number", "Cancelled"),
    );
    if ($data["bill_count"] > 0) {
        $docsRows[] = array("Invoices for outward supply", $data["bill_from"], $data["bill_to"], (int) $data["bill_count"], 0);
    }

    $sheets = array(
        "Help Instruction" => array(
            array("Invoice & other data upload for creation of GSTR 1"),
            array("Fill the data sheets from row 5. Keep the summary and header rows unchanged."),
            array("Sales returns on a bill are reduced from that invoice. Tax is taken from the saved bill."),
        ),
        "b2b,sez,de" => $b2bRows,
        "b2ba" => $blank["b2ba"],
        "b2cl" => $b2clRows,
        "b2cla" => $blank["b2cla"],
        "b2cs" => $b2csRows,
        "b2csa" => $blank["b2csa"],
        "cdnr" => $blank["cdnr"],
        "cdnra" => $blank["cdnra"],
        "cdnur" => $blank["cdnur"],
        "cdnura" => $blank["cdnura"],
        "exp" => $blank["exp"],
        "expa" => $blank["expa"],
        "at" => $blank["at"],
        "ata" => $blank["ata"],
        "atadj" => $blank["atadj"],
        "atadja" => $blank["atadja"],
        "exemp" => $blank["exemp"],
        "hsn(b2b)" => $hsnB2b["sheet"],
        "hsn(b2c)" => $hsnB2c["sheet"],
        "docs" => $docsRows,
        "eco" => $blank["eco"],
        "ecoa" => $blank["ecoa"],
        "ecob2b" => $blank["ecob2b"],
        "ecourp2b" => $blank["ecourp2b"],
        "ecob2c" => $blank["ecob2c"],
        "ecourp2c" => $blank["ecourp2c"],
        "ecoab2b" => $blank["ecoab2b"],
        "ecoab2c" => $blank["ecoab2c"],
        "ecoaurp2b" => $blank["ecoaurp2b"],
        "ecoaurp2c" => $blank["ecoaurp2c"],
        "master" => report_gstr1_master_sheet(),
    );

    return array(
        "sheets" => $sheets,
        "b2b" => $data["b2b"],
        "b2cl" => $data["b2cl"],
        "b2cs" => $data["b2cs"],
        "hsn_b2b" => $hsnB2b["view"],
        "hsn_b2c" => $hsnB2c["view"],
        "docs" => array(
            "from" => $data["bill_from"],
            "to" => $data["bill_to"],
            "count" => $data["bill_count"],
        ),
        "totals" => array(
            "taxable" => $taxable,
            "igst" => $igst,
            "cgst" => $cgst,
            "sgst" => $sgst,
            "bills" => $data["bill_count"],
        ),
    );
}
