<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$from = report_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = report_date(isset($_GET["to"]) ? $_GET["to"] : "");
$customerId = isset($_GET["customer_id"]) ? (int) $_GET["customer_id"] : 0;
$customerName = report_text(isset($_GET["customer_name"]) ? $_GET["customer_name"] : "");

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
if ($customerId > 0) {
    $where[] = "h.customer_id = ?";
    $types .= "i";
    $params[] = $customerId;
} elseif ($customerName !== "") {
    $where[] = "c.customer_name = ?";
    $types .= "s";
    $params[] = $customerName;
}

$sql = "SELECT h.id, h.bill_no, h.bill_date, c.customer_name, h.sale_amount, h.return_amount, h.bill_amount,
    COALESCE((SELECT SUM(CASE WHEN sl.line_type = 'sale' THEN sl.qty ELSE -sl.qty END) FROM sales_lines sl WHERE sl.sales_id = h.id), 0) AS qty,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'cash' THEN p.amount ELSE 0 END), 0) AS pay_cash,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'card' THEN p.amount ELSE 0 END), 0) AS pay_card,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'upi' THEN p.amount ELSE 0 END), 0) AS pay_upi
    FROM sales_header h
    JOIN customer_master c ON c.cust_id = h.customer_id
    LEFT JOIN sales_payments p ON p.sales_id = h.id
    WHERE " . implode(" AND ", $where) . "
    GROUP BY h.id, h.bill_no, h.bill_date, c.customer_name, h.sale_amount, h.return_amount, h.bill_amount
    ORDER BY h.bill_date desc, h.bill_no desc";
$stmt = $con->prepare($sql);
purchase_bind($stmt, $types, $params);
$stmt->execute();
$list = $stmt->get_result();

$totals = array("sale" => 0, "return" => 0, "qty" => 0, "bill" => 0, "cash" => 0, "card" => 0, "upi" => 0, "pay" => 0);
$rows = array();
if ($list) {
    while ($row = $list->fetch_assoc()) {
        $rows[] = $row;
        $totals["sale"] += (float) $row["sale_amount"];
        $totals["return"] += (float) $row["return_amount"];
        $totals["qty"] += (float) $row["qty"];
        $totals["bill"] += (float) $row["bill_amount"];
        $totals["cash"] += (float) $row["pay_cash"];
        $totals["card"] += (float) $row["pay_card"];
        $totals["upi"] += (float) $row["pay_upi"];
        $totals["pay"] += (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
    }
}

if (isset($_GET["download"])) {
    $sheet = array(array("S.No.", "Bill No.", "Bill Date", "Customer Name", "Sales Amount", "Sales Return Amount", "Qty", "Bill Amount", "Cash", "Card", "UPI", "Total"));
    $sno = 1;
    foreach ($rows as $row) {
        $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
        $sheet[] = array(
            $sno++,
            $row["bill_no"],
            $row["bill_date"],
            $row["customer_name"],
            (float) $row["sale_amount"],
            (float) $row["return_amount"],
            (float) $row["qty"],
            (float) $row["bill_amount"],
            (float) $row["pay_cash"],
            (float) $row["pay_card"],
            (float) $row["pay_upi"],
            $payTotal,
        );
    }
    if (count($rows) > 0) {
        $sheet[] = array("", "", "", "Total", $totals["sale"], $totals["return"], $totals["qty"], $totals["bill"], $totals["cash"], $totals["card"], $totals["upi"], $totals["pay"]);
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("DayWise_" . $stamp . ".xls", array("Day Wise" => $sheet));
}
$excelQuery = http_build_query(array(
    "from" => $from,
    "to" => $to,
    "customer_id" => $customerId,
    "customer_name" => $customerName,
    "download" => "1",
));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Day Wise</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Sales</li>
        <li class="breadcrumb-item active">Day Wise</li>
      </ol>
    </nav>
  </div>

  <section class="section">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
        <form class="row g-2" method="get" action="day-wise-reports.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From Date</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo purchase_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To Date</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo purchase_h($to); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="customer_name">Customer Name</label>
            <input type="hidden" name="customer_id" id="customer_id" value="<?php echo (int) $customerId; ?>">
            <input type="text" class="form-control" id="customer_name" name="customer_name" value="<?php echo purchase_h($customerName); ?>" data-lookup="customer" data-lookup-label="Customers" data-id-target="customer_id" placeholder="Press F2" autocomplete="off">
          </div>
          <div class="col-md-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="day-wise-reports.php?<?php echo purchase_h($excelQuery); ?>">Excel</a>
          </div>
        </form>
        <p class="form-text mb-0 mt-2">Press F2 in Customer Name to pick from the customer list.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Bills</h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm">
            <thead>
              <tr>
                <th>S.No.</th>
                <th>Bill No.</th>
                <th>Bill Date</th>
                <th>Customer Name</th>
                <th class="text-end">Sales Amount</th>
                <th class="text-end">Sales Return Amount</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Bill Amount</th>
                <th class="text-end">Cash</th>
                <th class="text-end">Card</th>
                <th class="text-end">UPI</th>
                <th class="text-end">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($rows) > 0) { $sno = 1; foreach ($rows as $row) {
                $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
              ?>
                <tr>
                  <td><?php echo $sno++; ?></td>
                  <td><a href="sales-entry.php?id=<?php echo (int) $row["id"]; ?>"><?php echo purchase_h($row["bill_no"]); ?></a></td>
                  <td><?php echo purchase_h(date("d-m-Y", strtotime($row["bill_date"]))); ?></td>
                  <td><?php echo purchase_h($row["customer_name"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["sale_amount"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["return_amount"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_qty($row["qty"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["bill_amount"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_cash"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_card"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_upi"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($payTotal)); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="12" class="text-center">No bills for this filter</td></tr>
              <?php } ?>
            </tbody>
            <?php if (count($rows) > 0) { ?>
            <tfoot>
              <tr>
                <th colspan="4">Total</th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["sale"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["return"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_qty($totals["qty"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["bill"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["cash"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["card"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["upi"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($totals["pay"])); ?></th>
              </tr>
            </tfoot>
            <?php } ?>
          </table>
        </div>
      </div>
    </div>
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
<script src="<?php echo BASE_URL; ?>assets/js/report-lookup.js"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
