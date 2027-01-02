<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/daily_sales_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
if ($schemaError === "") {
    $schemaError = daily_sales_ensure_schema($con);
}

$error = $schemaError;
$success = "";
if (isset($_SESSION["daily_sales_success"])) {
    $success = $_SESSION["daily_sales_success"];
    unset($_SESSION["daily_sales_success"]);
}
if (isset($_SESSION["daily_sales_error"])) {
    $error = $_SESSION["daily_sales_error"];
    unset($_SESSION["daily_sales_error"]);
}

$date = report_date(isset($_GET["date"]) ? $_GET["date"] : "");
if ($date === "" && isset($_POST["date"])) {
    $date = report_date($_POST["date"]);
}
if ($date === "") {
    $date = date("Y-m-d");
}
$showPay = isset($_GET["pay"]) && $_GET["pay"] === "1";

if ($schemaError === "" && isset($_POST["save_close"])) {
    $canSeed = daily_sales_can_seed_opening($con, $date);
    $openingInput = $canSeed && isset($_POST["opening_cash"]) ? trim((string) $_POST["opening_cash"]) : "";
    $countedInput = isset($_POST["counted_cash"]) ? trim((string) $_POST["counted_cash"]) : "";
    $result = daily_sales_save_close($con, $date, $countedInput, $openingInput, $canSeed);
    if ($result["ok"]) {
        $_SESSION["daily_sales_success"] = "Cash close saved";
    } else {
        $_SESSION["daily_sales_error"] = $result["error"];
    }
    header("Location: daily-sales.php?date=" . urlencode($date) . ($showPay ? "&pay=1" : ""));
    exit;
}

$bills = $schemaError === "" ? daily_sales_bills($con, $date) : array();
$day = $schemaError === "" ? daily_sales_day_cash($con, $date) : array("cash" => 0, "card" => 0, "upi" => 0, "total" => 0, "receipts" => 0, "payments" => 0);
$cashPays = $schemaError === "" ? daily_sales_cash_payments($con, $date) : array();
$canSeed = $schemaError === "" ? daily_sales_can_seed_opening($con, $date) : false;
$closeRow = $schemaError === "" ? daily_sales_close_row($con, $date) : null;
$opening = $schemaError === "" ? daily_sales_opening($con, $date) : 0.0;
$closing = daily_sales_closing($opening, $day);
$counted = ($closeRow && $closeRow["counted_cash"] !== null) ? daily_sales_money($closeRow["counted_cash"]) : null;
$diff = daily_sales_shortage_excess($closing, $counted);
$billTotal = 0.0;
foreach ($bills as $bill) {
    $billTotal += (float) $bill["bill_amount"];
}
$billTotal = daily_sales_money($billTotal);

$openingSeedValue = "";
if ($canSeed && $closeRow && $closeRow["opening_cash"] !== null) {
    $openingSeedValue = report_money($closeRow["opening_cash"]);
}

if (isset($_GET["download"]) && $schemaError === "") {
    $summary = array(
        array("Cash Sales", (float) $day["cash"], "Opp. Cash", (float) $opening),
        array("Card Sales", (float) $day["card"], "Cash Pay", (float) $day["payments"]),
        array("UPI Sales", (float) $day["upi"], (float) $day["receipts"] > 0 ? "Cash Receipt" : "Closing Cash", (float) $day["receipts"] > 0 ? (float) $day["receipts"] : (float) $closing),
        array("Total Sales", (float) $day["total"], (float) $day["receipts"] > 0 ? "Closing Cash" : "", (float) $day["receipts"] > 0 ? (float) $closing : ""),
        array("Shortage", $diff["shortage"] === null ? "" : (float) $diff["shortage"], "Excess", $diff["excess"] === null ? "" : (float) $diff["excess"]),
    );
    $sheet = array();
    $sheet[] = array("Date", date("d-m-Y", strtotime($date)));
    $sheet[] = array("");
    $sheet[] = array("S.No.", "Bill No.", "Bill Date", "Bill Amount", "", $summary[0][0], $summary[0][1], "", $summary[0][2], $summary[0][3]);
    $lineCount = max(count($bills), count($summary) - 1);
    $sno = 1;
    for ($i = 0; $i < $lineCount; $i++) {
        $line = array("", "", "", "", "");
        if (isset($bills[$i])) {
            $line = array(
                $sno++,
                $bills[$i]["bill_no"],
                date("d-m-Y", strtotime($bills[$i]["bill_date"])),
                (float) $bills[$i]["bill_amount"],
                "",
            );
        }
        if (isset($summary[$i + 1])) {
            $line[] = $summary[$i + 1][0];
            $line[] = $summary[$i + 1][1];
            $line[] = "";
            $line[] = $summary[$i + 1][2];
            $line[] = $summary[$i + 1][3];
        }
        $sheet[] = $line;
    }
    $sheet[] = array("", "Total", "", (float) $billTotal);
    if ($counted !== null) {
        $sheet[] = array("");
        $sheet[] = array("Counted Cash", (float) $counted);
    }
    if (count($cashPays) > 0) {
        $sheet[] = array("");
        $sheet[] = array("Cash Pay");
        $sheet[] = array("Voucher No.", "Party Type", "Party", "Particulars", "Amount");
        foreach ($cashPays as $row) {
            $sheet[] = array(
                $row["voucher_no"],
                $row["party_type"] === "expense" ? "Expense" : "Supplier",
                $row["party_name"],
                $row["particulars"],
                (float) $row["amount"],
            );
        }
        $sheet[] = array("", "", "", "Total", (float) $day["payments"]);
    }
    report_xls("DailySales_" . $date . ".xls", array("Daily Sales" => $sheet));
}

$excelQuery = http_build_query(array("date" => $date, "download" => "1"));
$payQuery = http_build_query(array("date" => $date, "pay" => $showPay ? "0" : "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>Daily Sales</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Sales</li>
        <li class="breadcrumb-item">Sales Report</li>
        <li class="breadcrumb-item active">Daily Sales</li>
      </ol>
    </nav>
  </div>

  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo purchase_h($success); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo purchase_h($error); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
        <form class="row g-2" method="get" action="daily-sales.php">
          <div class="col-md-3">
            <label class="form-label" for="date">Date</label>
            <input type="date" class="form-control" id="date" name="date" value="<?php echo purchase_h($date); ?>">
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="daily-sales.php?<?php echo purchase_h($excelQuery); ?>">Export</a>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h(date("d-m-Y", strtotime($date))); ?></h5>
        <div class="row g-3">
          <div class="col-lg-7">
            <div class="table-responsive">
              <table class="table table-striped table-sm">
                <thead>
                  <tr>
                    <th>S.No.</th>
                    <th>Bill No.</th>
                    <th>Bill Date</th>
                    <th class="text-end">Bill Amount</th>
                  </tr>
                </thead>
                <tbody>
                  <?php if (count($bills) > 0) { $sno = 1; foreach ($bills as $bill) { ?>
                  <tr>
                    <td><?php echo $sno++; ?></td>
                    <td><a href="sales-entry.php?id=<?php echo (int) $bill["id"]; ?>"><?php echo purchase_h($bill["bill_no"]); ?></a></td>
                    <td><?php echo purchase_h(date("d-m-Y", strtotime($bill["bill_date"]))); ?></td>
                    <td class="text-end"><?php echo purchase_h(report_money($bill["bill_amount"])); ?></td>
                  </tr>
                  <?php } } else { ?>
                    <tr><td colspan="4" class="text-center">No bills for this date</td></tr>
                  <?php } ?>
                </tbody>
                <tfoot>
                  <tr>
                    <th colspan="3">Total</th>
                    <th class="text-end"><?php echo purchase_h(report_money($billTotal)); ?></th>
                  </tr>
                </tfoot>
              </table>
            </div>
          </div>
          <div class="col-lg-5">
            <div class="table-responsive">
              <table class="table table-sm">
                <tbody>
                  <tr>
                    <th>Cash Sales</th>
                    <td class="text-end"><?php echo purchase_h(report_money($day["cash"])); ?></td>
                    <th>Opp. Cash</th>
                    <td class="text-end"><?php echo purchase_h(report_money($opening)); ?></td>
                  </tr>
                  <tr>
                    <th>Card Sales</th>
                    <td class="text-end"><?php echo purchase_h(report_money($day["card"])); ?></td>
                    <th>
                      <a href="daily-sales.php?<?php echo purchase_h($payQuery); ?>">Cash Pay</a>
                    </th>
                    <td class="text-end">
                      <a href="daily-sales.php?<?php echo purchase_h($payQuery); ?>"><?php echo purchase_h(report_money($day["payments"])); ?></a>
                    </td>
                  </tr>
                  <tr>
                    <th>UPI Sales</th>
                    <td class="text-end"><?php echo purchase_h(report_money($day["upi"])); ?></td>
                    <?php if ((float) $day["receipts"] > 0) { ?>
                    <th>Cash Receipt</th>
                    <td class="text-end"><?php echo purchase_h(report_money($day["receipts"])); ?></td>
                    <?php } else { ?>
                    <th>Closing Cash</th>
                    <td class="text-end"><?php echo purchase_h(report_money($closing)); ?></td>
                    <?php } ?>
                  </tr>
                  <tr>
                    <th>Total Sales</th>
                    <td class="text-end"><?php echo purchase_h(report_money($day["total"])); ?></td>
                    <?php if ((float) $day["receipts"] > 0) { ?>
                    <th>Closing Cash</th>
                    <td class="text-end"><?php echo purchase_h(report_money($closing)); ?></td>
                    <?php } else { ?>
                    <th></th>
                    <td></td>
                    <?php } ?>
                  </tr>
                  <tr>
                    <th>Shortage</th>
                    <td class="text-end"><?php echo purchase_h(daily_sales_amount_label($diff["shortage"])); ?></td>
                    <th>Excess</th>
                    <td class="text-end"><?php echo purchase_h(daily_sales_amount_label($diff["excess"])); ?></td>
                  </tr>
                </tbody>
              </table>
            </div>

            <form method="post" action="daily-sales.php?date=<?php echo purchase_h(urlencode($date)); ?><?php echo $showPay ? "&amp;pay=1" : ""; ?>" class="row g-2 mt-2">
              <input type="hidden" name="date" value="<?php echo purchase_h($date); ?>">
              <?php if ($canSeed) { ?>
              <div class="col-md-6">
                <label class="form-label" for="opening_cash">Opening Cash</label>
                <input type="number" step="0.01" min="0" class="form-control" id="opening_cash" name="opening_cash" value="<?php echo purchase_h($openingSeedValue); ?>" placeholder="Till cash before sales">
              </div>
              <?php } ?>
              <div class="col-md-6">
                <label class="form-label" for="counted_cash">Counted Cash</label>
                <input type="number" step="0.01" min="0" class="form-control" id="counted_cash" name="counted_cash" value="<?php echo $counted === null ? "" : purchase_h(report_money($counted)); ?>" required>
              </div>
              <div class="col-12">
                <button class="btn btn-primary" type="submit" name="save_close" value="1">Save Cash Close</button>
              </div>
            </form>
            <p class="form-text mb-0 mt-2">Click Cash Pay to show cash payments for this date. Counted cash is compared with Closing Cash to find Shortage or Excess.</p>
          </div>
        </div>
      </div>
    </div>

    <?php if ($showPay) { ?>
    <div class="card" id="cash-pay-list">
      <div class="card-body">
        <h5 class="card-title">Cash Pay on <?php echo purchase_h(date("d-m-Y", strtotime($date))); ?></h5>
        <div class="table-responsive">
          <table class="table table-striped table-sm">
            <thead>
              <tr>
                <th>S.No.</th>
                <th>Voucher No.</th>
                <th>Party Type</th>
                <th>Party</th>
                <th>Particulars</th>
                <th class="text-end">Amount</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($cashPays) > 0) { $paySno = 1; foreach ($cashPays as $row) { ?>
              <tr>
                <td><?php echo $paySno++; ?></td>
                <td><a href="../payments/payment-entry.php?id=<?php echo (int) $row["id"]; ?>"><?php echo purchase_h($row["voucher_no"]); ?></a></td>
                <td><?php echo $row["party_type"] === "expense" ? "Expense" : "Supplier"; ?></td>
                <td><?php echo purchase_h($row["party_name"]); ?></td>
                <td><?php echo purchase_h($row["particulars"]); ?></td>
                <td class="text-end"><?php echo purchase_h(report_money($row["amount"])); ?></td>
              </tr>
              <?php } } else { ?>
                <tr><td colspan="6" class="text-center">No cash payments for this date</td></tr>
              <?php } ?>
            </tbody>
            <?php if (count($cashPays) > 0) { ?>
            <tfoot>
              <tr>
                <th colspan="5">Total</th>
                <th class="text-end"><?php echo purchase_h(report_money($day["payments"])); ?></th>
              </tr>
            </tfoot>
            <?php } ?>
          </table>
        </div>
      </div>
    </div>
    <?php } ?>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
