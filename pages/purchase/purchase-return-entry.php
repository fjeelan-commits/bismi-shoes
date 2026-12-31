<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_return_lib.php");
purchase_require_login();

$schemaError = purchase_return_ensure_schema($con);
$error = $schemaError;
$returnId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$today = date("Y-m-d");

$state = array(
    "return_id" => 0,
    "supplier_id" => "",
    "supplier_name" => "",
    "return_no" => $schemaError === "" ? purchase_return_preview_no($con) : "",
    "return_date" => $today,
    "debit_note_no" => "",
    "debit_note_date" => "",
    "addless" => array(),
    "items" => array(),
    "locked_no" => false,
);

if (isset($_POST["save"]) && $schemaError === "") {
    $gridError = false;
    foreach (array("items", "addless") as $group) {
        if (isset($_POST[$group . "_json"])) {
            $decoded = json_decode((string) $_POST[$group . "_json"], true);
            if (!is_array($decoded)) {
                $gridError = true;
                $decoded = array();
            }
            $_POST[$group] = array();
            foreach ($decoded as $line) {
                if (is_array($line)) {
                    $_POST[$group][] = array_map(function ($value) {
                        return is_scalar($value) ? (string) $value : "";
                    }, $line);
                }
            }
        }
    }
    $result = $gridError ? array("ok" => false, "error" => "The return could not be read. Please try again") : purchase_return_save($con, $_POST);
    if ($result["ok"]) {
        $_SESSION["purchase_return_success"] = "Purchase return saved";
        header("Location: " . BASE_URL . "pages/purchase/purchase-return-list.php");
        exit;
    }
    $error = $result["error"];
    $state["restored"] = true;
    $returnId = isset($_POST["return_id"]) ? (int) $_POST["return_id"] : 0;
    $state["return_id"] = $returnId;
    $state["supplier_id"] = isset($_POST["supplier_id"]) ? (int) $_POST["supplier_id"] : "";
    $state["supplier_name"] = isset($_POST["supplier_name"]) ? trim($_POST["supplier_name"]) : "";
    $state["debit_note_no"] = isset($_POST["debit_note_no"]) ? trim($_POST["debit_note_no"]) : "";
    $state["debit_note_date"] = isset($_POST["debit_note_date"]) ? trim($_POST["debit_note_date"]) : "";
    $state["addless"] = array();
    $state["items"] = array();
    if (isset($_POST["addless"]) && is_array($_POST["addless"])) {
        foreach ($_POST["addless"] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $state["addless"][] = array(
                "addless_id" => isset($line["addless_id"]) ? $line["addless_id"] : "",
                "description" => isset($line["description"]) ? $line["description"] : "",
                "ledger_type" => isset($line["ledger_type"]) ? $line["ledger_type"] : "",
                "add_amount" => isset($line["add_amount"]) ? $line["add_amount"] : "",
                "less_amount" => isset($line["less_amount"]) ? $line["less_amount"] : "",
            );
        }
    }
    if (isset($_POST["items"]) && is_array($_POST["items"])) {
        foreach ($_POST["items"] as $line) {
            if (!is_array($line)) {
                continue;
            }
            $state["items"][] = $line;
        }
    }
    if ($returnId > 0) {
        $existing = purchase_return_fetch($con, $returnId);
        if ($existing) {
            $state["return_no"] = $existing["return_no"];
            $state["return_date"] = $existing["return_date"];
            $state["locked_no"] = true;
        }
    }
} elseif ($returnId > 0 && $schemaError === "") {
    $existing = purchase_return_fetch($con, $returnId);
    if (!$existing) {
        $_SESSION["purchase_return_error"] = "Purchase return was not found";
        header("Location: " . BASE_URL . "pages/purchase/purchase-return-list.php");
        exit;
    }
    $state["return_id"] = (int) $existing["id"];
    $state["supplier_id"] = (int) $existing["supplier_id"];
    $state["supplier_name"] = $existing["supplier_name"];
    $state["return_no"] = $existing["return_no"];
    $state["return_date"] = $existing["return_date"];
    $state["debit_note_no"] = $existing["debit_note_no"] === null ? "" : $existing["debit_note_no"];
    $state["debit_note_date"] = $existing["debit_note_date"] === null ? "" : $existing["debit_note_date"];
    $state["addless"] = $existing["addless"];
    $state["items"] = $existing["items"];
    $state["locked_no"] = true;
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main purchase-return-page">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1><?php echo $state["locked_no"] ? "Edit Purchase Return" : "Purchase Return"; ?></h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="purchase-return-list.php">Purchase Returns</a></li>
          <li class="breadcrumb-item active">Entry</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-outline-danger" href="purchase-return-list.php">Return list</a>
  </div>

  <section class="section">
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo purchase_h($error); ?></div>
    <?php } ?>

    <form id="purchaseReturnForm" method="post" action="purchase-return-entry.php<?php echo $state["return_id"] ? "?id=" . (int) $state["return_id"] : ""; ?>" autocomplete="off">
      <input type="hidden" name="return_id" value="<?php echo (int) $state["return_id"]; ?>">
      <input type="hidden" name="supplier_id" id="supplier_id" value="<?php echo purchase_h($state["supplier_id"]); ?>">

      <div class="row g-3 align-items-stretch">
        <div class="col-lg-6">
          <div class="card purchase-card h-100">
            <div class="card-header purchase-card-header">
              <i class="bi bi-truck me-2"></i>
              Supplier & Return Details
            </div>
            <div class="card-body">
              <div class="row g-3">
                <div class="col-md-6">
                  <label for="supplier_name" class="form-label">Supplier Name</label>
                  <input style="font-size:12px;font-weight:bold" type="text" name="supplier_name" id="supplier_name" class="form-control" value="<?php echo purchase_h($state["supplier_name"]); ?>" placeholder="Type and press F2">
                  <div class="form-text text-center">F2 - Find Supplier | F3 - New Supplier</div>
                </div>
                <div class="col-md-3">
                  <label class="form-label" for="return_no">Return No.</label>
                  <input style="font-size:12px;font-weight:bold" type="text" id="return_no" class="form-control" value="<?php echo purchase_h($state["return_no"]); ?>" readonly>
                </div>
                <div class="col-md-3">
                  <label class="form-label" for="return_date">Return Date</label>
                  <input style="font-size:12px;font-weight:bold" type="text" id="return_date" class="form-control" value="<?php echo purchase_h($state["return_date"]); ?>" readonly>
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="debit_note_no">Debit Note No.</label>
                  <input style="font-size:12px;font-weight:bold" type="text" name="debit_note_no" id="debit_note_no" class="form-control" maxlength="50" value="<?php echo purchase_h($state["debit_note_no"]); ?>">
                </div>
                <div class="col-md-6">
                  <label class="form-label" for="debit_note_date">Debit Note Date</label>
                  <input style="font-size:12px;font-weight:bold" type="date" name="debit_note_date" id="debit_note_date" class="form-control" value="<?php echo purchase_h($state["debit_note_date"]); ?>">
                </div>
              </div>
            </div>
          </div>
        </div>

        <div class="col-lg-6">
          <div class="card purchase-card h-100">
            <div class="card-header purchase-card-header d-flex justify-content-between align-items-center">
              <span><i class="bi bi-calculator me-2"></i>Add / Less</span>
              <button type="button" class="btn btn-sm btn-light" id="addAddlessRow">
                <i class="bi bi-plus-lg"></i> Add line
              </button>
            </div>
            <div class="card-body d-flex flex-column">
              <div class="w-100 addless-scroll">
                <table class="table table-sm entry-grid table-bordered mb-2" id="addlessTable">
                  <thead>
                    <tr>
                      <th>S.No</th>
                      <th>Description</th>
                      <th>Add</th>
                      <th>Less</th>
                      <th>ID</th>
                      <th></th>
                    </tr>
                  </thead>
                  <tbody></tbody>
                </table>
              </div>
              <p class="form-text text-center mb-0 mt-auto">
                F2 on Description lists every ledger. F2 on Add lists addition ledgers. F2 on Less lists deduction ledgers. F3 opens the ledger form.
              </p>
            </div>
          </div>
        </div>
      </div>

      <br>
      <div class="card purchase-card items-card">
        <div class="card-header purchase-card-header d-flex justify-content-between align-items-center">
          <span>
            <i class="bi bi-box-seam me-2"></i>
            Return Items
          </span>
          <button type="button" class="btn btn-sm btn-light" id="addItemRow">
            <i class="bi bi-plus-lg"></i> Add line
          </button>
        </div>
        <div class="card-body">
          <div class="table-scroll">
            <table class="table table-sm entry-grid table-bordered mb-0" id="itemTable">
              <thead>
                <tr>
                  <th>S.No</th>
                  <th>Barcode</th>
                  <th>Brand</th>
                  <th>Product</th>
                  <th>Article</th>
                  <th>Color</th>
                  <th>Category</th>
                  <th>Size</th>
                  <th>HSN</th>
                  <th>Tax</th>
                  <th>MRP</th>
                  <th>Selling Price</th>
                  <th>Cost</th>
                  <th>Stock</th>
                  <th>Qty</th>
                  <th>Amount</th>
                  <th>ID</th>
                  <th></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>

          <div class="row align-items-start" style="margin-top:60px">
            <div class="col-lg-8">
              <div class="purchase-instructions">
                <div class="fw-bold mb-2">
                  <i class="bi bi-info-circle me-1"></i>
                  Purchase Return Instructions
                </div>
                <ul class="mb-0">
                  <li>Choose a supplier, then scan a barcode and press Enter.</li>
                  <li>F2 on Barcode lists items that are in stock. F3 on Barcode filters those items by article.</li>
                  <li>Cost comes from the item. Amount is cost times quantity.</li>
                  <li>Return quantity cannot be more than the stock shown on the line.</li>
                  <li>Enter in Qty adds a new line.</li>
                </ul>
              </div>
            </div>
            <div class="col-lg-4">
              <div class="purchase-totals">
                <table class="table table-sm table-bordered mb-2">
                  <tbody>
                    <tr class="total-highlight">
                      <th>Total</th>
                      <td id="totalQty" class="text-end">0</td>
                      <td id="totalAmount" class="text-end">0.00</td>
                    </tr>
                    <tr>
                      <th>Total Deduction</th>
                      <td></td>
                      <td id="totalDeduction" class="text-end">0.00</td>
                    </tr>
                    <tr>
                      <th>Total Addon</th>
                      <td></td>
                      <td id="totalAddon" class="text-end">0.00</td>
                    </tr>
                    <tr class="net-amount-row">
                      <th>Net Amount</th>
                      <td></td>
                      <td id="netAmount" class="text-end">0.00</td>
                    </tr>
                  </tbody>
                </table>
                <div id="matchNote" class="small mb-2"></div>
                <button type="submit" name="save" id="saveReturn" class="btn btn-danger w-100" disabled>
                  <i class="bi bi-save me-1"></i> Save Return
                </button>
              </div>
            </div>
          </div>
        </div>
      </div>
    </form>
  </section>
</main>

<div id="lookupModal" class="lookup-modal purchase-return-lookup" hidden>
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
window.PURCHASE_RETURN_ENTRY = <?php echo json_encode(array(
    "lookupUrl" => BASE_URL . "pages/purchase/purchase-return-lookup.php",
    "supplierForm" => BASE_URL . "pages/masters/supplier-master.php?popup=1",
    "addlessForm" => BASE_URL . "pages/masters/addless-master.php?popup=1",
    "state" => $state,
    "masters" => array("brand", "product", "article", "color", "category", "size", "hsn", "tax", "mrp"),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="<?php echo BASE_URL; ?>assets/js/purchase-return-entry.js?v=3"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
<style>
  .table-scroll {
    max-height: 150px;
    overflow-y: auto;
    overflow-x: auto;
  }
  #itemTable thead th {
    position: sticky;
    top: 0;
    background: #9b2335;
    color: #fff;
    z-index: 2;
  }
  #itemTable tbody td input {
    font-size: 13px;
  }
</style>
