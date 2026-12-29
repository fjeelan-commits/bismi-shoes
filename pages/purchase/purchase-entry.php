<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
purchase_require_login();

$error = "";
$purchaseId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$today = date("Y-m-d");

$state = array(
    "purchase_id" => 0,
    "supplier_id" => "",
    "supplier_name" => "",
    "grn" => purchase_preview_grn($con),
    "grn_date" => $today,
    "invoice_no" => "",
    "invoice_date" => $today,
    "invoice_amount" => "",
    "addless" => array(),
    "items" => array(),
    "locked_grn" => false,
);

if (isset($_POST["save"])) {
    // The grid arrives as JSON so large bills stay under PHP's max_input_vars limit.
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
    $result = $gridError ? array("ok" => false, "error" => "The bill could not be read. Please try again") : purchase_save($con, $_POST);
    if ($result["ok"]) {
        $_SESSION["purchase_success"] = "Purchase saved";
        header("Location: " . BASE_URL . "pages/purchase/purchase-list.php");
        exit;
    }
    $error = $result["error"];
    $state["restored"] = true;
    $purchaseId = isset($_POST["purchase_id"]) ? (int) $_POST["purchase_id"] : 0;
    $state["purchase_id"] = $purchaseId;
    $state["supplier_id"] = isset($_POST["supplier_id"]) ? (int) $_POST["supplier_id"] : "";
    $state["supplier_name"] = isset($_POST["supplier_name"]) ? trim($_POST["supplier_name"]) : "";
    $state["invoice_no"] = isset($_POST["invoice_no"]) ? trim($_POST["invoice_no"]) : "";
    $state["invoice_date"] = isset($_POST["invoice_date"]) ? trim($_POST["invoice_date"]) : $today;
    $state["invoice_amount"] = isset($_POST["invoice_amount"]) ? trim($_POST["invoice_amount"]) : "";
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
    if ($purchaseId > 0) {
        $existing = purchase_fetch($con, $purchaseId);
        if ($existing) {
            $state["grn"] = $existing["grn"];
            $state["grn_date"] = $existing["grn_date"];
            $state["locked_grn"] = true;
        }
    }
} elseif ($purchaseId > 0) {
    $existing = purchase_fetch($con, $purchaseId);
    if (!$existing) {
        $_SESSION["purchase_error"] = "Purchase bill was not found";
        header("Location: " . BASE_URL . "pages/purchase/purchase-list.php");
        exit;
    }
    $state["purchase_id"] = (int) $existing["id"];
    $state["supplier_id"] = (int) $existing["supplier_id"];
    $state["supplier_name"] = $existing["supplier_name"];
    $state["grn"] = $existing["grn"];
    $state["grn_date"] = $existing["grn_date"];
    $state["invoice_no"] = $existing["invoice_no"];
    $state["invoice_date"] = $existing["invoice_date"];
    $state["invoice_amount"] = $existing["invoice_amount"];
    $state["addless"] = $existing["addless"];
    $state["items"] = $existing["items"];
    $state["locked_grn"] = true;
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle d-flex justify-content-between align-items-center">
    <div>
      <h1><?php echo $state["locked_grn"] ? "Edit Purchase" : "Purchase Entry"; ?></h1>
      <nav>
        <ol class="breadcrumb">
          <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
          <li class="breadcrumb-item"><a href="purchase-list.php">Purchases</a></li>
          <li class="breadcrumb-item active">Entry</li>
        </ol>
      </nav>
    </div>
    <a class="btn btn-outline-secondary" href="purchase-list.php">Purchase list</a>
  </div>

  <section class="section">
    <?php if ($error !== "") { ?>
      <div class="alert alert-danger bg-danger text-light border-0" role="alert"><?php echo purchase_h($error); ?></div>
    <?php } ?>

    <form id="purchaseForm" method="post" action="purchase-entry.php<?php echo $state["purchase_id"] ? "?id=" . (int) $state["purchase_id"] : ""; ?>" autocomplete="off">
      <input type="hidden" name="purchase_id" value="<?php echo (int) $state["purchase_id"]; ?>">
      <input type="hidden" name="supplier_id" id="supplier_id" value="<?php echo purchase_h($state["supplier_id"]); ?>">

      <!-- chat gpt -->


<div class="row g-3 align-items-stretch">

    <!-- Supplier Details Card -->
    <div class="col-lg-6">
        <div class="card purchase-card h-100">
            <div class="card-header purchase-card-header">
                <i class="bi bi-truck me-2"></i>
                Supplier & Invoice Details
            </div>

            <div class="card-body">
                <div class="row g-3">

                    <div class="col-md-6">
                        <label for="supplier_name" class="form-label">Supplier Name</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="text" name="supplier_name" id="supplier_name"
                            class="form-control"
                            value="<?php echo purchase_h($state["supplier_name"]); ?>"
                            placeholder="Type and press F2">
                        <div class="form-text text-center">F2 - Find Supplier | F3 - New Supplier</div>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="grn">GRN</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="text" id="grn" class="form-control"
                            value="<?php echo purchase_h($state["grn"]); ?>" readonly>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label" for="grn_date">GRN Date</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="text" id="grn_date" class="form-control"
                            value="<?php echo purchase_h($state["grn_date"]); ?>" readonly>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="invoice_no">Invoice No.</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="text" name="invoice_no" id="invoice_no"
                            class="form-control" maxlength="50"
                            value="<?php echo purchase_h($state["invoice_no"]); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="invoice_date">Invoice Date</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="date" name="invoice_date" id="invoice_date"
                            class="form-control"
                            value="<?php echo purchase_h($state["invoice_date"]); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label" for="invoice_amount">Invoice Amount</label>
                        <input style="font-size:12px;font-weight:bold"
                            type="number" name="invoice_amount" id="invoice_amount"
                            class="form-control" min="0" step="0.01"
                            value="<?php echo purchase_h($state["invoice_amount"]); ?>" required>
                    </div>

                </div>
            </div>
        </div>
    </div>

    <!-- Add / Less Card -->
    <div class="col-lg-6">
        <div class="card purchase-card h-100">

            <div class="card-header purchase-card-header d-flex justify-content-between align-items-center">
                <span><i class="bi bi-calculator me-2"></i>Add / Less</span>

                <button type="button" class="btn btn-sm btn-light"
                    id="addAddlessRow">
                    <i class="bi bi-plus-lg"></i> Add line
                </button>
            </div>

            <div class="card-body d-flex flex-column">

                <div class="w-100 addless-scroll">
                    <table class="table table-sm entry-grid table-bordered mb-2"
                        id="addlessTable">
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
                    F2 on Description lists every ledger. F2 on Add lists addition
                    ledgers. F2 on Less lists deduction ledgers. F3 opens the ledger form.
                </p>

            </div>
        </div>
    </div>

</div>


      <!-- <div class="row">
            <div class="col-md">
               <div class="card p-2">
                <div class="card-body" style="font-size:12px">
                  <div class="row g-3 mt-1">
                    <div class="col-md">
                      <label for="supplier_name" class="form-label">Supplier Name</label>
                      <input style="font-size:12px;font-weight:bold" type="text" name="supplier_name" id="supplier_name" class="form-control" value="<?php echo purchase_h($state["supplier_name"]); ?>" placeholder="Type and press F2">
                      <div class="form-text text-center">F2 finds a supplier. F3 opens the supplier form.</div>
                    </div>
                    <div class="col-md-8">
                      <div class="row g-2">
                        <div class="col-md-4">
                          <label class="form-label" for="grn">GRN</label>
                          <input style="font-size:12px;font-weight:bold" type="text" id="grn" class="form-control" value="<?php echo purchase_h($state["grn"]); ?>" readonly>
                        </div>
                        
                        <div class="col-md-4">
                          <label class="form-label" for="grn_date">GRN Date</label>
                          <input style="font-size:12px;font-weight:bold" type="text" id="grn_date" class="form-control" value="<?php echo purchase_h($state["grn_date"]); ?>" readonly>
                        </div>
                        <div class="col-md-4">
                          <label class="form-label" for="invoice_no">Invoice No.</label>
                          <input style="font-size:12px;font-weight:bold" type="text" name="invoice_no" id="invoice_no" class="form-control" maxlength="50" value="<?php echo purchase_h($state["invoice_no"]); ?>" required>
                        </div>
                        <div class="col-md-6">
                          <label class="form-label" for="invoice_date">Invoice Date</label>
                          <input style="font-size:12px;font-weight:bold" type="date" name="invoice_date" id="invoice_date" class="form-control" value="<?php echo purchase_h($state["invoice_date"]); ?>" required>
                        </div>
                        <div class="col-md-4">
                          <label class="form-label" for="invoice_amount">Invoice Amount</label>
                          <input style="font-size:12px;font-weight:bold" type="number" name="invoice_amount" id="invoice_amount" class="form-control" min="0" step="0.01" value="<?php echo purchase_h($state["invoice_amount"]); ?>" required>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>
          </div>
            <div class="col-md">
                
                  <div class="card">
                    <div class="card-body" style="font-size:10px">
                      <div class="d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">Add / Less</h5>
                        <button type="button" class="btn btn-sm btn-outline-primary" id="addAddlessRow">Add line</button>
                      </div>
                      <div class="table-responsive mt-2">
                        <table class="table table-sm entry-grid table-bordered" id="addlessTable">
                          <thead>
                            <tr>
                              <th>S.No</th>
                              <th>Description</th>
                              <th>Add</th>
                              <th>Less</th>`
                              <th>ID</th>
                              <th></th>
                            </tr>
                          </thead>
                          <tbody></tbody>
                        </table>
                      </div>
                      <p class="text-center mb-0">F2 on Description lists every ledger. F2 on Add lists addition ledgers. F2 on Less lists deduction ledgers. F3 opens the ledger form.</p>
                    </div>
                  </div>
            </div>
      </div> -->
<!-- 
      <div class="row">
        <div class="col-lg-5 ms-auto">
          <div class="card">
            <div class="card-body">
              <div class="d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">Add / Less</h5>
                <button type="button" class="btn btn-sm btn-outline-primary" id="addAddlessRow">Add line</button>
              </div>
              <div class="table-responsive mt-2">
                <table class="table table-sm entry-grid table-bordered" id="addlessTable">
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
              <p class="form-text mb-0">F2 on Description lists every ledger. F2 on Add lists addition ledgers. F2 on Less lists deduction ledgers. F3 opens the ledger form.</p>
            </div>
          </div>
        </div>
      </div> -->

      <!-- <div class="card">
        <div class="card-body" style="font-size:13px">
          <div class="d-flex justify-content-between align-items-center">
            <h5 class="card-title mt-0">Items</h5>
            <button type="button" class="btn btn-sm btn-outline-primary" id="addItemRow">Add line</button>
          </div>
          <div class="table-responsive mt-0 table-scroll">
            <table class="table table-sm entry-grid table-bordered mb-5" id="itemTable">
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
                  <th>Qty</th>
                  <th>Amount</th>
                  <th>ID</th>
                  <th></th>
                </tr>
              </thead>
              <tbody></tbody>
            </table>
          </div>
          
          <div class="row justify-content-end">
            <div class="col-md d-flex align-items-end" style="font-weight:bolder">

              <p class="form-text text-center">Scan a barcode and press Enter. F2 on Barcode lists items from the item master. On Brand, Product, Article, Color, Category, Size, HSN, Tax, and MRP, press F2 to pick an existing name, Enter to keep a unique name, or F3 to open that master. Enter in Qty adds a line and repeats the previous line where the new line is blank.</p>
            </div>
            <div class="col-md-4">
              <table class="table table-sm table-bordered">
                <tr>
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
                <tr>
                  <th>Net Amount</th>
                  <td></td>
                  <td id="netAmount" class="text-end">0.00</td>
                </tr>
              </table>
              <div id="matchNote" class="small mb-2"></div>
              <button type="submit" name="save" id="savePurchase" class="btn btn-primary" disabled>Save</button>
            </div>
          </div>
        </div>
      </div> -->

      <!-- chat gpt -->
       <br>
        <div class="card purchase-card items-card">

            <!-- Items Card Header -->
            <div class="card-header purchase-card-header d-flex justify-content-between align-items-center">
                <span>
                    <i class="bi bi-box-seam me-2"></i>
                    Purchase Items
                </span>

                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" id="importItems" title="Import items from the supplier's Excel (.xlsx) file">
                        <i class="bi bi-file-earmark-excel"></i> Import
                    </button>
                    <button type="button" class="btn btn-sm btn-light" id="addItemRow">
                        <i class="bi bi-plus-lg"></i> Add line
                    </button>
                </div>
            </div>

            <div class="card-body">

                <div id="importStatus" class="alert py-2 small" role="status" hidden></div>

                <!-- Items Table -->
                <div class="table-scroll">
                    <table class="table table-sm entry-grid table-bordered mb-0" id="itemTable">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Picture</th>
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
                                <th>Qty</th>
                                <th>Amount</th>
                                <th>ID</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody></tbody>
                    </table>
                </div>

                <!-- Bottom Section -->
                <div class="row align-items-start" style="margin-top:60px">

                    <!-- Instructions -->
                    <div class="col-lg-8">
                        <div class="purchase-instructions">
                            <div class="fw-bold mb-2">
                                <i class="bi bi-info-circle me-1"></i>
                                Purchase Entry Instructions
                            </div>

                            <ul class="mb-0">
                                <li>Scan a barcode and press Enter.</li>
                                <li>F2 on Barcode lists items from the item master.</li>
                                <li>On Brand, Product, Article, Color, Category, Size, HSN, Tax and MRP, press F2 to pick an existing name.</li>
                                <li>Press Enter to keep a unique name or F3 to open that master.</li>
                                <li>Enter in Qty adds a line and repeats the previous line where the new line is blank.</li>
                                <li>Import fills items, invoice details and GST lines from the supplier's Excel (.xlsx) file.</li>
                                <li>Click a cell in the Picture column to upload, view, replace or remove a picture.</li>
                            </ul>
                        </div>
                    </div>

                    <!-- Totals -->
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

                            <button type="submit" name="save" id="savePurchase"
                                class="btn btn-primary w-100" disabled>
                                <i class="bi bi-save me-1"></i> Save Purchase
                            </button>

                        </div>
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

<input type="file" id="importFile" accept=".xlsx" hidden>
<input type="file" id="pictureFile" accept="image/jpeg,image/png,image/gif,image/webp" hidden>

<script>
window.PURCHASE_ENTRY = <?php echo json_encode(array(
    "importUrl" => BASE_URL . "pages/purchase/import-items.php",
    "pictureBase" => BASE_URL . "uploads/items/",
    "lookupUrl" => BASE_URL . "pages/purchase/lookup.php",
    "supplierForm" => BASE_URL . "pages/masters/supplier-master.php?popup=1",
    "addlessForm" => BASE_URL . "pages/masters/addless-master.php?popup=1",
    "nameForm" => BASE_URL . "pages/masters/name-master.php",
    "state" => $state,
    "masters" => array("brand", "product", "article", "color", "category", "size", "hsn", "tax", "mrp"),
    "masterLabels" => array_map(function ($config) {
        return $config["label"];
    }, name_master_map()),
), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
</script>
<script src="<?php echo BASE_URL; ?>assets/js/item-picture.js?v=1"></script>
<script src="<?php echo BASE_URL; ?>assets/js/purchase-entry.js?v=3"></script>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
<style>
  .table-scroll {
    max-height: 150px;
    overflow-y: auto;
    overflow-x: auto;
}

/* Keep table header visible while scrolling */
#itemTable thead th {
    position: sticky;
    top: 0;
    background: #f8f9fa;
    z-index: 2;
}

#itemTable tbody td input {
    font-size:13px;
}
</style>
