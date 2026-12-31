<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();
payment_ensure_schema($con);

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

$sql = "SELECT h.bill_date,
    COUNT(*) AS bills,
    SUM(h.sale_amount) AS sale_amount,
    SUM(h.return_amount) AS return_amount,
    SUM(h.bill_amount) AS bill_amount,
    SUM(COALESCE(q.qty, 0)) AS qty,
    SUM(COALESCE(p.pay_cash, 0)) AS pay_cash,
    SUM(COALESCE(p.pay_card, 0)) AS pay_card,
    SUM(COALESCE(p.pay_upi, 0)) AS pay_upi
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
    GROUP BY h.bill_date
    ORDER BY h.bill_date DESC";
$stmt = $con->prepare($sql);
purchase_bind($stmt, $types, $params);
$stmt->execute();
$list = $stmt->get_result();

$totals = array("bills" => 0, "sale" => 0, "return" => 0, "qty" => 0, "bill" => 0, "cash" => 0, "card" => 0, "upi" => 0, "pay" => 0);
$rows = array();
if ($list) {
    while ($row = $list->fetch_assoc()) {
        $rows[] = $row;
        $totals["bills"] += (int) $row["bills"];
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
    ORDER BY h.bill_date DESC, h.bill_no DESC";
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

$expenseWhere = array("party_type = 'expense'");
$expenseTypes = "";
$expenseParams = array();
if ($from !== "") {
    $expenseWhere[] = "pay_date >= ?";
    $expenseTypes .= "s";
    $expenseParams[] = $from;
}
if ($to !== "") {
    $expenseWhere[] = "pay_date <= ?";
    $expenseTypes .= "s";
    $expenseParams[] = $to;
}
$expenseSql = "SELECT pay_date,
    SUM(CASE WHEN pay_through = 'cash' THEN amount ELSE 0 END) AS pay_cash,
    SUM(CASE WHEN pay_through = 'bank' THEN amount ELSE 0 END) AS pay_bank,
    SUM(amount) AS pay_total
    FROM payment_voucher
    WHERE " . implode(" AND ", $expenseWhere) . "
    GROUP BY pay_date
    ORDER BY pay_date DESC";
$expenseStmt = $con->prepare($expenseSql);
purchase_bind($expenseStmt, $expenseTypes, $expenseParams);
$expenseStmt->execute();
$expenseList = $expenseStmt->get_result();

$expenseTotals = array("cash" => 0, "bank" => 0, "total" => 0);
$expenseRows = array();
if ($expenseList) {
    while ($row = $expenseList->fetch_assoc()) {
        $expenseRows[] = $row;
        $expenseTotals["cash"] += (float) $row["pay_cash"];
        $expenseTotals["bank"] += (float) $row["pay_bank"];
        $expenseTotals["total"] += (float) $row["pay_total"];
    }
}

if (isset($_GET["download"])) {
    $sheet = array(array("Date", "Bills", "Sales Amount", "Sales Return Amount", "Qty", "Bill Amount", "Cash", "Card", "UPI", "Total"));
    foreach ($rows as $row) {
        $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
        $sheet[] = array(
            $row["bill_date"],
            (int) $row["bills"],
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
        $sheet[] = array("Total", $totals["bills"], $totals["sale"], $totals["return"], $totals["qty"], $totals["bill"], $totals["cash"], $totals["card"], $totals["upi"], $totals["pay"]);
    }
    $sheet[] = array("");
    $sheet[] = array("Expense Date", "Cash", "Bank", "Total");
    foreach ($expenseRows as $row) {
        $sheet[] = array(
            $row["pay_date"],
            (float) $row["pay_cash"],
            (float) $row["pay_bank"],
            (float) $row["pay_total"],
        );
    }
    if (count($expenseRows) > 0) {
        $sheet[] = array("Total", $expenseTotals["cash"], $expenseTotals["bank"], $expenseTotals["total"]);
    }
    $sheet[] = array("");
    $sheet[] = array("S.No.", "Bill No.", "Bill Date", "Customer Name", "Sales Amount", "Sales Return Amount", "Qty", "Bill Amount", "Cash", "Card", "UPI", "Total");
    $sno = 1;
    foreach ($billGroups as $date => $group) {
        $sheet[] = array(date("d-m-Y", strtotime($date)));
        foreach ($group["rows"] as $row) {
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
        $day = $group["totals"];
        $sheet[] = array("", "", "", "Day Total", $day["sale"], $day["return"], $day["qty"], $day["bill"], $day["cash"], $day["card"], $day["upi"], $day["pay"]);
    }
    if (count($billGroups) > 0) {
        $sheet[] = array("", "", "", "Total", $billTotals["sale"], $billTotals["return"], $billTotals["qty"], $billTotals["bill"], $billTotals["cash"], $billTotals["card"], $billTotals["upi"], $billTotals["pay"]);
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
        <p class="form-text mb-0 mt-2">Press F2 in Customer Name to pick from the customer list. Customer Name filters sales only.</p>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Sales</h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm">
            <thead>
              <tr>
                <th>Date</th>
                <th class="text-end">Bills</th>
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
              <?php if (count($rows) > 0) { foreach ($rows as $row) {
                $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
              ?>
                <tr>
                  <td><?php echo purchase_h(date("d-m-Y", strtotime($row["bill_date"]))); ?></td>
                  <td class="text-end"><?php echo (int) $row["bills"]; ?></td>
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
                <tr><td colspan="10" class="text-center">No sales for this filter</td></tr>
              <?php } ?>
            </tbody>
            <?php if (count($rows) > 0) { ?>
            <tfoot>
              <tr>
                <th>Total</th>
                <th class="text-end"><?php echo (int) $totals["bills"]; ?></th>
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

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Expenses</h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm">
            <thead>
              <tr>
                <th>Date</th>
                <th class="text-end">Cash</th>
                <th class="text-end">Bank</th>
                <th class="text-end">Total</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($expenseRows) > 0) { foreach ($expenseRows as $row) { ?>
                <tr>
                  <td><?php echo purchase_h(date("d-m-Y", strtotime($row["pay_date"]))); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_cash"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_bank"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["pay_total"])); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="4" class="text-center">No expenses for this filter</td></tr>
              <?php } ?>
            </tbody>
            <?php if (count($expenseRows) > 0) { ?>
            <tfoot>
              <tr>
                <th>Total</th>
                <th class="text-end"><?php echo purchase_h(report_money($expenseTotals["cash"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($expenseTotals["bank"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($expenseTotals["total"])); ?></th>
              </tr>
            </tfoot>
            <?php } ?>
          </table>
        </div>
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
              <?php if (count($billGroups) > 0) { $sno = 1; foreach ($billGroups as $date => $group) { ?>
                <tr>
                  <th colspan="12"><?php echo purchase_h(date("d-m-Y", strtotime($date))); ?></th>
                </tr>
                <?php foreach ($group["rows"] as $row) {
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
                <?php } $day = $group["totals"]; ?>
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
              <?php } } else { ?>
                <tr><td colspan="12" class="text-center">No bills for this filter</td></tr>
              <?php } ?>
            </tbody>
            <?php if (count($billGroups) > 0) { ?>
            <tfoot>
              <tr>
                <th colspan="4">Total</th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["sale"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["return"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_qty($billTotals["qty"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["bill"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["cash"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["card"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["upi"])); ?></th>
                <th class="text-end"><?php echo purchase_h(report_money($billTotals["pay"])); ?></th>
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
