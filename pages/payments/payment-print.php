<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
purchase_require_login();
payment_ensure_schema($con);

$paymentId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$bill = payment_fetch($con, $paymentId);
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
      <div class="alert alert-danger">Payment was not found.</div>
    <?php } else { ?>
      <div class="no-print mb-3">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        <a class="btn btn-secondary" href="payment-list.php">Back</a>
      </div>
      <div class="card">
        <div class="card-body">
          <div class="text-center mb-3">
            <?php include(DIR_URL . "includes/print_company_header.php"); ?>
            <h5 class="mt-3">Payment Voucher</h5>
          </div>
          <div class="row mb-3">
            <div class="col-md-6">
              <div><strong>Voucher No.:</strong> <?php echo payment_h($bill["voucher_no"]); ?></div>
              <div><strong>Payment Mode:</strong> <?php echo payment_h($bill["mode_label"]); ?></div>
            </div>
            <div class="col-md-6 text-md-end">
              <div><strong>Voucher Date:</strong> <?php echo payment_h(payment_show_date($bill["pay_date"])); ?></div>
              <div><strong>Amount:</strong> <?php echo payment_h($bill["amount"]); ?></div>
            </div>
          </div>
          <div class="table-responsive">
            <table class="table table-bordered">
              <thead>
                <tr>
                  <th>Sno.</th>
                  <th>Paid To</th>
                  <th class="text-end">Paid Amount</th>
                  <th>Particulars</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($bill["lines"] as $line) { ?>
                  <tr>
                    <td><?php echo (int) $line["sno"]; ?></td>
                    <td><?php echo payment_h($line["party_name"]); ?></td>
                    <td class="text-end"><?php echo payment_h($line["amount"]); ?></td>
                    <td><?php echo payment_h($line["particulars"]); ?></td>
                  </tr>
                <?php } ?>
              </tbody>
              <tfoot>
                <tr>
                  <th></th>
                  <th class="text-end">Total</th>
                  <th class="text-end"><?php echo payment_h($bill["amount"]); ?></th>
                  <th></th>
                </tr>
              </tfoot>
            </table>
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
