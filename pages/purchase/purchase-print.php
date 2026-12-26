<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/purchase_lib.php");
purchase_require_login();

$purchaseId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$bill = purchase_fetch($con, $purchaseId);
$company = null;
$companyResult = $con->query("SELECT * FROM company_master ORDER BY id LIMIT 1");
if ($companyResult) {
    $company = $companyResult->fetch_assoc();
}

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <section class="section">
    <?php if (!$bill) { ?>
      <div class="alert alert-danger">Purchase bill was not found.</div>
    <?php } else { ?>
      <div class="no-print mb-3">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        <a class="btn btn-secondary" href="purchase-list.php">Back</a>
      </div>
      <div class="card">
        <div class="card-body">
          <div class="text-center mb-3">
            <h3 class="mb-0"><?php echo purchase_h($company ? $company["company_name"] : "Bismi Shoes"); ?></h3>
            <?php if ($company) { ?>
              <div><?php echo purchase_h(trim($company["address1"] . ", " . $company["address2"] . ", " . $company["address3"], " ,")); ?></div>
              <div><?php echo purchase_h($company["city"] . ", " . $company["state"] . " - " . $company["pincode"]); ?></div>
              <div>GST: <?php echo purchase_h($company["gst"]); ?> | <?php echo purchase_h($company["contact"]); ?></div>
            <?php } ?>
            <h5 class="mt-3">Purchase Bill</h5>
          </div>
          <div class="row mb-3">
            <div class="col-md-6">
              <div><strong>Supplier:</strong> <?php echo purchase_h($bill["supplier_name"]); ?></div>
            </div>
            <div class="col-md-6 text-md-end">
              <div><strong>GRN:</strong> <?php echo purchase_h($bill["grn"]); ?></div>
              <div><strong>GRN Date:</strong> <?php echo purchase_h($bill["grn_date"]); ?></div>
              <div><strong>Invoice No.:</strong> <?php echo purchase_h($bill["invoice_no"]); ?></div>
              <div><strong>Invoice Date:</strong> <?php echo purchase_h($bill["invoice_date"]); ?></div>
            </div>
          </div>

          <?php if (count($bill["addless"]) > 0) { ?>
            <h6>Add / Less</h6>
            <table class="table table-sm table-bordered">
              <thead>
                <tr><th>S.No</th><th>Description</th><th class="text-end">Add</th><th class="text-end">Less</th><th>ID</th></tr>
              </thead>
              <tbody>
                <?php foreach ($bill["addless"] as $line) { ?>
                  <tr>
                    <td><?php echo (int) $line["sno"]; ?></td>
                    <td><?php echo purchase_h($line["description"]); ?></td>
                    <td class="text-end"><?php echo purchase_h($line["add_amount"]); ?></td>
                    <td class="text-end"><?php echo purchase_h($line["less_amount"]); ?></td>
                    <td><?php echo (int) $line["addless_id"]; ?></td>
                  </tr>
                <?php } ?>
              </tbody>
            </table>
          <?php } ?>

          <h6>Items</h6>
          <table class="table table-sm table-bordered">
            <thead>
              <tr>
                <th>S.No</th><th>Barcode</th><th>Brand</th><th>Product</th><th>Article</th><th>Color</th><th>Category</th><th>Size</th><th>HSN</th><th>Tax</th><th>MRP</th><th class="text-end">Selling</th><th class="text-end">Cost</th><th class="text-end">Qty</th><th class="text-end">Amount</th><th>ID</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($bill["items"] as $line) { ?>
                <tr>
                  <td><?php echo (int) $line["sno"]; ?></td>
                  <td><?php echo purchase_h($line["barcode"]); ?></td>
                  <td><?php echo purchase_h($line["brand"]); ?></td>
                  <td><?php echo purchase_h($line["product"]); ?></td>
                  <td><?php echo purchase_h($line["article"]); ?></td>
                  <td><?php echo purchase_h($line["color"]); ?></td>
                  <td><?php echo purchase_h($line["category"]); ?></td>
                  <td><?php echo purchase_h($line["size"]); ?></td>
                  <td><?php echo purchase_h($line["hsn"]); ?></td>
                  <td><?php echo purchase_h($line["tax"]); ?></td>
                  <td><?php echo purchase_h($line["mrp"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($line["selling_price"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($line["cost"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($line["qty"]); ?></td>
                  <td class="text-end"><?php echo purchase_h($line["amount"]); ?></td>
                  <td><?php echo (int) $line["item_id"]; ?></td>
                </tr>
              <?php } ?>
            </tbody>
          </table>

          <div class="row justify-content-end">
            <div class="col-md-4">
              <table class="table table-sm">
                <tr><th>Total Qty</th><td class="text-end"><?php echo purchase_h($bill["total_qty"]); ?></td></tr>
                <tr><th>Total Amount</th><td class="text-end"><?php echo purchase_h($bill["total_amount"]); ?></td></tr>
                <tr><th>Total Deduction</th><td class="text-end"><?php echo purchase_h($bill["total_deduction"]); ?></td></tr>
                <tr><th>Total Addon</th><td class="text-end"><?php echo purchase_h($bill["total_addon"]); ?></td></tr>
                <tr><th>Invoice Amount</th><td class="text-end"><?php echo purchase_h($bill["invoice_amount"]); ?></td></tr>
                <tr><th>Net Amount</th><td class="text-end"><?php echo purchase_h($bill["net_amount"]); ?></td></tr>
              </table>
            </div>
          </div>
        </div>
      </div>
    <?php } ?>
  </section>
</main>

<style>
@media print {
  #header, #sidebar, #footer, .no-print, .back-to-top { display: none !important; }
  #main { margin: 0 !important; padding: 0 !important; }
  .card { border: 0; box-shadow: none; }
}
</style>

<?php include(DIR_URL . "includes/footer.php"); ?>
