<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/report_lib.php");
purchase_require_login();

$from = report_date(isset($_GET["from"]) ? $_GET["from"] : "");
$to = report_date(isset($_GET["to"]) ? $_GET["to"] : "");
$download = isset($_GET["download"]);
$company = report_company($con);

if ($download) {
    $monthDate = $from !== "" ? $from : ($to !== "" ? $to : date("Y-m-d"));
    $shopName = trim(preg_replace("/[\\\\\\/\\:\\*\\?\\\"\\<\\>\\|]+/", " ", (string) $company["company_name"]));
    $shopName = trim(preg_replace("/\\s+/", " ", $shopName), " .");
    if ($shopName === "") {
        $shopName = "Shop";
    }
    $pack = report_gstr1_sheets($con, $from, $to);
    report_xlsx_book($shopName . "_GSTR1_" . date("FY", strtotime($monthDate)) . ".xlsx", $pack["sheets"]);
}

$pack = report_gstr1_sheets($con, $from, $to);
$query = http_build_query(array("from" => $from, "to" => $to, "download" => "1"));

include(DIR_URL . "includes/header.php");
include(DIR_URL . "includes/navbar.php");
include(DIR_URL . "includes/sidebar.php");
?>

<main id="main" class="main">
  <div class="pagetitle">
    <h1>GSTR-1</h1>
    <nav>
      <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?php echo BASE_URL; ?>dashboard.php">Home</a></li>
        <li class="breadcrumb-item">Miscellaneous Reports</li>
        <li class="breadcrumb-item active">GSTR-1</li>
      </ol>
    </nav>
  </div>

  <section class="section">
    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Period</h5>
        <form class="row g-2" method="get" action="gstr1-reports.php">
          <div class="col-md-3">
            <label class="form-label" for="from">From Date</label>
            <input type="date" class="form-control" id="from" name="from" value="<?php echo purchase_h($from); ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label" for="to">To Date</label>
            <input type="date" class="form-control" id="to" name="to" value="<?php echo purchase_h($to); ?>">
          </div>
          <div class="col-md-4 d-flex align-items-end gap-2">
            <button class="btn btn-outline-primary" type="submit">Show</button>
            <a class="btn btn-primary" href="gstr1-reports.php?<?php echo purchase_h($query); ?>">Download Excel</a>
          </div>
        </form>
        <p class="form-text mb-0 mt-2">Excel follows the GSTR-1 workbook for B2B, B2CL, B2CS, HSN, and documents issued. <?php echo purchase_h($company["company_name"]); ?> GSTIN <?php echo purchase_h($company["gst"]); ?>.</p>
      </div>
    </div>

    <div class="row">
      <div class="col-md-3"><div class="card"><div class="card-body"><h5 class="card-title">Invoices</h5><div class="fs-4"><?php echo (int) $pack["totals"]["bills"]; ?></div></div></div></div>
      <div class="col-md-3"><div class="card"><div class="card-body"><h5 class="card-title">Taxable</h5><div class="fs-4"><?php echo purchase_h(report_money($pack["totals"]["taxable"])); ?></div></div></div></div>
      <div class="col-md-2"><div class="card"><div class="card-body"><h5 class="card-title">IGST</h5><div class="fs-4"><?php echo purchase_h(report_money($pack["totals"]["igst"])); ?></div></div></div></div>
      <div class="col-md-2"><div class="card"><div class="card-body"><h5 class="card-title">CGST</h5><div class="fs-4"><?php echo purchase_h(report_money($pack["totals"]["cgst"])); ?></div></div></div></div>
      <div class="col-md-2"><div class="card"><div class="card-body"><h5 class="card-title">SGST</h5><div class="fs-4"><?php echo purchase_h(report_money($pack["totals"]["sgst"])); ?></div></div></div></div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">B2B</h5>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>GSTIN</th>
                <th>Customer</th>
                <th>Invoice</th>
                <th>Date</th>
                <th>Place</th>
                <th class="text-end">Rate</th>
                <th class="text-end">Taxable</th>
                <th class="text-end">IGST</th>
                <th class="text-end">CGST</th>
                <th class="text-end">SGST</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($pack["b2b"]) > 0) { foreach ($pack["b2b"] as $row) { ?>
                <tr>
                  <td><?php echo purchase_h($row["gstin"]); ?></td>
                  <td><?php echo purchase_h($row["name"]); ?></td>
                  <td><?php echo purchase_h($row["bill_no"]); ?></td>
                  <td><?php echo purchase_h(report_gstr_date($row["bill_date"])); ?></td>
                  <td><?php echo purchase_h($row["place"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["rate"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["taxable"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["igst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["cgst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["sgst"])); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="10" class="text-center">No B2B invoices in this period</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">B2C summary</h5>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>Place Of Supply</th>
                <th class="text-end">Rate</th>
                <th class="text-end">Taxable</th>
                <th class="text-end">IGST</th>
                <th class="text-end">CGST</th>
                <th class="text-end">SGST</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($pack["b2cs"]) > 0) { foreach ($pack["b2cs"] as $row) { ?>
                <tr>
                  <td><?php echo purchase_h($row["place"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["rate"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["taxable"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["igst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["cgst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["sgst"])); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="6" class="text-center">No B2C sales in this period</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">B2CL</h5>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>Invoice</th>
                <th>Date</th>
                <th>Place</th>
                <th class="text-end">Rate</th>
                <th class="text-end">Taxable</th>
                <th class="text-end">IGST</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($pack["b2cl"]) > 0) { foreach ($pack["b2cl"] as $row) { ?>
                <tr>
                  <td><?php echo purchase_h($row["bill_no"]); ?></td>
                  <td><?php echo purchase_h(report_gstr_date($row["bill_date"])); ?></td>
                  <td><?php echo purchase_h($row["place"]); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["rate"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["taxable"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["igst"])); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="6" class="text-center">No B2CL invoices in this period</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php foreach (array("hsn_b2b" => "HSN B2B", "hsn_b2c" => "HSN B2C") as $hsnKey => $hsnTitle) { ?>
    <div class="card">
      <div class="card-body">
        <h5 class="card-title"><?php echo purchase_h($hsnTitle); ?></h5>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>HSN</th>
                <th>UQC</th>
                <th class="text-end">Qty</th>
                <th class="text-end">Rate</th>
                <th class="text-end">Taxable</th>
                <th class="text-end">IGST</th>
                <th class="text-end">CGST</th>
                <th class="text-end">SGST</th>
              </tr>
            </thead>
            <tbody>
              <?php if (count($pack[$hsnKey]) > 0) { foreach ($pack[$hsnKey] as $row) { ?>
                <tr>
                  <td><?php echo purchase_h($row["hsn"]); ?></td>
                  <td>PRS-PAIRS</td>
                  <td class="text-end"><?php echo purchase_h(report_qty($row["qty"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["rate"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["taxable"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["igst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["cgst"])); ?></td>
                  <td class="text-end"><?php echo purchase_h(report_money($row["sgst"])); ?></td>
                </tr>
              <?php } } else { ?>
                <tr><td colspan="8" class="text-center">No <?php echo purchase_h($hsnTitle); ?> rows in this period</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
    <?php } ?>

    <div class="card">
      <div class="card-body">
        <h5 class="card-title">Documents issued</h5>
        <div class="table-responsive">
          <table class="table table-sm table-striped">
            <thead>
              <tr>
                <th>Nature of Document</th>
                <th>Sr. No. From</th>
                <th>Sr. No. To</th>
                <th class="text-end">Total Number</th>
                <th class="text-end">Cancelled</th>
              </tr>
            </thead>
            <tbody>
              <?php if ((int) $pack["docs"]["count"] > 0) { ?>
                <tr>
                  <td>Invoices for outward supply</td>
                  <td><?php echo purchase_h($pack["docs"]["from"]); ?></td>
                  <td><?php echo purchase_h($pack["docs"]["to"]); ?></td>
                  <td class="text-end"><?php echo (int) $pack["docs"]["count"]; ?></td>
                  <td class="text-end">0</td>
                </tr>
              <?php } else { ?>
                <tr><td colspan="5" class="text-center">No documents in this period</td></tr>
              <?php } ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</main>

<?php include(DIR_URL . "includes/footer.php"); ob_end_flush(); ?>
