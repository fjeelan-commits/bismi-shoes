<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");
purchase_require_login();

$salesId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$bill = $salesId > 0 ? sales_fetch($con, $salesId) : null;
$company = null;
$companyResult = $con->query("SELECT * FROM company_master ORDER BY id LIMIT 1");
if ($companyResult) {
    $company = $companyResult->fetch_assoc();
}
$autoprint = isset($_GET["autoprint"]) && $_GET["autoprint"] === "1";
$bare = isset($_GET["bare"]) && $_GET["bare"] === "1";

$taxRows = array();
if ($bill) {
    $signed = array_merge($bill["sales"], $bill["returns"]);
    foreach ($signed as $line) {
        $sign = $line["line_type"] === "return" ? -1 : 1;
        $key = $line["tax_name"] . "|" . $line["tax_rate"];
        if (!isset($taxRows[$key])) {
            $taxRows[$key] = array(
                "tax_name" => $line["tax_name"],
                "tax_rate" => $line["tax_rate"],
                "taxable" => 0.0,
                "cgst" => 0.0,
                "sgst" => 0.0,
                "igst" => 0.0,
            );
        }
        $taxRows[$key]["taxable"] += $sign * (float) $line["taxable"];
        $taxRows[$key]["cgst"] += $sign * (float) $line["cgst"];
        $taxRows[$key]["sgst"] += $sign * (float) $line["sgst"];
        $taxRows[$key]["igst"] += $sign * (float) $line["igst"];
    }
}

function sales_slip_money($value) {
    return number_format((float) $value, 2, ".", "");
}

if ($bare) {
    echo "<!DOCTYPE html><html lang=\"en\"><head><meta charset=\"utf-8\"><title>Bill</title></head><body>";
} else {
    include(DIR_URL . "includes/header.php");
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
}
?>

<main id="main" class="main sales-slip-page">
  <section class="section">
    <?php if (!$bill) { ?>
      <div class="alert alert-danger">Sales bill was not found.</div>
      <a class="btn btn-secondary no-print" href="sales-list.php">Back</a>
    <?php } else { ?>
      <div class="no-print mb-3 text-center">
        <button type="button" class="btn btn-primary" onclick="window.print()">Print</button>
        <a class="btn btn-secondary" href="sales-list.php">Back</a>
      </div>
      <article class="sales-slip">
        <header class="text-center">
          <h1><?php echo sales_h($company ? $company["company_name"] : "BISMI SHOES"); ?></h1>
          <?php if ($company) { ?>
            <p><?php echo sales_h(trim($company["address1"] . ", " . $company["address2"] . ", " . $company["address3"], " ,")); ?></p>
            <p><?php echo sales_h(trim($company["city"] . ", " . $company["state"] . " - " . $company["pincode"], " ,-")); ?></p>
            <p>GSTIN: <?php echo sales_h($company["gst"]); ?></p>
            <?php if (trim((string) $company["contact"]) !== "") { ?>
              <p><?php echo sales_h($company["contact"]); ?></p>
            <?php } ?>
          <?php } ?>
        </header>
        <hr>
        <p><span>Bill No</span><strong><?php echo sales_h($bill["bill_no"]); ?></strong></p>
        <p><span>Date</span><strong><?php echo sales_h(date("d-m-Y", strtotime($bill["bill_date"]))); ?></strong></p>
        <p><span>Customer</span><strong><?php echo sales_h($bill["customer_name"]); ?></strong></p>
        <?php if (trim((string) $bill["customer_gst"]) !== "") { ?>
          <p><span>Cust GST</span><strong><?php echo sales_h($bill["customer_gst"]); ?></strong></p>
        <?php } ?>
        <p><span>Salesman</span><strong><?php echo sales_h($bill["salesman_name"]); ?></strong></p>
        <hr>
        <?php
          $sections = array(
            array("title" => "B I L L", "lines" => $bill["sales"]),
            array("title" => "Sales Return", "lines" => $bill["returns"]),
          );
          foreach ($sections as $section) {
            if (count($section["lines"]) === 0) {
                continue;
            }
        ?>
          <h2 style="font-weight:bold"><?php echo sales_h($section["title"]); ?></h2>
          <table>
            <thead>
              <tr>
                <th>Item</th>
                <th class="num">Qty</th>
                <th class="num">Rate</th>
                <th class="num">Amt</th>
              </tr>
            </thead>
            <tbody>
              <?php $qty_gross = 0; foreach ($section["lines"] as $line) { ?>
                <tr>
                  <td>
                    <?php echo sales_h($line["description"]); ?>
                    <div class="muted">HSN 
                      <?php 
                      echo sales_h($line["hsn"]);
                       ?> <?php 
                      //  echo sales_h($line["tax_name"]);
                        ?>
                    </div>
                  </td>
                  <td class="num"><?php echo number_format((int) sales_slip_money($line["qty"]));?>
                    <?php
                      $qty_gross+=$line["qty"]; 
                    //  echo sales_h(sales_slip_money($line["qty"]));
                     ?>
                  </td>
                  <td class="num"><?php echo number_format((float)sales_h($line["selling_price"]),0,'.',''); ?></td>
                  <td class="num"><?php echo number_format((float)sales_h($line["amount"]),0,'.',''); ?></td>
                </tr>
              <?php } ?>
              
            </tbody>
          </table>
        <?php } ?>
        <hr>
        <p style="display:flex; align-items:center;">
    <span>Sale total</span>
    <strong style="margin-left:auto;">
        <span style="display:inline-block;padding-right:10px; width:50px; text-align:right;">
            <?php echo $qty_gross; ?>
        </span>
        <?php echo sales_h($bill["sale_gross"]); ?>
    </strong>
</p>
        <!-- <p><span>Sale total</span><strong><span><?php echo $qty_gross; ?></span><?php echo sales_h($bill["sale_gross"]); ?></strong></p> -->
        <p><span>Discount <?php echo sales_h($bill["sale_discount_percent"]); ?>%</span><strong><?php echo sales_h($bill["sale_discount_amount"]); ?></strong></p>
        <p><span>Others</span><strong><?php echo sales_h($bill["sale_others"]); ?></strong></p>
        <p><span>Sales amount</span><strong><?php echo sales_h($bill["sale_amount"]); ?></strong></p>
        <?php if ((float) $bill["return_amount"] != 0.0 || count($bill["returns"]) > 0) { ?>
          <p><span>Return amount</span><strong><?php echo sales_h($bill["return_amount"]); ?></strong></p>
        <?php } ?>
        <p class="grand" style="font-weight:bolder;font-size:x-large"><span>Nett :</span><strong><?php echo sales_h($bill["bill_amount"]); ?></strong></p>
        <hr>
        <h2>Tax</h2>
        <table>
          <thead>
            <tr>
              <th>GST</th>
              <th class="num">Taxable</th>
              <th class="num">CGST</th>
              <th class="num">SGST</th>
              <th class="num">IGST</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($taxRows) === 0) { ?>
              <tr><td colspan="5">No tax</td></tr>
            <?php } else { foreach ($taxRows as $tax) { ?>
              <tr>
                <td><?php echo sales_h($tax["tax_name"]); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_money($tax["taxable"])); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_money($tax["cgst"])); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_money($tax["sgst"])); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_money($tax["igst"])); ?></td>
              </tr>
            <?php } } ?>
          </tbody>
        </table>
        <hr>
        <h2>Receipt</h2>
        <p><span>Cash</span><strong><?php echo sales_h($bill["payments"]["cash"]); ?></strong></p>
        <p><span>Card</span><strong><?php echo sales_h($bill["payments"]["card"]); ?></strong></p>
        <p><span>UPI</span><strong><?php echo sales_h($bill["payments"]["upi"]); ?></strong></p>
        <p class="thanks">Thank you</p>
      </article>
    <?php } ?>
  </section>
</main>

<style>
  .sales-slip-page { background: #fff; }
  .sales-slip {
    width: 72mm;
    margin: 0 auto;
    color: #000;
    font-family: "Courier New", Courier, monospace;
    font-size: 12px;
    line-height: 1.35;
  }
  .sales-slip h1 { font-size: 16px; margin: 0 0 4px; }
  .sales-slip h2 { font-size: 12px; margin: 6px 0; text-align: center; }
  .sales-slip p { display: flex; justify-content: space-between; gap: 8px; margin: 0; }
  .sales-slip header p { display: block; text-align: center; margin: 0; }
  .sales-slip table { width: 100%; border-collapse: collapse; }
  .sales-slip th, .sales-slip td { vertical-align: top; padding: 2px 0; }
  .sales-slip .num { text-align: right; white-space: nowrap; }
  .sales-slip .muted { font-size: 10px; }
  .sales-slip hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
  .sales-slip .grand { font-size: 14px; margin-top: 4px; }
  .sales-slip .thanks { display: block; text-align: center; margin-top: 8px; }
  @media print {
    @page { size: 80mm auto; margin: 2mm; }
    #header, #sidebar, #footer, .no-print, .back-to-top { display: none !important; }
    #main, .sales-slip-page { margin: 0 !important; padding: 0 !important; }
    body { background: #fff; }
  }
</style>
<?php if ($autoprint && $bill) { ?>
<script>
  window.addEventListener("load", function () { window.print(); });
</script>
<?php } ?>
<?php
if ($bare) {
    echo "</body></html>";
} else {
    include(DIR_URL . "includes/footer.php");
}
?>
