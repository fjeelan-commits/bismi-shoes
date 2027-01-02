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

$expenseWhere = array("l.party_type = 'expense'");
$expenseTypes = "";
$expenseParams = array();
if ($from !== "") {
    $expenseWhere[] = "v.pay_date >= ?";
    $expenseTypes .= "s";
    $expenseParams[] = $from;
}
if ($to !== "") {
    $expenseWhere[] = "v.pay_date <= ?";
    $expenseTypes .= "s";
    $expenseParams[] = $to;
}
$expenseSql = "SELECT v.id, v.voucher_no, v.pay_date, COALESCE(e.name, '') AS expense_name, l.particulars, v.pay_through, l.amount
    FROM payment_voucher_lines l
    JOIN payment_voucher v ON v.id = l.payment_id
    LEFT JOIN expense_master e ON e.id = l.expense_id
    WHERE " . implode(" AND ", $expenseWhere) . "
    ORDER BY v.pay_date DESC, v.voucher_no DESC, l.sno";
$expenseStmt = $con->prepare($expenseSql);
purchase_bind($expenseStmt, $expenseTypes, $expenseParams);
$expenseStmt->execute();
$expenseList = $expenseStmt->get_result();

$expenseGroups = array();
$expenseTotals = array("cash" => 0, "bank" => 0, "total" => 0);
if ($expenseList) {
    while ($row = $expenseList->fetch_assoc()) {
        $date = $row["pay_date"];
        if (!isset($expenseGroups[$date])) {
            $expenseGroups[$date] = array(
                "rows" => array(),
                "totals" => array("cash" => 0, "bank" => 0, "total" => 0),
            );
        }
        $cash = $row["pay_through"] === "cash" ? (float) $row["amount"] : 0;
        $bank = $row["pay_through"] === "bank" ? (float) $row["amount"] : 0;
        $total = (float) $row["amount"];
        $row["pay_cash"] = $cash;
        $row["pay_bank"] = $bank;
        $row["pay_total"] = $total;
        $expenseGroups[$date]["rows"][] = $row;
        $expenseGroups[$date]["totals"]["cash"] += $cash;
        $expenseGroups[$date]["totals"]["bank"] += $bank;
        $expenseGroups[$date]["totals"]["total"] += $total;
        $expenseTotals["cash"] += $cash;
        $expenseTotals["bank"] += $bank;
        $expenseTotals["total"] += $total;
    }
}

$reportDates = array_values(array_unique(array_merge(array_keys($billGroups), array_keys($expenseGroups))));
rsort($reportDates);
$emptyBillTotals = array("sale" => 0, "return" => 0, "qty" => 0, "bill" => 0, "cash" => 0, "card" => 0, "upi" => 0, "pay" => 0);
$emptyExpenseTotals = array("cash" => 0, "bank" => 0, "total" => 0);

if (isset($_GET["download"])) {
    $sheet = array();
    $sno = 1;
    $expenseSno = 1;
    foreach ($reportDates as $date) {
        $billGroup = isset($billGroups[$date]) ? $billGroups[$date] : array("rows" => array(), "totals" => $emptyBillTotals);
        $expenseGroup = isset($expenseGroups[$date]) ? $expenseGroups[$date] : array("rows" => array(), "totals" => $emptyExpenseTotals);
        $sheet[] = array(date("d-m-Y", strtotime($date)));
        $sheet[] = array("S.No.", "Bill No.", "Bill Date", "Customer Name", "Sales Amount", "Sales Return Amount", "Qty", "Bill Amount", "Cash", "Card", "UPI", "Total", "", "S.No.", "Voucher No.", "Date", "Expense Name", "Particulars", "Cash", "Bank", "Total");
        $lineCount = max(count($billGroup["rows"]), count($expenseGroup["rows"]));
        for ($i = 0; $i < $lineCount; $i++) {
            $line = array();
            if (isset($billGroup["rows"][$i])) {
                $row = $billGroup["rows"][$i];
                $payTotal = (float) $row["pay_cash"] + (float) $row["pay_card"] + (float) $row["pay_upi"];
                $line = array(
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
            } else {
                $line = array("", "", "", "", "", "", "", "", "", "", "", "");
            }
            $line[] = "";
            if (isset($expenseGroup["rows"][$i])) {
                $row = $expenseGroup["rows"][$i];
                $line[] = $expenseSno++;
                $line[] = $row["voucher_no"];
                $line[] = $row["pay_date"];
                $line[] = $row["expense_name"];
                $line[] = $row["particulars"];
                $line[] = (float) $row["pay_cash"];
                $line[] = (float) $row["pay_bank"];
                $line[] = (float) $row["pay_total"];
            }
            $sheet[] = $line;
        }
        $dayBill = $billGroup["totals"];
        $dayExpense = $expenseGroup["totals"];
        $sheet[] = array("", "", "", "Day Total", $dayBill["sale"], $dayBill["return"], $dayBill["qty"], $dayBill["bill"], $dayBill["cash"], $dayBill["card"], $dayBill["upi"], $dayBill["pay"], "", "", "", "", "Day Total", $dayExpense["cash"], $dayExpense["bank"], $dayExpense["total"]);
        $sheet[] = array("");
    }
    if (count($reportDates) > 0) {
        $sheet[] = array("", "", "", "Total", $billTotals["sale"], $billTotals["return"], $billTotals["qty"], $billTotals["bill"], $billTotals["cash"], $billTotals["card"], $billTotals["upi"], $billTotals["pay"], "", "", "", "", "Total", $expenseTotals["cash"], $expenseTotals["bank"], $expenseTotals["total"]);
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("DayWiseSalesWithExpense_" . $stamp . ".xls", array("Day Wise Sales With Expense" => $sheet));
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
    <h1>Day Wise Sales With Expense</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Sales</li>
        <li class="breadcrumb-item">Sales Report</li>
        <li class="breadcrumb-item active">Day Wise Sales With Expense</li>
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

    <?php if (count($reportDates) > 0) { $sno = 1; $expenseSno = 1; foreach ($reportDates as $date) {
      $billGroup = isset($billGroups[$date]) ? $billGroups[$date] : array("rows" => array(), "totals" => $emptyBillTotals);
      $expenseGroup = isset($expenseGroups[$date]) ? $expenseGroups[$date] : array("rows" => array(), "totals" => $emptyExpenseTotals);
    ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h(date("d-m-Y", strtotime($date))); ?></h5>
        <div class="row g-3">
          <div class="col-lg-7">
            <h6>Sales</h6>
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
                  <?php if (count($billGroup["rows"]) > 0) { foreach ($billGroup["rows"] as $row) {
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
                    <tr><td colspan="12" class="text-center">No bills for this date</td></tr>
                  <?php } ?>
                </tbody>
                <?php if (count($billGroup["rows"]) > 0) { $day = $billGroup["totals"]; ?>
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
                <?php } ?>
              </table>
            </div>
          </div>
          <div class="col-lg-5">
            <h6>Expenses</h6>
            <div class="table-responsive">
              <table class="table table-striped table-sm">
                <thead>
                  <tr>
                    <th>S.No.</th>
                    <th>Voucher No.</th>
                    <th>Date</th>
                    <th>Expense Name</th>
                    <th>Particulars</th>
                    <th class="text-end">Cash</th>
                    <th class="text-end">Bank</th>
                    <th class="text-end">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (count($expenseGroup["rows"]) > 0) { foreach ($expenseGroup["rows"] as $row) { ?>
                  <tr>
                    <td><?php echo $expenseSno++; ?></td>
                    <td><a href="../payments/payment-entry.php?id=<?php echo (int) $row["id"]; ?>"><?php echo purchase_h($row["voucher_no"]); ?></a></td>
                    <td><?php echo purchase_h(date("d-m-Y", strtotime($row["pay_date"]))); ?></td>
                    <td><?php echo purchase_h($row["expense_name"]); ?></td>
                    <td><?php echo purchase_h($row["particulars"]); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($row["pay_cash"])); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($row["pay_bank"])); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($row["pay_total"])); ?></td>
                  </tr>
                  <?php } } else { ?>
                    <tr><td colspan="8" class="text-center">No expenses for this date</td></tr>
                  <?php } ?>
                </tbody>
                <?php if (count($expenseGroup["rows"]) > 0) { $day = $expenseGroup["totals"]; ?>
                <tfoot>
                  <tr>
                    <th colspan="5">Day Total</th>
                    <th class="text-end"><?php echo purchase_h(report_money($day["cash"])); ?></th>
                    <th class="text-end"><?php echo purchase_h(report_money($day["bank"])); ?></th>
                    <th class="text-end"><?php echo purchase_h(report_money($day["total"])); ?></th>
                  </tr>
                </tfoot>
                <?php } ?>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php } ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Grand Total</h5>
        <div class="row g-3">
          <div class="col-lg-7">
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
          <div class="col-lg-5">
            <div class="table-responsive">
              <table class="table table-sm mb-0">
                <thead>
                  <tr>
                    <th>Expenses</th>
                    <th class="text-end">Cash</th>
                    <th class="text-end">Bank</th>
                    <th class="text-end">Total</th>
                  </tr>
                </thead>
                <tbody>
                  <tr>
                    <th>Total</th>
                    <td class="text-end"><?php echo purchase_h(report_money($expenseTotals["cash"])); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($expenseTotals["bank"])); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($expenseTotals["total"])); ?></td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>
      </div>
    </div>
    <?php } else { ?>
    <div class="card">
      <div class="card-body">
        <p class="mb-0 text-center">No bills or expenses for this filter</p>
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
