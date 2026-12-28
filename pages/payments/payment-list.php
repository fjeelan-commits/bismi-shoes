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
    $result = payment_delete($con, (int) $_POST["delete_id"]);
    if ($result["ok"]) {
        $_SESSION["payment_success"] = "Payment deleted";
    } else {
        $_SESSION["payment_error"] = $result["error"];
    }
    header("Location: " . BASE_URL . "pages/payments/payment-list.php");
    exit;
}

if (isset($_SESSION["payment_success"])) {
    $success = $_SESSION["payment_success"];
    unset($_SESSION["payment_success"]);
}
if (isset($_SESSION["payment_error"])) {
    $error = $_SESSION["payment_error"];
    unset($_SESSION["payment_error"]);
}

$from = payment_valid_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = payment_valid_date(isset($_GET["to"]) ? $_GET["to"] : "");
$partyType = isset($_GET["party_type"]) ? $_GET["party_type"] : "";
if ($partyType !== "supplier" && $partyType !== "expense") {
    $partyType = "";
}

$where = array("1=1");
$types = "";
$params = array();
if ($from !== "") {
    $where[] = "v.pay_date >= ?";
    $types .= "s";
    $params[] = $from;
}
if ($to !== "") {
    $where[] = "v.pay_date <= ?";
    $types .= "s";
    $params[] = $to;
}
if ($partyType !== "") {
    $where[] = "v.party_type = ?";
    $types .= "s";
    $params[] = $partyType;
}

$sql = "SELECT v.id, v.voucher_no, v.pay_date, v.party_type, v.amount, v.pay_through, v.particulars,
        s.supplier_name, e.name AS expense_name
    FROM payment_voucher v
    LEFT JOIN supplier_master s ON s.supp_id = v.supplier_id
    LEFT JOIN expense_master e ON e.id = v.expense_id
    WHERE " . implode(" AND ", $where) . "
    ORDER BY v.pay_date DESC, v.voucher_no DESC";
$stmt = $con->prepare($sql);
purchase_bind($stmt, $types, $params);
$stmt->execute();
$list = $stmt->get_result();
$rows = array();
if ($list) {
    while ($row = $list->fetch_assoc()) {
        $row["party_name"] = $row["party_type"] === "expense" ? (string) $row["expense_name"] : (string) $row["supplier_name"];
        $rows[] = $row;
    }
}

if (isset($_GET["download"])) {
    $sheet = array(array("Voucher No", "Date", "Party Type", "Party", "Amount", "Through", "Particulars"));
    foreach ($rows as $row) {
        $sheet[] = array(
            $row["voucher_no"],
            payment_show_date($row["pay_date"]),
            $row["party_type"] === "expense" ? "Expense" : "Supplier",
            $row["party_name"],
            (float) $row["amount"],
            $row["pay_through"] === "cash" ? "Cash" : "Bank",
            $row["particulars"],
        );
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("Payments_" . $stamp . ".xls", array("Payments" => $sheet));
}

$query = http_build_query(array("from" => $from, "to" => $to, "party_type" => $partyType, "download" => "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1>Payments</h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Payments</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-primary" href="payment-entry.php">New payment</a>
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
        <form class="row g-2" method="get" action="payment-list.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo payment_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo payment_h($to); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="party_type">Party Type</label>
            <select class="form-select" id="party_type" name="party_type">
              <option value="">All</option>
              <option value="supplier" <?php echo $partyType === "supplier" ? "selected" : ""; ?>>Supplier</option>
              <option value="expense" <?php echo $partyType === "expense" ? "selected" : ""; ?>>Expense</option>
            </select>
          </div>
          <div class="col-md-3 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="payment-list.php?<?php echo payment_h($query); ?>">Excel</a>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Payment register</h5>
        <div class="table-responsive">
          <table class="table table-striped table-hover">
            <thead>
              <tr>
                <th>Voucher No.</th>
                <th>Date</th>
                <th>Type</th>
                <th>Party</th>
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
                  <td><?php echo payment_h(payment_show_date($row["pay_date"])); ?></td>
                  <td><?php echo $row["party_type"] === "expense" ? "Expense" : "Supplier"; ?></td>
                  <td><?php echo payment_h($row["party_name"]); ?></td>
                  <td class="text-end"><?php echo payment_h($row["amount"]); ?></td>
                  <td><?php echo $row["pay_through"] === "cash" ? "Cash" : "Bank"; ?></td>
                  <td><?php echo payment_h($row["particulars"]); ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-primary" href="payment-entry.php?id=<?php echo (int) $row["id"]; ?>">Edit</a>
                    <a class="btn btn-sm btn-secondary" href="payment-print.php?id=<?php echo (int) $row["id"]; ?>" target="_blank">Reprint</a>
                    <form method="post" action="payment-list.php" class="d-inline" onsubmit="return confirm('Delete this payment?');">
                      <input type="hidden" name="delete_id" value="<?php echo (int) $row["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="8" class="text-center">No payments yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
