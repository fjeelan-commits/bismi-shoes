<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$from = report_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = report_date(isset($_GET["to"]) ? $_GET["to"] : "");
$reportFrom = isset($_GET["report_from"]) ? $_GET["report_from"] : "";
if (!in_array($reportFrom, array("purchase", "sales", "stock"), true)) {
    $reportFrom = "";
}
$supplierName = report_text(isset($_GET["supplier_name"]) ? $_GET["supplier_name"] : "");
$customerName = report_text(isset($_GET["customer_name"]) ? $_GET["customer_name"] : "");
$filters = array(
    "brand" => report_text(isset($_GET["brand"]) ? $_GET["brand"] : ""),
    "product" => report_text(isset($_GET["product"]) ? $_GET["product"] : ""),
    "article" => report_text(isset($_GET["article"]) ? $_GET["article"] : ""),
    "color" => report_text(isset($_GET["color"]) ? $_GET["color"] : ""),
    "category" => report_text(isset($_GET["category"]) ? $_GET["category"] : ""),
    "size" => report_text(isset($_GET["size"]) ? $_GET["size"] : ""),
    "hsn" => report_text(isset($_GET["hsn"]) ? $_GET["hsn"] : ""),
    "tax" => report_text(isset($_GET["tax"]) ? $_GET["tax"] : ""),
    "mrp" => report_text(isset($_GET["mrp"]) ? $_GET["mrp"] : ""),
);
$qtyRaw = report_text(isset($_GET["qty"]) ? $_GET["qty"] : "");
$qty = ($qtyRaw !== "" && is_numeric(str_replace(",", "", $qtyRaw))) ? (float) str_replace(",", "", $qtyRaw) : null;

$columns = array(
    "brand" => "b.name",
    "product" => "p.name",
    "article" => "a.name",
    "color" => "c.name",
    "category" => "cat.name",
    "size" => "s.name",
    "hsn" => "h.name",
    "tax" => "t.name",
    "mrp" => "m.name",
);

function attribute_where($columns, $filters, $qty, $qtySql, &$types, &$params) {
    $where = array();
    foreach ($columns as $key => $sqlName) {
        if ($filters[$key] === "") {
            continue;
        }
        $where[] = $sqlName . " = ?";
        $types .= "s";
        $params[] = $filters[$key];
    }
    if ($qty !== null) {
        $where[] = $qtySql;
        $types .= "d";
        $params[] = $qty;
    }
    return $where;
}

$rows = array();
$ran = false;
$note = "";
if ($reportFrom !== "") {
    $ran = true;
    $types = "";
    $params = array();
    if ($reportFrom === "purchase") {
        if ($customerName !== "") {
            $note = "Customer Name applies to Sales, so it was left out of this Purchase report.";
        }
        $where = attribute_where($columns, $filters, $qty, "ROUND(pi.qty, 2) = ROUND(?, 2)", $types, $params);
        if ($from !== "") {
            $where[] = "ph.grn_date >= ?";
            $types .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[] = "ph.grn_date <= ?";
            $types .= "s";
            $params[] = $to;
        }
        if ($supplierName !== "") {
            $where[] = "sm.supplier_name = ?";
            $types .= "s";
            $params[] = $supplierName;
        }
        $sql = "SELECT ph.grn AS doc_no, ph.grn_date AS doc_date, sm.supplier_name AS party, 'Purchase' AS line_label,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color, cat.name AS category,
            s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp, pi.qty, pi.cost, pi.amount
            FROM purchase_items pi
            JOIN purchase_header ph ON ph.id = pi.purchase_id
            JOIN supplier_master sm ON sm.supp_id = ph.supplier_id
            JOIN item_master im ON im.id = pi.item_id
            JOIN brand_master b ON b.id = im.brand_id
            JOIN product_master p ON p.id = im.product_id
            JOIN article_master a ON a.id = im.article_id
            JOIN color_master c ON c.id = im.color_id
            JOIN category_master cat ON cat.id = im.category_id
            JOIN size_master s ON s.id = im.size_id
            JOIN hsn_master h ON h.id = im.hsn_id
            JOIN tax_master t ON t.id = im.tax_id
            JOIN mrp_master m ON m.id = im.mrp_id";
        if (count($where) > 0) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY ph.grn_date, ph.grn, pi.sno";
    } elseif ($reportFrom === "sales") {
        if ($supplierName !== "") {
            $note = "Supplier Name applies to Purchase, so it was left out of this Sales report.";
        }
        $where = attribute_where($columns, $filters, $qty, "ROUND(sl.qty, 2) = ROUND(?, 2)", $types, $params);
        if ($from !== "") {
            $where[] = "sh.bill_date >= ?";
            $types .= "s";
            $params[] = $from;
        }
        if ($to !== "") {
            $where[] = "sh.bill_date <= ?";
            $types .= "s";
            $params[] = $to;
        }
        if ($customerName !== "") {
            $where[] = "cm.customer_name = ?";
            $types .= "s";
            $params[] = $customerName;
        }
        $sql = "SELECT sh.bill_no AS doc_no, sh.bill_date AS doc_date, cm.customer_name AS party,
            CASE WHEN sl.line_type = 'return' THEN 'Sales Return' ELSE 'Sales' END AS line_label,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color, cat.name AS category,
            s.name AS size, h.name AS hsn, sl.tax_name AS tax, m.name AS mrp, sl.qty, sl.selling_price AS cost, sl.amount
            FROM sales_lines sl
            JOIN sales_header sh ON sh.id = sl.sales_id
            JOIN customer_master cm ON cm.cust_id = sh.customer_id
            JOIN item_master im ON im.id = sl.item_id
            JOIN brand_master b ON b.id = im.brand_id
            JOIN product_master p ON p.id = im.product_id
            JOIN article_master a ON a.id = im.article_id
            JOIN color_master c ON c.id = im.color_id
            JOIN category_master cat ON cat.id = im.category_id
            JOIN size_master s ON s.id = im.size_id
            JOIN hsn_master h ON h.id = im.hsn_id
            JOIN tax_master t ON t.id = im.tax_id
            JOIN mrp_master m ON m.id = im.mrp_id";
        if (count($where) > 0) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY sh.bill_date, sh.bill_no, sl.line_type, sl.sno";
    } else {
        if ($from !== "" || $to !== "" || $supplierName !== "" || $customerName !== "") {
            $note = "Stock is the quantity on hand now. Dates, supplier, and customer apply to Purchase and Sales.";
        }
        $where = attribute_where($columns, $filters, $qty, "ROUND(st.qty_on_hand, 2) = ROUND(?, 2)", $types, $params);
        $sql = "SELECT im.barcode AS doc_no, NULL AS doc_date, '' AS party, 'Stock' AS line_label, im.picture,
            b.name AS brand, p.name AS product, a.name AS article, c.name AS color, cat.name AS category,
            s.name AS size, h.name AS hsn, t.name AS tax, m.name AS mrp, st.qty_on_hand AS qty, im.cost, im.cost AS amount
            FROM stock st
            JOIN item_master im ON im.id = st.item_id
            JOIN brand_master b ON b.id = im.brand_id
            JOIN product_master p ON p.id = im.product_id
            JOIN article_master a ON a.id = im.article_id
            JOIN color_master c ON c.id = im.color_id
            JOIN category_master cat ON cat.id = im.category_id
            JOIN size_master s ON s.id = im.size_id
            JOIN hsn_master h ON h.id = im.hsn_id
            JOIN tax_master t ON t.id = im.tax_id
            JOIN mrp_master m ON m.id = im.mrp_id";
        if (count($where) > 0) {
            $sql .= " WHERE " . implode(" AND ", $where);
        }
        $sql .= " ORDER BY b.name, p.name, a.name, s.name";
    }
    $stmt = $con->prepare($sql);
    purchase_bind($stmt, $types, $params);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $rows[] = $row;
    }
}

if (isset($_GET["download"]) && $ran) {
    $header = array("S.No.");
    if ($reportFrom === "stock") {
        $header[] = "Picture";
        $header[] = "Barcode";
    } else {
        $header[] = $reportFrom === "purchase" ? "GRN" : "Bill No.";
        $header[] = "Date";
        $header[] = $reportFrom === "purchase" ? "Supplier Name" : "Customer Name";
    }
    $header = array_merge($header, array("Type", "Brand", "Product", "Article", "Color", "Category", "Size", "HSN", "Tax", "MRP", "QTY", $reportFrom === "sales" ? "Selling Price" : "Cost"));
    if ($reportFrom !== "stock") {
        $header[] = "Amount";
    }
    $sheet = array($header);
    $pictures = array();
    $sno = 1;
    $qtyTotal = 0.0;
    $amountTotal = 0.0;
    foreach ($rows as $row) {
        $qtyTotal += (float) $row["qty"];
        $amountTotal += (float) $row["amount"];
        $line = array($sno++);
        if ($reportFrom === "stock") {
            $line[] = "";
            $line[] = $row["doc_no"];
        } else {
            $line[] = $row["doc_no"];
            $line[] = $row["doc_date"];
            $line[] = $row["party"];
        }
        $line[] = $row["line_label"];
        $line[] = $row["brand"];
        $line[] = $row["product"];
        $line[] = $row["article"];
        $line[] = $row["color"];
        $line[] = $row["category"];
        $line[] = $row["size"];
        $line[] = $row["hsn"];
        $line[] = $row["tax"];
        $line[] = $row["mrp"];
        $line[] = (float) $row["qty"];
        $line[] = (float) $row["cost"];
        if ($reportFrom !== "stock") {
            $line[] = (float) $row["amount"];
        }
        $sheet[] = $line;
        if ($reportFrom === "stock" && item_picture_exists($row["picture"])) {
            $pictures[count($sheet) - 1] = item_picture_dir() . $row["picture"];
        }
    }
    if (count($rows) > 0) {
        $totalRow = array_fill(0, count($header), "");
        $totalRow[0] = "Total";
        $qtyIndex = $reportFrom === "stock" ? 13 : 14;
        $totalRow[$qtyIndex] = $qtyTotal;
        if ($reportFrom !== "stock") {
            $totalRow[$qtyIndex + 2] = $amountTotal;
        }
        $sheet[] = $totalRow;
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    if ($reportFrom === "stock") {
        report_xlsx("AttributeWise_stock_" . $stamp . ".xlsx", "Attribute Wise", $sheet, $pictures, 1);
    }
    report_xls("AttributeWise_" . $reportFrom . "_" . $stamp . ".xls", array("Attribute Wise" => $sheet));
}
$excelParams = array(
    "from" => $from,
    "to" => $to,
    "report_from" => $reportFrom,
    "supplier_name" => $supplierName,
    "customer_name" => $customerName,
    "qty" => $qtyRaw,
    "download" => "1",
);
foreach ($filters as $key => $value) {
    $excelParams[$key] = $value;
}
$excelQuery = http_build_query($excelParams);

$lookupFields = array(
    "supplier_name" => array("label" => "Supplier Name", "popup" => "Suppliers", "type" => "supplier"),
    "customer_name" => array("label" => "Customer Name", "popup" => "Customers", "type" => "customer"),
    "brand" => array("label" => "Brand", "popup" => "Brands", "type" => "brand"),
    "product" => array("label" => "Product", "popup" => "Products", "type" => "product"),
    "article" => array("label" => "Article", "popup" => "Articles", "type" => "article"),
    "color" => array("label" => "Color", "popup" => "Colors", "type" => "color"),
    "category" => array("label" => "Category", "popup" => "Categories", "type" => "category"),
    "size" => array("label" => "Size", "popup" => "Sizes", "type" => "size"),
    "hsn" => array("label" => "HSN", "popup" => "HSN codes", "type" => "hsn"),
    "tax" => array("label" => "Tax", "popup" => "Tax rates", "type" => "tax"),
    "mrp" => array("label" => "MRP", "popup" => "MRP values", "type" => "mrp"),
);
$fieldValues = array_merge(array("supplier_name" => $supplierName, "customer_name" => $customerName), $filters);

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Attribute Wise Reports</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Miscellaneous Reports</li>
        <li class="breadcrumb-item active">Attribute Wise</li>
      </ol>
    </nav>
  </div>

  <section class="section">
  <div class="row">
    <div class="col-md-3">
      <div class="card">
          <div class="card-body">
            <h5 class="card-title">Filters</h5>
        <form class="row"  method="get" action="attribute-wise-reports.php">
          <div class="row p-1">
            <div class="col-md-6">
              <label class="form-label" for="from" style="font-size:11px;">From Date</label>
            </div>
            <div class="col-md-6">
              <input type="date" style="font-size:11px;" class="form-control"  id="from" name="from" value="<?php echo purchase_h($from); ?>">
            </div>
          </div>
          <div class="row p-1">
            <div class="col-md-6">
              <label class="form-label" for="to" style="font-size:11px;">To Date</label>
            </div>
            <div class="col-md-6">
              <input type="date" style="font-size:11px;" class="form-control" id="to" name="to" value="<?php echo purchase_h($to); ?>">
            </div>
          </div>
          <div class="row p-1">
            <div class="col-md-6">
              <label class="form-label" for="report_from" style="font-size:11px;">Report Type</label>
            </div>
            <div class="col-md-6">
              <select class="form-select" id="report_from" name="report_from" style="font-size:11px;">
                <option value="">Select</option>
                <option value="purchase" <?php echo $reportFrom === "purchase" ? "selected" : ""; ?>>Purchase</option>
                <option value="sales" <?php echo $reportFrom === "sales" ? "selected" : ""; ?>>Sales</option>
                <option value="stock" <?php echo $reportFrom === "stock" ? "selected" : ""; ?>>Stock</option>
              </select>
            </div>
          </div>
        </div>
    </div>
      <div class="row p-3">
          <div class="card p-2">
            <div class="card-body">
            <?php foreach ($lookupFields as $name => $field) { ?>
            <div class="row p-1">
              <div class="col-md-5">
                <label style="font-size:13px;" class="form-label" for="<?php echo purchase_h($name); ?>"><?php echo purchase_h($field["label"]); ?></label>
              </div>
              <div class="col-md-7">
                <input type="text" style="font-size:11px;" class="form-control" id="<?php echo purchase_h($name); ?>" name="<?php echo purchase_h($name); ?>" value="<?php echo purchase_h($fieldValues[$name]); ?>" data-lookup="<?php echo purchase_h($field["type"]); ?>" data-lookup-label="<?php echo purchase_h($field["popup"]); ?>" placeholder="Press F2" autocomplete="off">
              </div>
            </div>
              <?php } ?>
              <div class="row p-1">
                <div class="col-md-5">
                  <label class="form-label" style="font-size:13px;" for="qty">QTY</label>
                </div>
                <div class="col-md-7">
                  <input type="text" style="font-size:11px;" class="form-control" id="qty" name="qty" value="<?php echo purchase_h($qtyRaw); ?>" inputmode="decimal">
                </div>
    
              </div>
              
              <div class="col-12 d-flex gap-2">
                <button class="btn btn-primary" type="submit">Show</button>
                <?php if ($ran) { ?>
                  <a class="btn btn-outline-primary" href="attribute-wise-reports.php?<?php echo purchase_h($excelQuery); ?>">Excel</a>
                <?php } ?>
              </div>
            </div>
    
          </div>
      </div>
    </div>

      <div class="col-md-9">
            <?php if ($ran) { ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h(ucfirst($reportFrom)); ?></h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm datatable" style="font-size:12px;">
            <thead>
              <tr>
                <th>S.No.</th>
                <th><?php echo $reportFrom === "stock" ? "Barcode" : ($reportFrom === "purchase" ? "GRN" : "Bill No."); ?></th>
                <?php if ($reportFrom !== "stock") { ?><th>Date</th><th><?php echo $reportFrom === "purchase" ? "Supplier Name" : "Customer Name"; ?></th><?php } ?>
                <th>Type</th>
                <th>Brand</th>
                <th>Product</th>
                <th>Article</th>
                <th>Color</th>
                <th>Category</th>
                <th>Size</th>
                <th>HSN</th>
                <th>Tax</th>
                <th>MRP</th>
                <th class="text-end">QTY</th>
                <th class="text-end"><?php echo $reportFrom === "sales" ? "Selling Price" : "Cost"; ?></th>
                <?php if ($reportFrom !== "stock") { ?><th class="text-end">Amount</th><?php } ?>
              </tr>
            </thead>
            <tbody>
              <?php
                $qtyTotal = 0.0;
                $amountTotal = 0.0;
                if (count($rows) === 0) {
              ?>
                <tr><td colspan="18" class="text-center">No rows for this filter</td></tr>
              <?php } else { $sno = 1; foreach ($rows as $row) {
                $qtyTotal += (float) $row["qty"];
                $amountTotal += (float) $row["amount"];
              ?>
                <tr>
                  <td><?php echo $sno++; ?></td>
                  <td><?php echo purchase_h($row["doc_no"]); ?></td>
                  <?php if ($reportFrom !== "stock") { ?>
                    <td><?php echo purchase_h($row["doc_date"] ? date("d-m-Y", strtotime($row["doc_date"])) : ""); ?></td>
                    <td><?php echo purchase_h($row["party"]); ?></td>
                  <?php } ?>
                  <td><?php echo purchase_h($row["line_label"]); ?></td>
                  <td><?php echo purchase_h($row["brand"]); ?></td>
                  <td><?php echo purchase_h($row["product"]); ?></td>
                  <td><?php echo purchase_h($row["article"]); ?></td>
                  <td><?php echo purchase_h($row["color"]); ?></td>
                  <td><?php echo purchase_h($row["category"]); ?></td>
                  <td><?php echo purchase_h($row["size"]); ?></td>
                  <td><?php echo purchase_h($row["hsn"]); ?></td>
                  <td><?php echo purchase_h($row["tax"]); ?></td>
                  <td><?php echo purchase_h($row["mrp"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_qty($row["qty"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["cost"])); ?></td>
                  <?php if ($reportFrom !== "stock") { ?><td class="text-end"><?php echo purchase_h(report_money($row["amount"])); ?></td><?php } ?>
                </tr>
              <?php } } ?>
            </tbody>
            <?php if (count($rows) > 0) { ?>
            <tfoot>
              <tr>
                <th colspan="<?php echo $reportFrom === "stock" ? 12 : 14; ?>">Total</th>
                <th class="text-end"><?php echo purchase_h(report_qty($qtyTotal)); ?></th>
                <th></th>
                <?php if ($reportFrom !== "stock") { ?><th class="text-end"><?php echo purchase_h(report_money($amountTotal)); ?></th><?php } ?>
              </tr>
            </tfoot>
            <?php } ?>
          </table>
        </div>
      </div>
    </div>
          <?php } ?>
      </div>
    </div>
    <!-- <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
     <form class="row g-2" method="get" action="attribute-wise-reports.php" style="border:1px solid red">
      <div class="row">
        <div class="col-md-3">
          <label class="form-label" for="from">From Date</label>
        </div>
        <div class="col-md-3">
          <input type="date" class="form-control" id="from" name="from" value="<?php echo purchase_h($from); ?>">
        </div>
      </div>
      <div class="row">
        <div class="col-md-3">
          <label class="form-label" for="to">To Date</label>
        </div>
        <div class="col-md-3">
          <input type="date" class="form-control" id="to" name="to" value="<?php echo purchase_h($to); ?>">
        </div>
      </div>
      <div class="row">
        <div class="col-md-3">
          <label class="form-label" for="report_from">Report From</label>
        </div>
        <div class="col-md-3">
          <select class="form-select" id="report_from" name="report_from">
            <option value="">Select</option>
            <option value="purchase" <?php echo $reportFrom === "purchase" ? "selected" : ""; ?>>Purchase</option>
            <option value="sales" <?php echo $reportFrom === "sales" ? "selected" : ""; ?>>Sales</option>
            <option value="stock" <?php echo $reportFrom === "stock" ? "selected" : ""; ?>>Stock</option>
          </select>
        </div>
      </div>
          
          

        
        </div>
    </div> -->
      
      <!-- <div class="row">

        <div class="col-sm-3">
          <div class="card p-2">
            <div class="card-body">
            <?php foreach ($lookupFields as $name => $field) { ?>
            <div class="row p-2">
              <div class="col-md-6">
                <label style="font-size:13px;" class="form-label" for="<?php echo purchase_h($name); ?>"><?php echo purchase_h($field["label"]); ?></label>
              </div>
              <div class="col-md-6">
                <input type="text" class="form-control" id="<?php echo purchase_h($name); ?>" name="<?php echo purchase_h($name); ?>" value="<?php echo purchase_h($fieldValues[$name]); ?>" data-lookup="<?php echo purchase_h($field["type"]); ?>" data-lookup-label="<?php echo purchase_h($field["popup"]); ?>" placeholder="Press F2" autocomplete="off">
              </div>
            </div>
              <?php } ?>
              <div class="row p-2">
                <div class="col-md-6">
                  <label class="form-label" for="qty">QTY</label>
                </div>
                <div class="col-md-6">
                  <input type="text" class="form-control" id="qty" name="qty" value="<?php echo purchase_h($qtyRaw); ?>" inputmode="decimal">
                </div>
    
              </div>
              
              <div class="col-12">
                <button class="btn btn-primary" type="submit">Show</button>
              </div>
            </div>
    
          </div>
       </div>
        <div class="col-sm-9">
                <?php if ($ran) { ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h(ucfirst($reportFrom)); ?></h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm datatable">
            <thead>
              <tr>
                <th>S.No.</th>
                <th><?php echo $reportFrom === "stock" ? "Barcode" : ($reportFrom === "purchase" ? "GRN" : "Bill No."); ?></th>
                <?php if ($reportFrom !== "stock") { ?><th>Date</th><th><?php echo $reportFrom === "purchase" ? "Supplier Name" : "Customer Name"; ?></th><?php } ?>
                <th>Type</th>
                <th>Brand</th>
                <th>Product</th>
                <th>Article</th>
                <th>Color</th>
                <th>Category</th>
                <th>Size</th>
                <th>HSN</th>
                <th>Tax</th>
                <th>MRP</th>
                <th class="text-end">QTY</th>
                <th class="text-end"><?php echo $reportFrom === "sales" ? "Selling Price" : "Cost"; ?></th>
                <?php if ($reportFrom !== "stock") { ?><th class="text-end">Amount</th><?php } ?>
              </tr>
            </thead>
            <tbody>
              <?php
                $qtyTotal = 0.0;
                $amountTotal = 0.0;
                if (count($rows) === 0) {
              ?>
                <tr><td colspan="18" class="text-center">No rows for this filter</td></tr>
              <?php } else { $sno = 1; foreach ($rows as $row) {
                $qtyTotal += (float) $row["qty"];
                $amountTotal += (float) $row["amount"];
              ?>
                <tr>
                  <td><?php echo $sno++; ?></td>
                  <td><?php echo purchase_h($row["doc_no"]); ?></td>
                  <?php if ($reportFrom !== "stock") { ?>
                    <td><?php echo purchase_h($row["doc_date"] ? date("d-m-Y", strtotime($row["doc_date"])) : ""); ?></td>
                    <td><?php echo purchase_h($row["party"]); ?></td>
                  <?php } ?>
                  <td><?php echo purchase_h($row["line_label"]); ?></td>
                  <td><?php echo purchase_h($row["brand"]); ?></td>
                  <td><?php echo purchase_h($row["product"]); ?></td>
                  <td><?php echo purchase_h($row["article"]); ?></td>
                  <td><?php echo purchase_h($row["color"]); ?></td>
                  <td><?php echo purchase_h($row["category"]); ?></td>
                  <td><?php echo purchase_h($row["size"]); ?></td>
                  <td><?php echo purchase_h($row["hsn"]); ?></td>
                  <td><?php echo purchase_h($row["tax"]); ?></td>
                  <td><?php echo purchase_h($row["mrp"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_qty($row["qty"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["cost"])); ?></td>
                  <?php if ($reportFrom !== "stock") { ?><td class="text-end"><?php echo purchase_h(report_money($row["amount"])); ?></td><?php } ?>
                </tr>
              <?php } } ?>
            </tbody>
            <?php if (count($rows) > 0) { ?>
            <tfoot>
              <tr>
                <th colspan="<?php echo $reportFrom === "stock" ? 12 : 14; ?>">Total</th>
                <th class="text-end"><?php echo purchase_h(report_qty($qtyTotal)); ?></th>
                <th></th>
                <?php if ($reportFrom !== "stock") { ?><th class="text-end"><?php echo purchase_h(report_money($amountTotal)); ?></th><?php } ?>
              </tr>
            </tfoot>
            <?php } ?>
          </table>
        </div>
      </div>
    </div>
          <?php } ?>
        </div>

      </div> -->

        <p class="form-text mb-0 mt-2">Choose Purchase, Sales, or Stock. Any other field you fill is applied together. Press F2 in a name field to pick from its list.</p>
          <?php if ($note !== "") { ?>
          <div class="alert alert-warning mt-3 mb-0"><?php echo purchase_h($note); ?></div>
          <?php } ?>
    </form>

    
  </section>
</main>

<div id="lookupModal" class="lookup-modal" hidden>
  <div class="lookup-panel">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h5 id="lookupTitle" class="mb-0">Lookup</h5>
      <button type="button" class="btn-close" id="lookupClose" aria-label="Close"></button>
    </div>
    <input type="text" id="lookupFilter" class="form-control mb-2" placeholder="Type to filter">
    <div id="lookupResults" class="lookup-results"></div>
  </div>
</div>
<script>window.REPORT_LOOKUP = <?php echo json_encode(BASE_URL . "pages/reports/lookup.php"); ?>;</script>
<script src="<?php echo BASE_URL; ?>assets/js/report-lookup.js?v=2"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
