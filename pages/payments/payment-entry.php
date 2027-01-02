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
$banks = payment_banks($con);

function payment_blank_lines($count) {
    $lines = array();
    for ($i = 0; $i < $count; $i++) {
        $lines[] = array(
            "party_type" => "",
            "party_id" => "",
            "party_name" => "",
            "amount" => "",
            "particulars" => "",
        );
    }
    return $lines;
}

function payment_posted_lines() {
    $lines = array();
    if (!isset($_POST["lines_json"])) {
        return $lines;
    }
    $decoded = json_decode((string) $_POST["lines_json"], true);
    if (!is_array($decoded)) {
        return $lines;
    }
    foreach ($decoded as $line) {
        if (!is_array($line)) {
            continue;
        }
        $lines[] = array(
            "party_type" => isset($line["party_type"]) ? (string) $line["party_type"] : "",
            "party_id" => isset($line["party_id"]) ? (string) $line["party_id"] : "",
            "party_name" => isset($line["party_name"]) ? trim((string) $line["party_name"]) : "",
            "amount" => isset($line["amount"]) ? trim((string) $line["amount"]) : "",
            "particulars" => isset($line["particulars"]) ? trim((string) $line["particulars"]) : "",
        );
    }
    return $lines;
}

$state = array(
    "payment_id" => 0,
    "voucher_no" => payment_next_no($con, "payment_voucher", false, $today),
    "pay_date" => $today,
    "pay_mode" => "cash",
    "balance" => "",
    "lines" => payment_blank_lines(8),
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
    $state["pay_date"] = isset($_POST["pay_date"]) ? trim($_POST["pay_date"]) : $today;
    $state["pay_mode"] = isset($_POST["pay_mode"]) ? trim($_POST["pay_mode"]) : "cash";
    $posted = payment_posted_lines();
    $state["lines"] = count($posted) > 0 ? $posted : payment_blank_lines(8);
    while (count($state["lines"]) < 8) {
        $state["lines"][] = array("party_type" => "", "party_id" => "", "party_name" => "", "amount" => "", "particulars" => "");
    }
    if ($paymentId > 0) {
        $existing = payment_fetch($con, $paymentId);
        if ($existing) {
            $state["voucher_no"] = $existing["voucher_no"];
        }
    } else {
        $state["voucher_no"] = payment_next_no($con, "payment_voucher", false, $state["pay_date"]);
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
    $state["pay_date"] = $existing["pay_date"];
    $state["pay_mode"] = $existing["pay_mode"];
    $state["lines"] = array();
    foreach ($existing["lines"] as $line) {
        $state["lines"][] = array(
            "party_type" => $line["party_type"],
            "party_id" => (string) $line["party_id"],
            "party_name" => $line["party_name"],
            "amount" => $line["amount"],
            "particulars" => $line["particulars"],
        );
    }
    while (count($state["lines"]) < 8) {
        $state["lines"][] = array("party_type" => "", "party_id" => "", "party_name" => "", "amount" => "", "particulars" => "");
    }
}

$mode = payment_parse_mode($state["pay_mode"]);
$state["balance"] = payment_mode_balance($con, $mode["through"] !== "" ? $mode["through"] : "cash", $mode["bank_id"], $state["pay_date"], (int) $state["payment_id"], 0);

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
      <input type="hidden" name="lines_json" id="lines_json" value="">

      <div class="card">
        <div class="card-body">
          <h5 class="card-title">Payment voucher</h5>
          <div class="row g-3 mb-3">
            <div class="col-md-3">
              <label class="form-label" for="voucher_no">Voucher No.</label>
              <input type="text" id="voucher_no" class="form-control" value="<?php echo payment_h($state["voucher_no"]); ?>" readonly>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="pay_date">Voucher Date</label>
              <input type="date" name="pay_date" id="pay_date" class="form-control" value="<?php echo payment_h($state["pay_date"]); ?>" required>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="pay_mode">Payment Mode</label>
              <select name="pay_mode" id="pay_mode" class="form-select" required>
                <option value="cash" <?php echo $state["pay_mode"] === "cash" ? "selected" : ""; ?>>Cash</option>
                <?php foreach ($banks as $bank) { $modeValue = "bank:" . (int) $bank["id"]; ?>
                  <option value="<?php echo payment_h($modeValue); ?>" <?php echo $state["pay_mode"] === $modeValue ? "selected" : ""; ?>><?php echo payment_h($bank["name"]); ?></option>
                <?php } ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label" for="balance">Balance</label>
              <input type="text" id="balance" class="form-control" value="<?php echo payment_h($state["balance"]); ?>" readonly>
            </div>
          </div>

          <div class="table-responsive">
            <table class="table table-bordered align-middle" id="paymentGrid">
              <thead>
                <tr>
                  <th style="width:70px;">Sno.</th>
                  <th>Paid To</th>
                  <th style="width:160px;">Paid Amount</th>
                  <th>Particulars</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($state["lines"] as $index => $line) { ?>
                <tr class="pay-line">
                  <td class="sno text-center"><?php echo $index + 1; ?></td>
                  <td class="paid-to-cell">
                    <input type="hidden" class="party-type" value="<?php echo payment_h($line["party_type"]); ?>">
                    <input type="hidden" class="party-id" value="<?php echo payment_h($line["party_id"]); ?>">
                    <input type="text" class="form-control party-name" value="<?php echo payment_h($line["party_name"]); ?>" placeholder="Type supplier or expense">
                    <div class="paid-to-suggest" hidden></div>
                  </td>
                  <td>
                    <input type="number" class="form-control line-amount" min="0" step="0.01" value="<?php echo payment_h($line["amount"]); ?>">
                  </td>
                  <td>
                    <input type="text" class="form-control line-particulars" maxlength="255" value="<?php echo payment_h($line["particulars"]); ?>">
                  </td>
                </tr>
                <?php } ?>
              </tbody>
              <tfoot>
                <tr>
                  <th></th>
                  <th class="text-end">Total</th>
                  <th class="text-end" id="gridTotal">0.00</th>
                  <th></th>
                </tr>
              </tfoot>
            </table>
          </div>
          <div class="d-flex justify-content-between align-items-center">
            <button type="button" class="btn btn-outline-primary" id="addLine">Add row</button>
            <button type="submit" name="save" class="btn btn-primary px-4">SAVE</button>
          </div>
          <div class="form-text mt-2">Type to find supplier or expense. F2 - Find paid to | F3 - Open master</div>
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

<style>
.paid-to-cell { position: relative; }
.paid-to-suggest {
  position: absolute;
  left: 8px;
  right: 8px;
  z-index: 20;
  background: #fff;
  border: 1px solid #c9d7f2;
  border-radius: 6px;
  max-height: 180px;
  overflow: auto;
  box-shadow: 0 8px 18px rgba(1, 41, 112, 0.12);
}
.paid-to-suggest button {
  display: block;
  width: 100%;
  text-align: left;
  border: 0;
  background: #fff;
  padding: 6px 10px;
}
.paid-to-suggest button:hover,
.paid-to-suggest button.active { background: #e7f1ff; }
</style>

<script>
window.PAYMENT_ENTRY = <?php echo json_encode(array(
    "lookupUrl" => BASE_URL . "pages/payments/lookup.php",
    "supplierForm" => BASE_URL . "pages/masters/supplier-master.php?popup=1",
    "expenseForm" => BASE_URL . "pages/masters/expense-master.php?popup=1",
    "bankForm" => BASE_URL . "pages/masters/bank-master.php?popup=1",
    "state" => $state,
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="<?php echo BASE_URL; ?>assets/js/payment-entry.js?v=3"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
