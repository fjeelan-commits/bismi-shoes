<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
$error = $schemaError;
$paymentId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$today = date("Y-m-d");

$state = array(
    "payment_id" => 0,
    "voucher_no" => payment_next_no($con, "payment_voucher", false),
    "party_type" => "supplier",
    "party_id" => "",
    "party_name" => "",
    "balance" => "",
    "amount" => "",
    "pay_date" => $today,
    "pay_through" => "bank",
    "available" => "",
    "particulars" => "",
);

if (isset($_POST["save"])) {
    $paymentId = isset($_POST["payment_id"]) ? (int) $_POST["payment_id"] : 0;
    $result = payment_save($con, $_POST, $paymentId);
    if ($result["ok"]) {
        $_SESSION["payment_success"] = $paymentId > 0 ? "Payment updated" : "Payment saved";
        header("Location: " . BASE_URL . "pages/payments/payment-list.php");
        exit;
    }
    $error = $result["error"];
    $state["payment_id"] = $paymentId;
    $state["party_type"] = isset($_POST["party_type"]) && $_POST["party_type"] === "expense" ? "expense" : "supplier";
    $state["party_id"] = isset($_POST["party_id"]) ? (int) $_POST["party_id"] : "";
    $state["party_name"] = isset($_POST["party_name"]) ? trim($_POST["party_name"]) : "";
    $state["amount"] = isset($_POST["amount"]) ? trim($_POST["amount"]) : "";
    $state["pay_date"] = isset($_POST["pay_date"]) ? trim($_POST["pay_date"]) : $today;
    $state["pay_through"] = isset($_POST["pay_through"]) && $_POST["pay_through"] === "cash" ? "cash" : "bank";
    $state["particulars"] = isset($_POST["particulars"]) ? trim($_POST["particulars"]) : "";
    if ($paymentId > 0) {
        $existing = payment_fetch($con, $paymentId);
        if ($existing) {
            $state["voucher_no"] = $existing["voucher_no"];
        }
    }
} elseif ($paymentId > 0) {
    $existing = payment_fetch($con, $paymentId);
    if (!$existing) {
        $_SESSION["payment_error"] = "Payment was not found";
        header("Location: " . BASE_URL . "pages/payments/payment-list.php");
        exit;
    }
    $state["payment_id"] = (int) $existing["id"];
    $state["voucher_no"] = $existing["voucher_no"];
    $state["party_type"] = $existing["party_type"];
    $state["party_id"] = (int) $existing["party_id"];
    $state["party_name"] = $existing["party_name"];
    $state["amount"] = $existing["amount"];
    $state["pay_date"] = $existing["pay_date"];
    $state["pay_through"] = $existing["pay_through"];
    $state["particulars"] = $existing["particulars"];
}

$books = payment_books($con, (int) $state["payment_id"], 0);
$state["available"] = $state["pay_through"] === "cash" ? $books["cash"] : $books["bank"];
if ((int) $state["party_id"] > 0) {
    if ($state["party_type"] === "expense") {
        $state["balance"] = payment_expense_balance($con, (int) $state["party_id"], $state["pay_date"], (int) $state["payment_id"]);
    } else {
        $state["balance"] = payment_supplier_balance($con, (int) $state["party_id"], (int) $state["payment_id"]);
    }
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1><?php echo $state["payment_id"] ? "Edit Payment" : "Payment Entry"; ?></h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="payment-list.php">Payments</a></li>
          <li class="breadcrumb-item active">Entry</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-outline-secondary" href="payment-list.php">Payment list</a>
  </div>

  <section class="section">
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo payment_h($error); ?></div>
    <?php } ?>

    <form id="paymentForm" method="post" action="payment-entry.php<?php echo $state["payment_id"] ? "?id=" . (int) $state["payment_id"] : ""; ?>" autocomplete="off">
      <input type="hidden" name="payment_id" id="payment_id" value="<?php echo (int) $state["payment_id"]; ?>">
      <input type="hidden" name="party_id" id="party_id" value="<?php echo payment_h($state["party_id"]); ?>">

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Payment voucher</h5>
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label" for="voucher_no">Voucher No.</label>
              <input type="text" id="voucher_no" class="form-control" value="<?php echo payment_h($state["voucher_no"]); ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label d-block">Party Type</label>
              <div class="form-check form-check-inline mt-2">
                <input class="form-check-input" type="radio" name="party_type" id="party_type_supplier" value="supplier" <?php echo $state["party_type"] !== "expense" ? "checked" : ""; ?>>
                <label class="form-check-label" for="party_type_supplier">Supplier</label>
              </div>
              <div class="form-check form-check-inline mt-2">
                <input class="form-check-input" type="radio" name="party_type" id="party_type_expense" value="expense" <?php echo $state["party_type"] === "expense" ? "checked" : ""; ?>>
                <label class="form-check-label" for="party_type_expense">Expense</label>
              </div>
            </div>
            <div class="col-md-6">
              <label for="party_name" class="form-label">Party / Ledger Name</label>
              <input type="text" name="party_name" id="party_name" class="form-control" value="<?php echo payment_h($state["party_name"]); ?>" placeholder="Type and press F2">
              <div class="form-text">F2 - Find party | F3 - Open master</div>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="balance">Balance</label>
              <input type="text" id="balance" class="form-control" value="<?php echo payment_h($state["balance"]); ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="amount">Paid Amount</label>
              <input type="number" name="amount" id="amount" class="form-control" min="0.01" step="0.01" value="<?php echo payment_h($state["amount"]); ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="pay_date">Paid Date</label>
              <input type="date" name="pay_date" id="pay_date" class="form-control" value="<?php echo payment_h($state["pay_date"]); ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label d-block">Paid Through</label>
              <div class="form-check form-check-inline mt-2">
                <input class="form-check-input" type="radio" name="pay_through" id="pay_through_cash" value="cash" <?php echo $state["pay_through"] === "cash" ? "checked" : ""; ?>>
                <label class="form-check-label" for="pay_through_cash">Cash</label>
              </div>
              <div class="form-check form-check-inline mt-2">
                <input class="form-check-input" type="radio" name="pay_through" id="pay_through_bank" value="bank" <?php echo $state["pay_through"] !== "cash" ? "checked" : ""; ?>>
                <label class="form-check-label" for="pay_through_bank">Bank</label>
              </div>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="available">Available Amount</label>
              <input type="text" id="available" class="form-control" value="<?php echo payment_h($state["available"]); ?>" readonly>
            </div>
            <div class="col-md-9">
              <label class="form-label" for="particulars">Particulars</label>
              <input type="text" name="particulars" id="particulars" class="form-control" maxlength="255" value="<?php echo payment_h($state["particulars"]); ?>">
            </div>
            <div class="col-12">
              <button type="submit" name="save" class="btn btn-primary">Save</button>
            </div>
          </div>
        </div>
      </div>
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

<script>
window.PAYMENT_ENTRY = <?php echo json_encode(array(
    "lookupUrl" => BASE_URL . "pages/payments/lookup.php",
    "supplierForm" => BASE_URL . "pages/masters/supplier-master.php?popup=1",
    "expenseForm" => BASE_URL . "pages/masters/expense-master.php?popup=1",
    "state" => $state,
    "books" => $books,
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="<?php echo BASE_URL; ?>assets/js/payment-entry.js"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
