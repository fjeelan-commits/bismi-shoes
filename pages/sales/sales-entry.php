<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");
purchase_require_login();

$error = "";
$success = "";
$salesId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$holdId = isset($_GET["hold"]) ? (int) $_GET["hold"] : 0;
$printId = isset($_GET["print"]) ? (int) $_GET["print"] : 0;
if (isset($_SESSION["sales_success"])) {
    $success = $_SESSION["sales_success"];
    unset($_SESSION["sales_success"]);
}
$today = date("Y-m-d");
$shopState = sales_shop_state($con);

$state = array(
    "sales_id" => 0,
    "hold_id" => 0,
    "customer_id" => "",
    "customer_name" => "",
    "customer_state" => "",
    "salesman_id" => "",
    "salesman_name" => "",
    "bill_no" => sales_preview_bill($con),
    "bill_date" => $today,
    "print_bill" => 1,
    "sale_discount_percent" => "0.00",
    "sale_others" => "0.00",
    "return_discount_percent" => "0.00",
    "return_others" => "0.00",
    "pay_cash" => "",
    "pay_card" => "",
    "pay_upi" => "",
    "sales" => array(),
    "returns" => array(),
    "locked" => false,
);

$cash = $con->query("SELECT cust_id, customer_name, state FROM customer_master WHERE customer_name = 'Cash' LIMIT 1");
if ($cash && ($cashRow = $cash->fetch_assoc())) {
    $state["customer_id"] = (int) $cashRow["cust_id"];
    $state["customer_name"] = $cashRow["customer_name"];
    $state["customer_state"] = $cashRow["state"];
}

$salesman = $con->query("SELECT id, salesman_name FROM salesman_master ORDER BY id ASC LIMIT 1");
if ($salesman && ($salesmanRow = $salesman->fetch_assoc())) {
    $state["salesman_id"] = (int) $salesmanRow["id"];
    $state["salesman_name"] = $salesmanRow["salesman_name"];
}

function sales_posted_lines($con, $rows) {
    $lines = array();
    if (!is_array($rows)) {
        return $lines;
    }
    foreach ($rows as $line) {
        if (is_array($line)) {
            $line["picture"] = !empty($line["item_id"]) ? purchase_item_picture($con, (int) $line["item_id"]) : "";
            $lines[] = $line;
        }
    }
    return $lines;
}

if (isset($_POST["hold"])) {
    $result = sales_hold_save($con, $_POST);
    if ($result["ok"]) {
        $_SESSION["sales_success"] = "Bill held";
        header("Location: " . BASE_URL . "pages/sales/sales-entry.php");
        exit;
    }
    $error = $result["error"];
    $holdId = isset($_POST["hold_id"]) ? (int) $_POST["hold_id"] : 0;
    $state["hold_id"] = $holdId;
    $state["customer_id"] = isset($_POST["customer_id"]) ? (int) $_POST["customer_id"] : "";
    $state["customer_name"] = isset($_POST["customer_name"]) ? trim($_POST["customer_name"]) : "";
    $state["customer_state"] = isset($_POST["customer_state"]) ? trim($_POST["customer_state"]) : "";
    $state["salesman_id"] = isset($_POST["salesman_id"]) ? (int) $_POST["salesman_id"] : "";
    $state["salesman_name"] = isset($_POST["salesman_name"]) ? trim($_POST["salesman_name"]) : "";
    $state["print_bill"] = (isset($_POST["print_bill"]) && (string) $_POST["print_bill"] === "1") ? 1 : 0;
    $state["sale_discount_percent"] = isset($_POST["sale_discount_percent"]) ? trim($_POST["sale_discount_percent"]) : "0.00";
    $state["sale_others"] = isset($_POST["sale_others"]) ? trim($_POST["sale_others"]) : "0.00";
    $state["return_discount_percent"] = isset($_POST["return_discount_percent"]) ? trim($_POST["return_discount_percent"]) : "0.00";
    $state["return_others"] = isset($_POST["return_others"]) ? trim($_POST["return_others"]) : "0.00";
    $state["pay_cash"] = isset($_POST["pay_cash"]) ? trim($_POST["pay_cash"]) : "";
    $state["pay_card"] = isset($_POST["pay_card"]) ? trim($_POST["pay_card"]) : "";
    $state["pay_upi"] = isset($_POST["pay_upi"]) ? trim($_POST["pay_upi"]) : "";
    $state["sales"] = sales_posted_lines($con, isset($_POST["sales"]) ? $_POST["sales"] : array());
    $state["returns"] = sales_posted_lines($con, isset($_POST["returns"]) ? $_POST["returns"] : array());
} elseif (isset($_POST["save"])) {
    $result = sales_save($con, $_POST);
    if ($result["ok"]) {
        $_SESSION["sales_success"] = "Bill saved";
        $target = "sales-entry.php";
        if (!empty($result["print"])) {
            $target .= "?print=" . (int) $result["id"];
        }
        header("Location: " . BASE_URL . "pages/sales/" . $target);
        exit;
    }
    $error = $result["error"];
    $salesId = isset($_POST["sales_id"]) ? (int) $_POST["sales_id"] : 0;
    $holdId = isset($_POST["hold_id"]) ? (int) $_POST["hold_id"] : 0;
    $state["sales_id"] = $salesId;
    $state["hold_id"] = $holdId;
    $state["customer_id"] = isset($_POST["customer_id"]) ? (int) $_POST["customer_id"] : "";
    $state["customer_name"] = isset($_POST["customer_name"]) ? trim($_POST["customer_name"]) : "";
    $state["customer_state"] = isset($_POST["customer_state"]) ? trim($_POST["customer_state"]) : "";
    $state["salesman_id"] = isset($_POST["salesman_id"]) ? (int) $_POST["salesman_id"] : "";
    $state["salesman_name"] = isset($_POST["salesman_name"]) ? trim($_POST["salesman_name"]) : "";
    $state["print_bill"] = (isset($_POST["print_bill"]) && (string) $_POST["print_bill"] === "1") ? 1 : 0;
    $state["sale_discount_percent"] = isset($_POST["sale_discount_percent"]) ? trim($_POST["sale_discount_percent"]) : "0.00";
    $state["sale_others"] = isset($_POST["sale_others"]) ? trim($_POST["sale_others"]) : "0.00";
    $state["return_discount_percent"] = isset($_POST["return_discount_percent"]) ? trim($_POST["return_discount_percent"]) : "0.00";
    $state["return_others"] = isset($_POST["return_others"]) ? trim($_POST["return_others"]) : "0.00";
    $state["pay_cash"] = isset($_POST["pay_cash"]) ? trim($_POST["pay_cash"]) : "";
    $state["pay_card"] = isset($_POST["pay_card"]) ? trim($_POST["pay_card"]) : "";
    $state["pay_upi"] = isset($_POST["pay_upi"]) ? trim($_POST["pay_upi"]) : "";
    $state["sales"] = sales_posted_lines($con, isset($_POST["sales"]) ? $_POST["sales"] : array());
    $state["returns"] = sales_posted_lines($con, isset($_POST["returns"]) ? $_POST["returns"] : array());
    if ($salesId > 0) {
        $existing = sales_fetch($con, $salesId);
        if ($existing) {
            $state["bill_no"] = $existing["bill_no"];
            $state["bill_date"] = $existing["bill_date"];
            $state["locked"] = true;
        }
    }
} elseif ($salesId > 0) {
    $existing = sales_fetch($con, $salesId);
    if (!$existing) {
        $_SESSION["sales_error"] = "Sales bill was not found";
        header("Location: " . BASE_URL . "pages/sales/sales-list.php");
        exit;
    }
    $state["sales_id"] = (int) $existing["id"];
    $state["customer_id"] = (int) $existing["customer_id"];
    $state["customer_name"] = $existing["customer_name"];
    $state["customer_state"] = $existing["customer_state"];
    $state["salesman_id"] = (int) $existing["salesman_id"];
    $state["salesman_name"] = $existing["salesman_name"];
    $state["bill_no"] = $existing["bill_no"];
    $state["bill_date"] = $existing["bill_date"];
    $state["print_bill"] = (int) $existing["print_bill"];
    $state["sale_discount_percent"] = $existing["sale_discount_percent"];
    $state["sale_others"] = $existing["sale_others"];
    $state["return_discount_percent"] = $existing["return_discount_percent"];
    $state["return_others"] = $existing["return_others"];
    $state["pay_cash"] = $existing["payments"]["cash"];
    $state["pay_card"] = $existing["payments"]["card"];
    $state["pay_upi"] = $existing["payments"]["upi"];
    $state["sales"] = $existing["sales"];
    $state["returns"] = $existing["returns"];
    $state["locked"] = true;
} elseif ($holdId > 0) {
    $held = sales_hold_fetch($con, $holdId);
    if (!$held) {
        $_SESSION["sales_error"] = "Held bill was not found";
        header("Location: " . BASE_URL . "pages/sales/sales-entry.php");
        exit;
    }
    $state["hold_id"] = (int) $held["id"];
    $state["customer_id"] = (int) $held["customer_id"];
    $state["customer_name"] = $held["customer_name"];
    $state["customer_state"] = $held["customer_state"];
    $state["salesman_id"] = (int) $held["salesman_id"];
    $state["salesman_name"] = $held["salesman_name"];
    $state["print_bill"] = (int) $held["print_bill"];
    $state["sale_discount_percent"] = $held["sale_discount_percent"];
    $state["sale_others"] = $held["sale_others"];
    $state["return_discount_percent"] = $held["return_discount_percent"];
    $state["return_others"] = $held["return_others"];
    $state["pay_cash"] = $held["pay_cash"];
    $state["pay_card"] = $held["pay_card"];
    $state["pay_upi"] = $held["pay_upi"];
    $state["sales"] = $held["sales"];
    $state["returns"] = $held["returns"];
}

if (isset($_SESSION["sales_error"])) {
    $error = $_SESSION["sales_error"];
    unset($_SESSION["sales_error"]);
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center p-0 mb-0">
    <div>
      <h1><?php echo $state["locked"] ? "Edit Bill" : "Sales Billing"; ?></h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="sales-list.php">Bills</a></li>
          <li class="breadcrumb-item active">Billing</li>
        </ol>
      </nav>
    </div>
    <div class="d-flex align-items-center gap-2">
      <?php if (!$state["locked"]) { ?>
        <button type="submit" name="hold" id="holdBill" class="btn btn-warning" disabled form="salesForm">Hold</button>
        <button type="button" id="retrieveHold" class="btn btn-success">Retrieve Hold</button>
      <?php } ?>
      <a class="btn btn-secondary" href="sales-list.php">Bill list</a>
    </div>
  </div>

  <section class="section">
    <?php if ($success !== "") { ?>
      <div class="alert alert-success bg-success text-light border-0" role="alert"><?php echo sales_h($success); ?></div>
    <?php } ?>
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo sales_h($error); ?></div>
    <?php } ?>

    <form id="salesForm" method="post" action="sales-entry.php<?php echo $state["sales_id"] ? "?id=" . (int) $state["sales_id"] : ""; ?>" autocomplete="off">
      <input type="hidden" name="sales_id" value="<?php echo (int) $state["sales_id"]; ?>">
      <input type="hidden" name="customer_id" id="customer_id" value="<?php echo sales_h($state["customer_id"]); ?>">
      <input type="hidden" name="customer_state" id="customer_state" value="<?php echo sales_h($state["customer_state"]); ?>">
      <input type="hidden" name="salesman_id" id="salesman_id" value="<?php echo sales_h($state["salesman_id"]); ?>">
      <input type="hidden" name="hold_id" id="hold_id" value="<?php echo (int) $state["hold_id"]; ?>">

      <div class="card">
        <div class="card-body">
          <div class="row g-2">
            <div class="col-sm-2">
              <label class="form-label" for="bill_no">Bill No.</label>
              <input type="text" id="bill_no" class="form-control" value="<?php echo sales_h($state["bill_no"]); ?>" readonly>
            </div>
            <div class="col-sm-2">
              <label class="form-label" for="bill_date">Bill Date</label>
              <input type="text" id="bill_date" class="form-control" value="<?php echo sales_h($state["bill_date"]); ?>" readonly>
            </div>
            <div class="col-sm-2">
              <label for="customer_name" class="form-label">Customer</label>
              <input type="text" name="customer_name" id="customer_name" class="form-control" value="<?php echo sales_h($state["customer_name"]); ?>" placeholder="Type and press F2">
              <!-- <div class="form-text">F2 finds a customer. F3 opens the customer form. A blank state, or Tamil Nadu, uses CGST and SGST.</div> -->
            </div>
            <div class="col-sm-2">
              <label for="salesman_name" class="form-label">Salesman</label>
              <input type="text" name="salesman_name" id="salesman_name" class="form-control" value="<?php echo sales_h($state["salesman_name"]); ?>" placeholder="Type and press F2">
              <!-- <div class="form-text">F2 finds a salesman. F3 opens the salesman form.</div> -->
            </div>
            <div class="col-sm-2">
              <input type="hidden" name="print_bill" value="0">
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="print_bill" id="print_bill" value="1" <?php echo $state["print_bill"] ? "checked" : ""; ?>>
                <label class="form-check-label" for="print_bill">Bill Print</label>
              </div>

              
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="sales_return_bill" value="1" id="sales_return_bill">
                <label class="form-check-label" style="color:red">Sales Return</label>
              </div>
            
            </div>
            

            <!-- <div class="col-sm-3">
              <div class="row g-2">
                <div class="col-md-6">
                  <label class="form-label" for="bill_no">Bill No.</label>
                  <input type="text" id="bill_no" class="form-control" value="<?php echo sales_h($state["bill_no"]); ?>" readonly>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="bill_date">Bill Date</label>
                  <input type="text" id="bill_date" class="form-control" value="<?php echo sales_h($state["bill_date"]); ?>" readonly>
                </div>
                <div class="col-md-6">
                  <input type="hidden" name="print_bill" value="0">
                  <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="print_bill" id="print_bill" value="1" <?php echo $state["print_bill"] ? "checked" : ""; ?>>
                    <label class="form-check-label" for="print_bill">Bill Print</label>
                 
                  </div>
                </div>
                <div class="col-md-6">
                  <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="sales_return_bill" value="1" id="sales_return_bill">
                    <label class="form-check-label" style="color:red">Sales Return</label>
                  </div>
                </div>
              </div>
            </div> -->
            
          </div>
        </div>
      </div>

      <div class="card">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Sales</h5>
            <button type="button" class="btn btn-sm btn-light" id="addSaleRow" style="font-size: 10px;font-weight: bold;">Add line</button>
          </div>
          <!-- <p class="form-text">Scan a barcode and press Enter. F2 searches barcode. F3 searches article. Only items with stock on hand are listed. Choosing an item from the popup goes to the next row. Qty stays editable; Enter in quantity still adds the next line.</p> -->
          <div class="table-responsive sales-table-scroll">
            <table class="table table-sm entry-grid table-bordered" id="saleTable">
              <thead>
                <tr>
                  <th style="background:#012970;color:white">S.No</th>
                  <th style="background:#012970;color:white">Picture</th>
                  <th style="background:#012970;color:white">Barcode</th>
                  <th style="background:#012970;color:white">Description</th>
                  <th style="background:#012970;color:white" class="col-hidden">HSN</th>
                  <th style="background:#012970;color:white" class="col-hidden">Tax</th>
                  <th style="background:#012970;color:white">MRP</th>
                  <th style="background:#012970;color:white">Selling</th>
                  <th style="background:#012970;color:white" class="col-hidden">Land</th>
                  <th style="background:#012970;color:white">Qty</th>
                  <th style="background:#012970;color:white">Amount</th>
                  <th style="background:#012970;color:white">Discount</th>
                  <th style="background:#012970;color:white" class="col-hidden">Taxable</th>
                  <th style="background:#012970;color:white" class="col-hidden">CGST</th>
                  <th style="background:#012970;color:white" class="col-hidden">SGST</th>
                  <th style="background:#012970;color:white" class="col-hidden">IGST</th>
                  <th style="background:#012970;color:white" class="col-hidden">Profit</th>
                  <th style="background:#012970;color:white" class="col-hidden">Profit %</th>
                  <th style="background:#012970;color:white" class="col-hidden">ID</th>
                  <th style="background:#012970;color:white"></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="card" id="sales_return_form">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0" style="color:red">Sales Return</h5>
            <button type="button" class="btn btn-sm btn-danger" id="addReturnRow">Add line</button>
          </div>
          <!-- <p class="form-text">The same barcode is listed from item master even when stock is zero. F2 searches barcode. F3 searches article. Choosing an item from the popup goes to the next row. Qty stays editable; Enter in quantity still adds the next line.</p> -->
          <div class="table-responsive">
            <table class="table table-sm entry-grid table-bordered" id="returnTable">
              <thead>
                <tr>
                  <th style="color:red">S.No</th>
                  <th style="color:red">Picture</th>
                  <th style="color:red">Barcode</th>
                  <th style="color:red">Description</th>
                  <th class="col-hidden" style="color:red">HSN</th>
                  <th class="col-hidden" style="color:red">Tax</th>
                  <th style="color:red">MRP</th>
                  <th style="color:red">Selling</th>
                  <th class="col-hidden" style="color:red">Land</th>
                  <th style="color:red">Qty</th>
                  <th style="color:red">Amount</th>
                  <th style="color:red">Discount</th>
                  <th class="col-hidden" style="color:red">Taxable</th>
                  <th class="col-hidden" style="color:red">CGST</th>
                  <th class="col-hidden" style="color:red">SGST</th>
                  <th class="col-hidden" style="color:red">IGST</th>
                  <th class="col-hidden" style="color:red">Profit</th>
                  <th class="col-hidden" style="color:red">Profit %</th>
                  <th class="col-hidden" style="color:red">ID</th>
                  <th></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
        </div>
      </div>

      <div class="row">
        <div class="col-lg-7">
          <div class="card">
            <div class="card-body">
              <h5 class="card-title">Receipt</h5>
              <!-- <p class="form-text">A new bill puts the full amount in UPI. Split across cash, card, and UPI if needed. The three amounts must equal the bill amount.</p> -->
              <div class="row g-2">
                <div class="col-md-4">
                  <label class="form-label" for="pay_cash">Cash</label>
                  <input type="number" min="0" step="1" name="pay_cash" id="pay_cash" class="form-control" value="<?php echo sales_h($state["pay_cash"]); ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="pay_card">Card</label>
                  <input type="number" min="0" step="1" name="pay_card" id="pay_card" class="form-control" value="<?php echo sales_h($state["pay_card"]); ?>">
                </div>
                <div class="col-md-4">
                  <label class="form-label" for="pay_upi">UPI</label>
                  <input type="number" min="0" step="1" name="pay_upi" id="pay_upi" class="form-control" value="<?php echo sales_h($state["pay_upi"]); ?>">
                </div>
              </div>
            </div>
          </div>
          <div id="billNote" class="bill-note bill-note-muted" role="status">
            <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
            <span class="bill-note-text">Add a sales or sales return line.</span>
          </div>
        </div>
        <div class="col-lg-5">
          <div class="card">
            <div class="card-body">
              <h5 class="card-title">Bill</h5>
              <table class="table table-sm table-bordered mb-2">
                <tr>
                  <th>Sale total</th>
                  <td id="saleQtyTotal" class="text-center">0</td>
                  <td id="saleGross" class="text-end">0.00</td>
                </tr>
                <tr>
                  <th>Sale discount %</th>
                  <td colspan="2"><input type="number" min="0" max="99" step="0.01" name="sale_discount_percent" id="sale_discount_percent" class="form-control form-control-sm text-end" value="<?php echo sales_h($state["sale_discount_percent"]); ?>"></td>
                </tr>
                <tr>
                  <th>Sale discount</th>
                  <td colspan="2"><input type="number" min="0" step="1" id="sale_discount_amount" class="form-control form-control-sm text-end" value="0"></td>
                </tr>
                <tr style="display: none;">
                  <th>Sale others</th>
                  <td colspan="2"><input type="number" step="0.01" name="sale_others" id="sale_others" class="form-control form-control-sm text-end" value="<?php echo sales_h($state["sale_others"]); ?>"></td>
                </tr>
                <tr>
                  <th>Sales amount</th>
                  <td colspan="2" id="saleAmount" class="text-end">0</td>
                </tr>
                <tr style="display: none;">
                  <th>Return total</th>
                  <td id="returnQtyTotal" class="text-center">0</td>
                  <td id="returnGross" class="text-end">0</td>
                </tr>
                <tr style="display: none;">
                  <th>Return discount %</th>
                  <td colspan="2"><input type="number" min="0" max="100" step="0.01" name="return_discount_percent" id="return_discount_percent" class="form-control form-control-sm text-end" value="<?php echo sales_h($state["return_discount_percent"]); ?>"></td>
                </tr>
                <tr style="display: none;">
                  <th>Return discount</th>
                  <td colspan="2"><input type="number" min="0" step="1" id="return_discount_amount" class="form-control form-control-sm text-end" value="0"></td>
                </tr>
                <tr style="display: none;">
                  <th>Return others</th>
                  <td colspan="2"><input type="number" step="0.01" name="return_others" id="return_others" class="form-control form-control-sm text-end" value="<?php echo sales_h($state["return_others"]); ?>"></td>
                </tr>
                <tr>
                  <th>Return amount</th>
                  <td colspan="2" id="returnAmount" class="text-end">0</td>
                </tr>
                <tr>
                  <th style="font-size: 15px;font-weight: bold;color:green">Bill amount</th>
                  <td style="font-size:23px;font-weight:bold" id="billQtyTotal" class="text-center fw-bold">0</td>
                  <td style="font-size:23px;font-weight:bold" id="billAmount" class="text-end fw-bold">0</td>
                </tr>
              </table>
              <button type="submit" name="save" id="saveBill" class="btn btn-primary w-100" disabled>Save</button>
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

<div id="holdModal" class="lookup-modal" hidden>
  <div class="lookup-panel">
    <div class="d-flex justify-content-between align-items-center mb-2">
      <h5 class="mb-0">Held bills</h5>
      <button type="button" class="btn-close" id="holdClose" aria-label="Close"></button>
    </div>
    <div id="holdResults" class="lookup-results"></div>
  </div>
</div>

<script>
window.SALES_ENTRY = <?php echo json_encode(array(
    "pictureBase" => BASE_URL . "uploads/items/",
    "lookupUrl" => BASE_URL . "pages/sales/lookup.php",
    "holdUrl" => BASE_URL . "pages/sales/hold.php",
    "entryUrl" => BASE_URL . "pages/sales/sales-entry.php",
    "printUrl" => BASE_URL . "pages/sales/sales-print-direct.php",
    "printId" => $printId,
    "customerForm" => BASE_URL . "pages/masters/customer-master.php?popup=1",
    "salesmanForm" => BASE_URL . "pages/masters/salesman-master.php?popup=1",
    "shopState" => $shopState,
    "state" => $state,
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

var salesReturnForm = document.getElementById("sales_return_form");
var salesReturnBill = document.getElementById("sales_return_bill");
var hasHeldReturns = window.SALES_ENTRY && window.SALES_ENTRY.state && window.SALES_ENTRY.state.returns && window.SALES_ENTRY.state.returns.length > 0;
salesReturnForm.style.display = hasHeldReturns ? "block" : "none";
if (hasHeldReturns) {
  salesReturnBill.checked = true;
}

salesReturnBill.addEventListener("change", function () {
    let value = this.checked ? 1 : 0;
    if(value == 1){
      salesReturnForm.style.display = "block";
    }else{
      salesReturnForm.style.display = "none";
    }
});
</script>
<script src="<?php echo BASE_URL; ?>assets/js/item-picture.js?v=2"></script>
<script src="<?php echo BASE_URL; ?>assets/js/sales-entry.js?v=15"></script>
<style>
  .sales-table-scroll {
    height: 180px;
    max-height: 150px;
    overflow-y: auto;
    overflow-x: auto;
}
#saleTable thead th {
    position: sticky;
    top: 0;
    background: #f8f9fa;
    z-index: 2;
}
</style>
<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
