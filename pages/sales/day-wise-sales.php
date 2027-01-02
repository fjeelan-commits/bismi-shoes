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

$billSql = "SELECT h.id, h.bill_no, h.bill_date, c.customer_name, h.sale_amount, h.return_amount, h.bill_amount,
    COALESCE(q.qty, 0) AS qty,
    COALESCE(p.pay_cash, 0) AS pay_cash,
    COALESCE(p.pay_card, 0) AS pay_card,
    COALESCE(p.pay_upi, 0) AS pay_upi
    FROM sales_header h
    JOIN customer_master c ON c.cust_id = h.customer_id
    LEFT JOIN (
        SELECT sales_id,
            SUM(CASE WHEN pay_mode = 'cash' THEN amount ELSE 0 END) AS pay_cash,
            SUM(CASE WHEN pay_mode = 'card' THEN amount ELSE 0 END) AS pay_card,
            SUM(CASE WHEN pay_mode = 'upi' THEN amount ELSE 0 END) AS pay_upi
        FROM sales_payments
        GROUP BY sales_id
    ) p ON p.sales_id = h.id
    LEFT JOIN (
        SELECT sales_id, SUM(CASE WHEN line_type = 'sale' THEN qty ELSE -qty END) AS qty
        FROM sales_lines
        GROUP BY sales_id
    ) q ON q.sales_id = h.id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY h.bill_date, h.bill_no";
$billStmt = $con->prepare($billSql);
purchase_bind($billStmt, $types, $params);
$billStmt->execute();
$billList = $billStmt->get_result();

$billGroups = array();
$billTotals = array("sale" => 0, "return" => 0, "qty" => 0, "bill" => 0, "cash" => 0, "card" => 0, "upi" => 0, "pay" => 0);
if ($billList) {
    while ($row = $billList->fetch_assoc()) {
        $date = $row["bill_date"];
        if (!isset($billGroups[$date])) {
            $billGroups[$date] = array(
                "rows" => array(),
                "totals" => array("sale" => 0, "return" => 0, "qty" => 0, "bill" => 0, "cash" => 0, "card" => 0, "upi" => 0, "pay" => 0),
            );
        }
        $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
        $billGroups[$date]["rows"][] = $row;
        $billGroups[$date]["totals"]["sale"] += (float) $row["sale_amount"];
        $billGroups[$date]["totals"]["return"] += (float) $row["return_amount"];
        $billGroups[$date]["totals"]["qty"] += (float) $row["qty"];
        $billGroups[$date]["totals"]["bill"] += (float) $row["bill_amount"];
        $billGroups[$date]["totals"]["cash"] += (float) $row["pay_cash"];
        $billGroups[$date]["totals"]["card"] += (float) $row["pay_card"];
        $billGroups[$date]["totals"]["upi"] += (float) $row["pay_upi"];
        $billGroups[$date]["totals"]["pay"] += $payTotal;
        $billTotals["sale"] += (float) $row["sale_amount"];
        $billTotals["return"] += (float) $row["return_amount"];
        $billTotals["qty"] += (float) $row["qty"];
        $billTotals["bill"] += (float) $row["bill_amount"];
        $billTotals["cash"] += (float) $row["pay_cash"];
        $billTotals["card"] += (float) $row["pay_card"];
        $billTotals["upi"] += (float) $row["pay_upi"];
        $billTotals["pay"] += $payTotal;
    }
}

$reportDates = array_keys($billGroups);
rsort($reportDates);

if (isset($_GET["download"])) {
    $sheet = array();
    $sno = 1;
    foreach ($reportDates as $date) {
        $billGroup = $billGroups[$date];
        $sheet[] = array(date("d-m-Y", strtotime($date)));
        $sheet[] = array("S.No.", "Bill No.", "Bill Date", "Customer Name", "Sales Amount", "Sales Return Amount", "Qty", "Bill Amount", "Cash", "Card", "UPI", "Total");
        foreach ($billGroup["rows"] as $row) {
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
        $dayBill = $billGroup["totals"];
        $sheet[] = array("", "", "", "Day Total", $dayBill["sale"], $dayBill["return"], $dayBill["qty"], $dayBill["bill"], $dayBill["cash"], $dayBill["card"], $dayBill["upi"], $dayBill["pay"]);
        $sheet[] = array("");
    }
    if (count($reportDates) > 0) {
        $sheet[] = array("", "", "", "Total", $billTotals["sale"], $billTotals["return"], $billTotals["qty"], $billTotals["bill"], $billTotals["cash"], $billTotals["card"], $billTotals["upi"], $billTotals["pay"]);
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("DayWiseSales_" . $stamp . ".xls", array("Day Wise Sales" => $sheet));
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
    <h1>Day Wise Sales</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Sales</li>
        <li class="breadcrumb-item">Sales Report</li>
        <li class="breadcrumb-item active">Day Wise Sales</li>
      </ol>
    </nav>
  </div>

  <section class="section">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
        <form class="row g-2" method="get" action="day-wise-sales.php">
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
            <a class="btn btn-outline-primary" href="day-wise-sales.php?<?php echo purchase_h($excelQuery); ?>">Excel</a>
          </div>
        </form>
        <p class="form-text mb-0 mt-2">Press F2 in Customer Name to pick from the customer list.</p>
      </div>
    </div>

    <?php if (count($reportDates) > 0) { $sno = 1; foreach ($reportDates as $date) {
      $billGroup = $billGroups[$date];
    ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h(date("d-m-Y", strtotime($date))); ?></h5>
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
              <?php foreach ($billGroup["rows"] as $row) {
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
              <?php } ?>
            </tbody>
            <?php $day = $billGroup["totals"]; ?>
            <tfoot>
              <tr>
                <th colspan="4">Day Total</th>
                <th class="text-end"><?php echo purchase_h(report_money($day["sale"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["return"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_qty($day["qty"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["bill"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["cash"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["card"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["upi"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($day["pay"])); ?></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
    <?php } ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Grand Total</h5>
        <div class="table-responsive">
          <table class="table table-sm mb-0">
            <thead>
              <tr>
                <th>Sales</th>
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
              <tr>
                <th>Total</th>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["sale"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["return"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_qty($billTotals["qty"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["bill"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["cash"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["card"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["upi"])); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($billTotals["pay"])); ?></td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php } else { ?>
    <div class="card">
      <div class="card-body">
        <p class="mb-0 text-center">No bills for this filter</p>
      </div>
    </div>
    <?php } ?>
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
