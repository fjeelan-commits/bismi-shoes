<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$error = "";
$success = "";

if (isset($_POST["delete_id"])) {
    $result = sales_delete($con, (int) $_POST["delete_id"]);
    if ($result["ok"]) {
        $_SESSION["sales_success"] = "Bill deleted";
    } else {
        $_SESSION["sales_error"] = $result["error"];
    }
    header("Location: " . BASE_URL . "pages/sales/sales-list.php");
    exit;
}

if (isset($_SESSION["sales_success"])) {
    $success = $_SESSION["sales_success"];
    unset($_SESSION["sales_success"]);
}
if (isset($_SESSION["sales_error"])) {
    $error = $_SESSION["sales_error"];
    unset($_SESSION["sales_error"]);
}

$from = isset($_GET["from"]) ? trim($_GET["from"]) : "";
$to = isset($_GET["to"]) ? trim($_GET["to"]) : "";
$customerId = isset($_GET["customer_id"]) ? (int) $_GET["customer_id"] : 0;
if ($from !== "" && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $from)) {
    $from = "";
}
if ($to !== "" && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $to)) {
    $to = "";
}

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
}

$sql = "SELECT h.id, h.bill_no, h.bill_date, h.bill_amount, c.customer_name, sm.salesman_name,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'cash' THEN p.amount ELSE 0 END), 0) AS pay_cash,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'card' THEN p.amount ELSE 0 END), 0) AS pay_card,
    COALESCE(SUM(CASE WHEN p.pay_mode = 'upi' THEN p.amount ELSE 0 END), 0) AS pay_upi
    FROM sales_header h
    JOIN customer_master c ON c.cust_id = h.customer_id
    JOIN salesman_master sm ON sm.id = h.salesman_id
    LEFT JOIN sales_payments p ON p.sales_id = h.id
    WHERE " . implode(" AND ", $where) . "
    GROUP BY h.id, h.bill_no, h.bill_date, h.bill_amount, c.customer_name, sm.salesman_name
    ORDER BY h.bill_date DESC, h.bill_no DESC";
$stmt = $con->prepare($sql);
purchase_bind($stmt, $types, $params);
$stmt->execute();
$list = $stmt->get_result();
if (isset($_GET["download"])) {
    $sheet = array(array("Bill No.", "Date", "Customer", "Salesman", "Cash", "Card", "UPI", "Bill Amount"));
    if ($list) {
        while ($row = $list->fetch_assoc()) {
            $sheet[] = array(
                $row["bill_no"],
                $row["bill_date"],
                $row["customer_name"],
                $row["salesman_name"],
                (float) $row["pay_cash"],
                (float) $row["pay_card"],
                (float) $row["pay_upi"],
                (float) $row["bill_amount"],
            );
        }
    }
    $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
    report_xls("Sales_" . $stamp . ".xls", array("Sales" => $sheet));
}
$excelQuery = http_build_query(array("from" => $from, "to" => $to, "customer_id" => $customerId, "download" => "1"));
$customers = $con->query("SELECT cust_id, customer_name FROM customer_master ORDER BY customer_name");

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1>Sales Bills</h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Sales</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-primary" href="sales-entry.php">New bill</a>
  </div>

  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo sales_h($success); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0 alert-dismissible fade show" role="alert">
        <?php echo sales_h($error); ?>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="alert" aria-label="Close"></button>
      </div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Filters</h5>
        <form class="row g-2" method="get" action="sales-list.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo sales_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo sales_h($to); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="customer_id">Customer</label>
            <select class="form-select" id="customer_id" name="customer_id">
              <option value="0">All customers</option>
              <?php if ($customers) { while ($customer = $customers->fetch_assoc()) { ?>
                <option value="<?php echo (int) $customer["cust_id"]; ?>" <?php echo $customerId === (int) $customer["cust_id"] ? "selected" : ""; ?>><?php echo sales_h($customer["customer_name"]); ?></option>
              <?php } } ?>
            </select>
          </div>
          <div class="col-md-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="sales-list.php?<?php echo sales_h($excelQuery); ?>">Excel</a>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Bill register</h5>
        <div class="table-responsive">
          <table class="table table-striped table-hover">
            <thead>
              <tr>
                <th>Bill No.</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Salesman</th>
                <th class="text-end">Cash</th>
                <th class="text-end">Card</th>
                <th class="text-end">UPI</th>
                <th class="text-end">Bill Amount</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($list && $list->num_rows > 0) { while ($row = $list->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo sales_h($row["bill_no"]); ?></td>
                  <td><?php echo sales_h($row["bill_date"]); ?></td>
                  <td><?php echo sales_h($row["customer_name"]); ?></td>
                  <td><?php echo sales_h($row["salesman_name"]); ?></td>
                  <td class="text-end"><?php echo sales_h(number_format((float) $row["pay_cash"], 2, ".", "")); ?></td>
                  <td class="text-end"><?php echo sales_h(number_format((float) $row["pay_card"], 2, ".", "")); ?></td>
                  <td class="text-end"><?php echo sales_h(number_format((float) $row["pay_upi"], 2, ".", "")); ?></td>
                  <td class="text-end"><?php echo sales_h($row["bill_amount"]); ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-primary" href="sales-entry.php?id=<?php echo (int) $row["id"]; ?>">Edit</a>
                    <a class="btn btn-sm btn-secondary" href="sales-print.php?id=<?php echo (int) $row["id"]; ?>">Reprint</a>
                    <form method="post" action="sales-list.php" class="d-inline" onsubmit="return confirm('Delete this bill and reverse its stock?');">
                      <input type="hidden" name="delete_id" value="<?php echo (int) $row["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="9" class="text-center">No bills yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
