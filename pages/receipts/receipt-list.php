<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
$error = $schemaError;
$success = "";

if (isset($_POST["delete_id"])) {
    $result = payment_delete_receipt($con, (int) $_POST["delete_id"]);
    if ($result["ok"]) {
        $_SESSION["receipt_success"] = "Receipt deleted";
    } else {
        $_SESSION["receipt_error"] = $result["error"];
    }
    header("Location: " . BASE_URL . "pages/receipts/receipt-list.php");
    exit;
}

if (isset($_SESSION["receipt_success"])) {
    $success = $_SESSION["receipt_success"];
    unset($_SESSION["receipt_success"]);
}
if (isset($_SESSION["receipt_error"])) {
    $error = $_SESSION["receipt_error"];
    unset($_SESSION["receipt_error"]);
}

$from = payment_valid_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = payment_valid_date(isset($_GET["to"]) ? $_GET["to"] : "");

$where = array("1=1");
$types = "";
$params = array();
if ($from !== "") {
    $where[] = "v.receipt_date >= ?";
    $types .= "s";
    $params[] = $from;
}
if ($to !== "") {
    $where[] = "v.receipt_date <= ?";
    $types .= "s";
    $params[] = $to;
}

$sql = "SELECT v.id, v.voucher_no, v.receipt_date, v.amount, v.receive_through, v.bank_id, v.particulars, m.name AS ledger_name, b.name AS bank_name
    FROM receipt_voucher v
    JOIN receipt_master m ON m.id = v.receipt_ledger_id
    LEFT JOIN bank_master b ON b.id = v.bank_id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY v.receipt_date DESC, v.voucher_no DESC";
$stmt = $con->prepare($sql);
purchase_bind($stmt, $types, $params);
$stmt->execute();
$list = $stmt->get_result();
$rows = array();
if ($list) {
    while ($row = $list->fetch_assoc()) {
        $row["mode_label"] = payment_mode_label($row["receive_through"], $row["bank_name"]);
        $rows[] = $row;
    }
}

if (isset($_GET["download"])) {
    $sheet = array(array("Voucher No", "Date", "Ledger", "Amount", "Through", "Particulars"));
    foreach ($rows as $row) {
        $sheet[] = array(
            $row["voucher_no"],
            payment_show_date($row["receipt_date"]),
            $row["ledger_name"],
            (float) $row["amount"],
            $row["mode_label"],
            $row["particulars"],
        );
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("Receipts_" . $stamp . ".xls", array("Receipts" => $sheet));
}

$query = http_build_query(array("from" => $from, "to" => $to, "download" => "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1>Receipts</h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Receipts</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-primary" href="receipt-entry.php">New receipt</a>
  </div>

  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo payment_h($success); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo payment_h($error); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
        <form class="row g-2" method="get" action="receipt-list.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo payment_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo payment_h($to); ?>">
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="receipt-list.php?<?php echo payment_h($query); ?>">Excel</a>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Receipt register</h5>
        <div class="table-responsive">
          <table class="table table-striped table-hover">
            <thead>
              <tr>
                <th>Voucher No.</th>
                <th>Date</th>
                <th>Ledger</th>
                <th class="text-end">Amount</th>
                <th>Through</th>
                <th>Particulars</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($rows) > 0) { foreach ($rows as $row) { ?>
                <tr>
                  <td><?php echo payment_h($row["voucher_no"]); ?></td>
                  <td><?php echo payment_h(payment_show_date($row["receipt_date"])); ?></td>
                  <td><?php echo payment_h($row["ledger_name"]); ?></td>
                  <td class="text-end"><?php echo payment_h($row["amount"]); ?></td>
                  <td><?php echo payment_h($row["mode_label"]); ?></td>
                  <td><?php echo payment_h($row["particulars"]); ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-primary" href="receipt-entry.php?id=<?php echo (int) $row["id"]; ?>">Edit</a>
                    <a class="btn btn-sm btn-secondary" href="receipt-print.php?id=<?php echo (int) $row["id"]; ?>">Reprint</a>
                    <form method="post" action="receipt-list.php" class="d-inline" onsubmit="return confirm('Delete this receipt?');">
                      <input type="hidden" name="delete_id" value="<?php echo (int) $row["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="7" class="text-center">No receipts yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
