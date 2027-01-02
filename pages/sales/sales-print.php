<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");
include(DIR_URL . "includes/report_lib.php");
include(DIR_URL . "includes/sales_print_lib.php");

$printToken = isset($_GET["print_token"]) ? (string) $_GET["print_token"] : "";
$printTokenId = $printToken !== "" ? sales_print_token_bill($printToken) : 0;
if ($printTokenId > 0) {
    $_GET["id"] = (string) $printTokenId;
} else {
    purchase_require_login();
    if (isset($_GET["autoprint"]) && $_GET["autoprint"] === "1" && isset($_GET["id"])) {
        header("Location: sales-print-direct.php?id=" . (int) $_GET["id"] . "&back=entry");
        exit;
    }
}

$salesId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$bill = $salesId > 0 ? sales_fetch($con, $salesId) : null;
$company = null;
$companyResult = $con->query("SELECT * FROM company_master ORDER BY id LIMIT 1");
if ($companyResult) {
    $company = $companyResult->fetch_assoc();
}
$autoprint = isset($_GET["autoprint"]) && $_GET["autoprint"] === "1";
$bare = isset($_GET["bare"]) && $_GET["bare"] === "1";
$printFail = isset($_GET["printfail"]) && $_GET["printfail"] === "1";
if ($printTokenId > 0) {
    $bare = true;
    $autoprint = false;
}
$printStateCode = "";
if ($company) {
    $printStateCode = report_state_code(
        isset($company["state"]) ? $company["state"] : "",
        isset($company["gst"]) ? $company["gst"] : ""
    );
}

function sales_slip_inr($value) {
    $normalized = number_format((float) $value, 2, ".", "");
    $negative = false;
    if ($normalized !== "" && $normalized[0] === "-") {
        $negative = true;
        $normalized = substr($normalized, 1);
    }
    $parts = explode(".", $normalized);
    $int = $parts[0];
    $dec = isset($parts[1]) ? $parts[1] : "00";
    $len = strlen($int);
    if ($len > 3) {
        $last3 = substr($int, -3);
        $rest = substr($int, 0, -3);
        $rest = preg_replace("/\B(?=(\d{2})+(?!\d))/", ",", $rest);
        $int = $rest . "," . $last3;
    }
    return ($negative ? "-" : "") . $int . "." . $dec;
}

function sales_slip_qty($value) {
    $number = (float) $value;
    if (abs($number - round($number)) < 0.001) {
        return (string) (int) round($number);
    }
    return number_format($number, 2, ".", "");
}

function sales_slip_item_name($line) {
    $parts = array();
    // foreach (array("brand","article", "size") as $key) {
      foreach (array("article", "color", "size") as $key) {
        $value = isset($line[$key]) ? trim((string) $line[$key]) : "";
        if ($value !== "") {
            $parts[] = $value;
        }
    }
    if (count($parts) === 0) {
        return isset($line["description"]) ? trim((string) $line["description"]) : "";
    }
    return implode(" ", $parts);
}

function sales_slip_when($bill) {
    $stamp = "";
    if (!empty($bill["crt_date"])) {
        $stamp = $bill["crt_date"];
    } elseif (!empty($bill["bill_date"])) {
        $stamp = $bill["bill_date"];
    }
    $time = $stamp !== "" ? strtotime($stamp) : false;
    if ($time === false) {
        return "";
    }
    return date("d M Y, g:i a", $time);
}

function sales_slip_rate($value) {
    $rate = (float) $value;
    if (abs($rate - round($rate)) < 0.001) {
        return (string) (int) round($rate);
    }
    return rtrim(rtrim(number_format($rate, 2, ".", ""), "0"), ".");
}

$taxRows = array();
$useIgst = false;
$taxableTotal = 0.0;
$cgstTotal = 0.0;
$sgstTotal = 0.0;
$igstTotal = 0.0;
$paidTotal = 0.0;
if ($bill) {
    $useIgst = empty($bill["local_gst"]);
    $signed = array_merge($bill["sales"], $bill["returns"]);
    foreach ($signed as $line) {
        $sign = $line["line_type"] === "return" ? -1 : 1;
        $hsn = trim((string) $line["hsn"]);
        $rate = (float) $line["tax_rate"];
        $key = $hsn . "|" . number_format($rate, 2, ".", "");
        if (!isset($taxRows[$key])) {
            $half = $rate / 2;
            $taxRows[$key] = array(
                "hsn" => $hsn,
                "tax_rate" => $rate,
                "half_rate" => $half,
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
        $taxableTotal += $sign * (float) $line["taxable"];
        $cgstTotal += $sign * (float) $line["cgst"];
        $sgstTotal += $sign * (float) $line["sgst"];
        $igstTotal += $sign * (float) $line["igst"];
        if ((float) $line["igst"] != 0.0) {
            $useIgst = true;
        }
    }
    $paidTotal = (float) $bill["payments"]["cash"] + (float) $bill["payments"]["card"] + (float) $bill["payments"]["upi"];
}

if ($bare) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1.0" name="viewport">
  <title></title>
  <style>
    @page {
      size: 80mm 160mm;
      margin: 0;
      @top-left { content: ""; }
      @top-center { content: ""; }
      @top-right { content: ""; }
      @bottom-left { content: ""; }
      @bottom-center { content: ""; }
      @bottom-right { content: ""; }
    }
  </style>
</head>
<body class="sales-slip-bare">
<?php
} else {
    include(DIR_URL . "includes/header.php");
    include(DIR_URL . "includes/navbar.php");
    include(DIR_URL . "includes/sidebar.php");
?>
<script>document.title = "";</script>
<main id="main" class="main sales-slip-page">
  <section class="section">
<?php } ?>
    <?php if (!$bill) { ?>
      <div class="alert alert-danger">Sales bill was not found.</div>
      <a class="btn btn-secondary no-print" href="sales-list.php">Back</a>
    <?php } else { ?>
      <?php if (!$autoprint && $printTokenId <= 0) { ?>
        <div class="no-print sales-slip-actions mb-3 text-center">
          <?php if ($printFail) { ?>
            <div class="alert alert-warning">Direct printer output failed. You can try Print again.</div>
            <button type="button" class="btn btn-primary" onclick="salesSlipPrint()">Print</button>
          <?php } else { ?>
            <button type="button" class="btn btn-primary" onclick="window.location.href='sales-print-direct.php?id=<?php echo (int) $salesId; ?>&back=list'">Print</button>
          <?php } ?>
          <a class="btn btn-secondary" href="sales-list.php">Back</a>
        </div>
      <?php } ?>
      <article class="sales-slip">
        <header class="text-center">
          <?php
            $printCompanyVariant = "slip";
            include(DIR_URL . "includes/print_company_header.php");
          ?>
        </header>
        <hr>
        <p><span>Bill</span><strong><?php echo sales_h($bill["bill_no"]); ?></strong></p>
        <p><span>Date</span><strong><?php echo sales_h(sales_slip_when($bill)); ?></strong></p>
        <p><span>Salesperson</span><strong><?php echo sales_h($bill["salesman_name"]); ?></strong></p>
        <p><span>Customer</span><strong><?php echo sales_h($bill["customer_name"]); ?></strong></p>
        <?php if (trim((string) $bill["customer_gst"]) !== "") { ?>
          <p><span>Cust GSTIN</span><strong><?php echo sales_h($bill["customer_gst"]); ?></strong></p>
        <?php } ?>
        <?php if (trim((string) $bill["customer_contact"]) !== "") { ?>
          <p><span>Contact</span><strong><?php echo sales_h($bill["customer_contact"]); ?></strong></p>
        <?php } ?>
        <hr>
        <?php
          $sections = array(
            array("title" => "", "lines" => $bill["sales"]),
            array("title" => "Sales Return", "lines" => $bill["returns"]),
          );
          foreach ($sections as $section) {
            if (count($section["lines"]) === 0) {
                continue;
            }
            if ($section["title"] !== "") {
        ?>
          <p class="section-title"><?php echo sales_h($section["title"]); ?></p>
        <?php
            }
            foreach ($section["lines"] as $line) {
        ?>
          <div class="item-line">
            <div class="item-name"><?php echo sales_h(sales_slip_item_name($line)); ?></div>
            <p>
              <span><?php echo sales_h(sales_slip_qty($line["qty"])); ?> x <?php echo sales_h(sales_slip_inr($line["selling_price"])); ?></span>
              <strong><?php echo sales_h(sales_slip_inr($line["amount"])); ?></strong>
            </p>
          </div>
        <?php
            }
          }
        ?>
        <?php if ((float) $bill["sale_discount_amount"] != 0.0) { ?>
          <p><span>Discount <?php echo sales_h(sales_slip_rate($bill["sale_discount_percent"])); ?>%</span><strong><?php echo sales_h(sales_slip_inr($bill["sale_discount_amount"])); ?></strong></p>
        <?php } ?>
        <?php if ((float) $bill["sale_others"] != 0.0) { ?>
          <p><span>Others</span><strong><?php echo sales_h(sales_slip_inr($bill["sale_others"])); ?></strong></p>
        <?php } ?>
        <?php if ((float) $bill["return_discount_amount"] != 0.0) { ?>
          <p><span>Return discount</span><strong><?php echo sales_h(sales_slip_inr($bill["return_discount_amount"])); ?></strong></p>
        <?php } ?>
        <?php if ((float) $bill["return_others"] != 0.0) { ?>
          <p><span>Return others</span><strong><?php echo sales_h(sales_slip_inr($bill["return_others"])); ?></strong></p>
        <?php } ?>
        <?php if ((float) $bill["return_amount"] != 0.0 || count($bill["returns"]) > 0) { ?>
          <p><span>Return amount</span><strong><?php echo sales_h(sales_slip_inr($bill["return_amount"])); ?></strong></p>
        <?php } ?>
        <hr>
        <p class="grand"><span>TOTAL</span><strong><?php echo sales_h(sales_slip_inr($bill["bill_amount"])); ?></strong></p>
        <p class="gst-note">Prices include GST</p>
        <hr>
        <?php
          $payLabels = array("cash" => "Cash", "card" => "Card", "upi" => "UPI");
          $shownPay = 0;
          foreach ($payLabels as $mode => $label) {
            if ((float) $bill["payments"][$mode] == 0.0) {
                continue;
            }
            $shownPay++;
        ?>
          <p><span><?php echo sales_h($label); ?></span><strong><?php echo sales_h(sales_slip_inr($bill["payments"][$mode])); ?></strong></p>
        <?php
          }
          if ($shownPay === 0) {
        ?>
          <p><span>Cash</span><strong><?php echo sales_h(sales_slip_inr(0)); ?></strong></p>
        <?php } ?>
        <p class="paid"><span>Total paid</span><strong><?php echo sales_h(sales_slip_inr($paidTotal)); ?></strong></p>
        <hr>
        <table class="tax-table">
          <thead>
            <tr>
              <th>HSN</th>
              <th class="num">Taxable</th>
              <th class="num">Tax%</th>
              <?php if ($useIgst) { ?>
                <th class="num">IGST</th>
              <?php } else { ?>
                <th class="num">CGST</th>
                <th class="num">SGST</th>
              <?php } ?>
              <th class="num">Total Tax</th>
            </tr>
          </thead>
          <tbody>
            <?php if (count($taxRows) === 0) { ?>
              <tr><td colspan="<?php echo $useIgst ? 5 : 6; ?>">No tax</td></tr>
            <?php } else { foreach ($taxRows as $tax) {
                $lineTax = $useIgst ? (float) $tax["igst"] : ((float) $tax["cgst"] + (float) $tax["sgst"]);
            ?>
              <tr>
                <td><?php echo sales_h($tax["hsn"]); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_inr($tax["taxable"])); ?></td>
                <td class="num"><?php echo sales_h(sales_slip_rate($tax["tax_rate"])); ?>%</td>
                <?php if ($useIgst) { ?>
                  <td class="num"><?php echo sales_h(sales_slip_inr($tax["igst"])); ?></td>
                <?php } else { ?>
                  <td class="num"><?php echo sales_h(sales_slip_inr($tax["cgst"])); ?></td>
                  <td class="num"><?php echo sales_h(sales_slip_inr($tax["sgst"])); ?></td>
                <?php } ?>
                <td class="num"><?php echo sales_h(sales_slip_inr($lineTax)); ?></td>
              </tr>
            <?php } } ?>
          </tbody>
          <?php if (count($taxRows) > 0) { ?>
            <tfoot>
              <tr>
                <td>Total</td>
                <td class="num"><?php echo sales_h(sales_slip_inr($taxableTotal)); ?></td>
                <td class="num"></td>
                <?php if ($useIgst) { ?>
                  <td class="num"><?php echo sales_h(sales_slip_inr($igstTotal)); ?></td>
                <?php } else { ?>
                  <td class="num"><?php echo sales_h(sales_slip_inr($cgstTotal)); ?></td>
                  <td class="num"><?php echo sales_h(sales_slip_inr($sgstTotal)); ?></td>
                <?php } ?>
                <td class="num"><?php echo sales_h(sales_slip_inr($useIgst ? $igstTotal : ($cgstTotal + $sgstTotal))); ?></td>
              </tr>
            </tfoot>
          <?php } ?>
        </table>
        <hr>
        <p class="thanks">Thank you for shopping with us!</p>
      </article>
    <?php } ?>
<?php if (!$bare) { ?>
  </section>
</main>
<?php } ?>

<style>
  .sales-slip-page, .sales-slip-bare { background: #fff; color: #000; }
  .sales-slip-bare {
    width: 80mm;
    max-width: 80mm;
    margin: 0 auto;
    padding: 0;
  }
  .sales-slip-actions { margin: 12px 0; }
  .sales-slip-bare .sales-slip-actions button,
  .sales-slip-bare .sales-slip-actions a {
    display: inline-block;
    margin: 0 4px;
    padding: 6px 12px;
    border: 1px solid #333;
    background: #fff;
    color: #000;
    font: 14px/1.2 sans-serif;
    text-decoration: none;
    cursor: pointer;
  }
  .sales-slip,
  .sales-slip * {
    color: #000 !important;
    font-weight: 700 !important;
    -webkit-print-color-adjust: exact;
    print-color-adjust: exact;
  }
  .sales-slip {
    width: 72mm;
    max-width: 72mm;
    margin: 0 auto;
    padding: 0;
    box-sizing: border-box;
    color: #000 !important;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
    font-weight: 700;
    line-height: 1.2;
    -webkit-font-smoothing: none;
  }
  .sales-slip .company-print-logo-slip {
    display: block;
    width: 100%;
    max-width: 100%;
    height: auto;
    margin: 25px auto 12px;
    /* margin: 50px auto 10px; */
    object-fit: contain;
  }
  .sales-slip header p {
    display: block;
    text-align: center;
    margin: 0;
    font-size: 11px;
    line-height: 1.2;
  }
  .sales-slip .company-print-name { font-size: 14px; font-weight: 700; margin: 0; }
  .sales-slip .pos-invoice-title { font-size: 15px; font-weight: 700; margin: 10px 0 10px; }
  .sales-slip p { display: flex; justify-content: space-between; gap: 6px; margin: 0; }
  .sales-slip > p { font-size: 12px; }
  .sales-slip .item-line { margin: 2px 0; }
  .sales-slip .item-name { margin: 0; font-size: 12px; }
  .sales-slip .item-line p { font-size: 12px; }
  .sales-slip .item-line p span { padding-left: 8px; }
  .sales-slip .section-title { display: block; text-align: center; font-weight: 700; margin: 3px 0; font-size: 12px; }
  .sales-slip table { width: 100%; max-width: 100%; border-collapse: collapse; }
  .sales-slip th, .sales-slip td { vertical-align: top; padding: 0; }
  .sales-slip .num { text-align: right; white-space: nowrap; }
  .sales-slip .tax-table { font-size: 10px; line-height: 1.2; }
  .sales-slip .tax-table th, .sales-slip .tax-table td {
    padding: 0 1px;
    white-space: nowrap;
  }
  .sales-slip .tax-table th { text-align: left; font-weight: 700; }
  .sales-slip .tax-table th.num, .sales-slip .tax-table td.num { text-align: right; }
  .sales-slip .tax-table tfoot td { font-weight: 700; padding-top: 1px; }
  .sales-slip hr { border: 0; border-top: 2px dashed #000; margin: 3px 0; }
  .sales-slip .grand { font-size: 16px; font-weight: 700; margin-top: 1px; line-height: 1.15; }
  .sales-slip .gst-note { display: block; text-align: center; margin: 1px 0; font-size: 12px; }
  .sales-slip .paid { font-weight: 700; }
  .sales-slip .thanks { display: block; text-align: center; margin: 12px 0 10px; font-size: 12px; }
  @media print {
    @page {
      size: 80mm 160mm;
      margin: 0;
      @top-left { content: ""; }
      @top-center { content: ""; }
      @top-right { content: ""; }
      @bottom-left { content: ""; }
      @bottom-center { content: ""; }
      @bottom-right { content: ""; }
    }
    html, body, .sales-slip-page, .sales-slip-bare, .sales-slip, .sales-slip * {
      color: #000 !important;
      background: #fff !important;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }
    #header, #sidebar, #footer, .no-print, .back-to-top { display: none !important; }
    html, body, #main, .sales-slip-page, .sales-slip-bare {
      margin: 0 !important;
      padding: 0 !important;
      width: 80mm !important;
      max-width: 80mm !important;
      overflow: hidden !important;
    }
    body { background: #fff; }
    .sales-slip { width: 72mm; max-width: 72mm; margin: 0 auto; padding: 0; }
  }
</style>
<script>
  function salesSlipApplyPageSize() {
    var slip = document.querySelector(".sales-slip");
    if (!slip) {
      return;
    }
    document.title = "";
    var heightMm = Math.ceil(slip.getBoundingClientRect().height * 25.4 / 96) + 4;
    if (heightMm < 40) {
      heightMm = 40;
    }
    var style = document.getElementById("receipt-page-size");
    if (!style) {
      style = document.createElement("style");
      style.id = "receipt-page-size";
    }
    document.documentElement.appendChild(style);
    style.textContent = "@page { size: 80mm " + heightMm + "mm; margin: 0;"
      + " @top-left { content: ''; } @top-center { content: ''; } @top-right { content: ''; }"
      + " @bottom-left { content: ''; } @bottom-center { content: ''; } @bottom-right { content: ''; } }"
      + "@media print { html, body { height: " + heightMm + "mm !important; max-height: " + heightMm + "mm !important; overflow: hidden !important; } }";
  }

  function salesSlipWhenReady(callback) {
    var slip = document.querySelector(".sales-slip");
    var images = slip ? Array.prototype.slice.call(slip.querySelectorAll("img")) : [];
    var pending = 0;
    function done() {
      pending -= 1;
      if (pending <= 0) {
        callback();
      }
    }
    images.forEach(function (img) {
      if (!img.complete) {
        pending += 1;
        img.addEventListener("load", done);
        img.addEventListener("error", done);
      }
    });
    if (pending === 0) {
      callback();
    }
  }

  function salesSlipPrint() {
    salesSlipWhenReady(function () {
      salesSlipApplyPageSize();
      window.print();
    });
  }

  window.addEventListener("load", function () {
    salesSlipWhenReady(salesSlipApplyPageSize);
  });
  window.addEventListener("beforeprint", function () {
    salesSlipApplyPageSize();
  });
</script>
<?php if ($autoprint && $bill) { ?>
<script>
  window.addEventListener("load", function () {
    salesSlipPrint();
  });
  window.addEventListener("afterprint", function () {
    window.location.href = "<?php echo sales_h(BASE_URL . "pages/sales/sales-entry.php"); ?>";
  });
</script>
<?php } ?>
<?php
if ($bare) {
    echo "</body>\n</html>\n";
} else {
    include(DIR_URL . "includes/footer.php");
}
