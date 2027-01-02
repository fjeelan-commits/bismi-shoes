<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
purchase_require_login();

$schemaError = payment_ensure_schema($con);
$error = $schemaError;
$receiptId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$today = date("Y-m-d");
$banks = payment_banks($con);
$defaultBankId = payment_default_bank_id($con);
$defaultMode = $defaultBankId > 0 ? "bank:" . $defaultBankId : "cash";

$state = array(
    "receipt_id" => 0,
    "voucher_no" => payment_next_no($con, "receipt_voucher", false),
    "ledger_id" => "",
    "ledger_name" => "",
    "balance" => "",
    "amount" => "",
    "receipt_date" => $today,
    "receive_mode" => $defaultMode,
    "available" => "",
    "particulars" => "",
);

if (isset($_POST["save"])) {
    $receiptId = isset($_POST["receipt_id"]) ? (int) $_POST["receipt_id"] : 0;
    $result = payment_save_receipt($con, $_POST, $receiptId);
    if ($result["ok"]) {
        $_SESSION["receipt_success"] = $receiptId > 0 ? "Receipt updated" : "Receipt saved";
        header("Location: " . BASE_URL . "pages/receipts/receipt-list.php");
        exit;
    }
    $error = $result["error"];
    $state["receipt_id"] = $receiptId;
    $state["ledger_id"] = isset($_POST["ledger_id"]) ? (int) $_POST["ledger_id"] : "";
    $state["ledger_name"] = isset($_POST["ledger_name"]) ? trim($_POST["ledger_name"]) : "";
    $state["amount"] = isset($_POST["amount"]) ? trim($_POST["amount"]) : "";
    $state["receipt_date"] = isset($_POST["receipt_date"]) ? trim($_POST["receipt_date"]) : $today;
    $state["receive_mode"] = isset($_POST["receive_mode"]) ? trim($_POST["receive_mode"]) : $defaultMode;
    $state["particulars"] = isset($_POST["particulars"]) ? trim($_POST["particulars"]) : "";
    if ($receiptId > 0) {
        $existing = payment_fetch_receipt($con, $receiptId);
        if ($existing) {
            $state["voucher_no"] = $existing["voucher_no"];
        }
    }
} elseif ($receiptId > 0) {
    $existing = payment_fetch_receipt($con, $receiptId);
    if (!$existing) {
        $_SESSION["receipt_error"] = "Receipt was not found";
        header("Location: " . BASE_URL . "pages/receipts/receipt-list.php");
        exit;
    }
    $state["receipt_id"] = (int) $existing["id"];
    $state["voucher_no"] = $existing["voucher_no"];
    $state["ledger_id"] = (int) $existing["receipt_ledger_id"];
    $state["ledger_name"] = $existing["ledger_name"];
    $state["amount"] = $existing["amount"];
    $state["receipt_date"] = $existing["receipt_date"];
    $state["receive_mode"] = $existing["receive_mode"];
    $state["particulars"] = $existing["particulars"];
}

$mode = payment_parse_mode($state["receive_mode"]);
$state["available"] = payment_mode_balance($con, $mode["through"] !== "" ? $mode["through"] : "cash", $mode["bank_id"], $state["receipt_date"], 0, (int) $state["receipt_id"]);
if ((int) $state["ledger_id"] > 0) {
    $state["balance"] = payment_receipt_balance($con, (int) $state["ledger_id"], $state["receipt_date"], (int) $state["receipt_id"]);
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1><?php echo $state["receipt_id"] ? "Edit Receipt" : "Receipt Entry"; ?></h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="receipt-list.php">Receipts</a></li>
          <li class="breadcrumb-item active">Entry</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-outline-secondary" href="receipt-list.php">Receipt list</a>
  </div>

  <section class="section">
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo payment_h($error); ?></div>
    <?php } ?>

    <form id="receiptForm" method="post" action="receipt-entry.php<?php echo $state["receipt_id"] ? "?id=" . (int) $state["receipt_id"] : ""; ?>" autocomplete="off">
      <input type="hidden" name="receipt_id" id="receipt_id" value="<?php echo (int) $state["receipt_id"]; ?>">
      <input type="hidden" name="ledger_id" id="ledger_id" value="<?php echo payment_h($state["ledger_id"]); ?>">

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Receipt voucher</h5>
          <div class="row g-3">
            <div class="col-md-3">
              <label class="form-label" for="voucher_no">Voucher No.</label>
              <input type="text" id="voucher_no" class="form-control" value="<?php echo payment_h($state["voucher_no"]); ?>" readonly>
            </div>
            <div class="col-md-6">
              <label for="ledger_name" class="form-label">Ledger Name</label>
              <input type="text" name="ledger_name" id="ledger_name" class="form-control" value="<?php echo payment_h($state["ledger_name"]); ?>" placeholder="Type and press F2">
              <div class="form-text">F2 - Find ledger | F3 - Open master</div>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="balance">Balance</label>
              <input type="text" id="balance" class="form-control" value="<?php echo payment_h($state["balance"]); ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="amount">Received Amount</label>
              <input type="number" name="amount" id="amount" class="form-control" min="0.01" step="0.01" value="<?php echo payment_h($state["amount"]); ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="receipt_date">Received Date</label>
              <input type="date" name="receipt_date" id="receipt_date" class="form-control" value="<?php echo payment_h($state["receipt_date"]); ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="receive_mode">Received Through</label>
              <select name="receive_mode" id="receive_mode" class="form-select" required>
                <option value="cash" <?php echo $state["receive_mode"] === "cash" ? "selected" : ""; ?>>Cash</option>
                <?php foreach ($banks as $bank) { $modeValue = "bank:" . (int) $bank["id"]; ?>
                  <option value="<?php echo payment_h($modeValue); ?>" <?php echo $state["receive_mode"] === $modeValue ? "selected" : ""; ?>><?php echo payment_h($bank["name"]); ?></option>
                <?php } ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="available">Available Amount</label>
              <input type="text" id="available" class="form-control" value="<?php echo payment_h($state["available"]); ?>" readonly>
            </div>
            <div class="col-md-12">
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
window.RECEIPT_ENTRY = <?php echo json_encode(array(
    "lookupUrl" => BASE_URL . "pages/receipts/lookup.php",
    "receiptForm" => BASE_URL . "pages/masters/receipt-master.php?popup=1",
    "state" => $state,
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="<?php echo BASE_URL; ?>assets/js/receipt-entry.js?v=2"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
