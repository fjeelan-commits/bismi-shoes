<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_return_lib.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$schemaError = purchase_return_ensure_schema($con);
$error = $schemaError;
$success = "";

if (isset($_POST["delete_id"]) && $schemaError === "") {
    $result = purchase_return_delete($con, (int) $_POST["delete_id"]);
    if ($result["ok"]) {
        $_SESSION["purchase_return_success"] = "Purchase return deleted";
    } else {
        $_SESSION["purchase_return_error"] = $result["error"];
    }
    header("Location: " . BASE_URL . "pages/purchase/purchase-return-list.php");
    exit;
}

if (isset($_SESSION["purchase_return_success"])) {
    $success = $_SESSION["purchase_return_success"];
    unset($_SESSION["purchase_return_success"]);
}
if (isset($_SESSION["purchase_return_error"])) {
    $error = $_SESSION["purchase_return_error"];
    unset($_SESSION["purchase_return_error"]);
}

$from = isset($_GET["from"]) ? trim($_GET["from"]) : "";
$to = isset($_GET["to"]) ? trim($_GET["to"]) : "";
$supplierId = isset($_GET["supplier_id"]) ? (int) $_GET["supplier_id"] : 0;
if ($from !== "" && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $from)) {
    $from = "";
}
if ($to !== "" && !preg_match("/^\d{4}-\d{2}-\d{2}$/", $to)) {
    $to = "";
}

$list = null;
$suppliers = $con->query("SELECT supp_id, supplier_name FROM supplier_master ORDER BY supplier_name");
if ($schemaError === "") {
    $where = array("1=1");
    $types = "";
    $params = array();
    if ($from !== "") {
        $where[] = "h.return_date >= ?";
        $types .= "s";
        $params[] = $from;
    }
    if ($to !== "") {
        $where[] = "h.return_date <= ?";
        $types .= "s";
        $params[] = $to;
    }
    if ($supplierId > 0) {
        $where[] = "h.supplier_id = ?";
        $types .= "i";
        $params[] = $supplierId;
    }

    $sql = "SELECT h.id, h.return_no, h.return_date, h.debit_note_no, h.debit_note_date, h.net_amount, s.supplier_name
        FROM purchase_return_header h
        JOIN supplier_master s ON s.supp_id = h.supplier_id
        WHERE " . implode(" AND ", $where) . "
        ORDER BY h.return_date DESC, h.return_no DESC";
    $stmt = $con->prepare($sql);
    purchase_bind($stmt, $types, $params);
    $stmt->execute();
    $list = $stmt->get_result();
    if (isset($_GET["download"])) {
        $sheet = array(array("Return No.", "Return Date", "Supplier", "Debit Note No.", "Debit Note Date", "Net Amount"));
        if ($list) {
            while ($row = $list->fetch_assoc()) {
                $sheet[] = array(
                    $row["return_no"],
                    $row["return_date"],
                    $row["supplier_name"],
                    (string) $row["debit_note_no"],
                    (string) $row["debit_note_date"],
                    (float) $row["net_amount"],
                );
            }
        }
        $stamp = ($from !== "" ? $from : "start") . "_to_" . ($to !== "" ? $to : "end");
        report_xls("PurchaseReturns_" . $stamp . ".xls", array("Purchase Returns" => $sheet));
    }
}
$excelQuery = http_build_query(array("from" => $from, "to" => $to, "supplier_id" => $supplierId, "download" => "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1>Purchase Returns</h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item active">Purchase Returns</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-primary" href="purchase-return-entry.php">New return</a>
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
        <form class="row g-2" method="get" action="purchase-return-list.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo purchase_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo purchase_h($to); ?>">
          </div>
          <div class="col-md-4">
            <label class="form-label" for="supplier_id">Supplier</label>
            <select class="form-select" id="supplier_id" name="supplier_id">
              <option value="0">All suppliers</option>
              <?php if ($suppliers) { while ($supplier = $suppliers->fetch_assoc()) { ?>
                <option value="<?php echo (int) $supplier["supp_id"]; ?>" <?php echo $supplierId === (int) $supplier["supp_id"] ? "selected" : ""; ?>><?php echo purchase_h($supplier["supplier_name"]); ?></option>
              <?php } } ?>
            </select>
          </div>
          <div class="col-md-2 d-flex align-items-end gap-2">
            <button class="btn btn-primary" type="submit">Show</button>
            <a class="btn btn-outline-primary" href="purchase-return-list.php?<?php echo purchase_h($excelQuery); ?>">Excel</a>
          </div>
        </form>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Return register</h5>
        <div class="table-responsive">
          <table class="table table-striped table-hover">
            <thead>
              <tr>
                <th>Return No.</th>
                <th>Return Date</th>
                <th>Supplier</th>
                <th>Debit Note No.</th>
                <th>Debit Note Date</th>
                <th class="text-end">Net Amount</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($list && $list->num_rows > 0) { while ($row = $list->fetch_assoc()) { ?>
                <tr>
                  <td><?php echo purchase_h($row["return_no"]); ?></td>
                  <td><?php echo purchase_h($row["return_date"]); ?></td>
                  <td><?php echo purchase_h($row["supplier_name"]); ?></td>
                  <td><?php echo purchase_h($row["debit_note_no"]); ?></td>
                  <td><?php echo purchase_h($row["debit_note_date"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($row["net_amount"]); ?></td>
                  <td class="text-nowrap">
                    <a class="btn btn-sm btn-primary" href="purchase-return-entry.php?id=<?php echo (int) $row["id"]; ?>">Edit</a>
                    <a class="btn btn-sm btn-secondary" href="purchase-return-print.php?id=<?php echo (int) $row["id"]; ?>" target="_blank">Reprint</a>
                    <form method="post" action="purchase-return-list.php" class="d-inline" onsubmit="return confirm('Delete this return and restore its stock?');">
                      <input type="hidden" name="delete_id" value="<?php echo (int) $row["id"]; ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                    </form>
                  </td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="7" class="text-center">No purchase returns yet</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
