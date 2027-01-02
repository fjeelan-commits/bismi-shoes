  <!-- ======= Sidebar ======= -->
  <?php
    $currentPage = basename($_SERVER['PHP_SELF']);
    $masterType = isset($_GET['type']) ? $_GET['type'] : '';
    $masterPages = array('supplier-master.php', 'customer-master.php', 'salesman-master.php', 'name-master.php', 'addless-master.php', 'item-master.php', 'expense-master.php', 'receipt-master.php', 'bank-master.php');
    $mastersOpen = in_array($currentPage, $masterPages, true);
    $purchaseOpen = in_array($currentPage, array('purchase-entry.php', 'purchase-list.php', 'purchase-print.php', 'purchase-return-entry.php', 'purchase-return-list.php', 'purchase-return-print.php'), true);
    $salesReportPages = array('daily-sales.php', 'day-wise-sales.php', 'day-wise-reports.php');
    $salesReportOpen = in_array($currentPage, $salesReportPages, true);
    $salesOpen = in_array($currentPage, array('sales-entry.php', 'sales-list.php', 'sales-print.php'), true) || $salesReportOpen;
    $paymentOpen = in_array($currentPage, array('payment-entry.php', 'payment-list.php', 'payment-print.php', 'payment-ledger.php'), true);
    $receiptOpen = in_array($currentPage, array('receipt-entry.php', 'receipt-list.php', 'receipt-print.php'), true);
    $accountsOpen = $paymentOpen || $receiptOpen;
    $reportsOpen = in_array($currentPage, array('gstr1-reports.php', 'gst3b-reports.php', 'attribute-wise-reports.php'), true);
    $gstPages = array('gstr1-reports.php', 'gst3b-reports.php');
    $gstOpen = in_array($currentPage, $gstPages, true);
    $reportsOpen = $reportsOpen || $gstOpen;
  ?>
  <aside id="sidebar" class="sidebar">

    <ul class="sidebar-nav" id="sidebar-nav">

      <li class="nav-item">
        <a class="nav-link <?php echo $currentPage === 'dashboard.php' ? '' : 'collapsed'; ?>" href="<?php echo BASE_URL; ?>dashboard.php">
          <i class="bi bi-grid"></i>
          <span>Dashboard</span>
        </a>
      </li><!-- End Dashboard Nav -->

      <li class="nav-item">
        <a class="nav-link <?php echo $mastersOpen ? '' : 'collapsed'; ?>" data-bs-target="#masters-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-menu-button-wide"></i><span>Masters</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="masters-nav" class="nav-content collapse <?php echo $mastersOpen ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/supplier-master.php" class="<?php echo $currentPage === 'supplier-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Suppliers</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/customer-master.php" class="<?php echo $currentPage === 'customer-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Customers</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/salesman-master.php" class="<?php echo $currentPage === 'salesman-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Salesman</span>
            </a>
          </li>
          <?php
            $nameLinks = array(
              'brand' => 'Brand',
              'product' => 'Product',
              'article' => 'Article',
              'color' => 'Color',
              'category' => 'Category',
              'size' => 'Size',
              'hsn' => 'HSN',
              'mrp' => 'MRP',
              'tax' => 'Tax',
            );
            foreach ($nameLinks as $type => $linkLabel) {
          ?>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/name-master.php?type=<?php echo $type; ?>" class="<?php echo ($currentPage === 'name-master.php' && $masterType === $type) ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span><?php echo $linkLabel; ?></span>
            </a>
          </li>
          <?php } ?>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/addless-master.php" class="<?php echo $currentPage === 'addless-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Add / Less</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/item-master.php" class="<?php echo $currentPage === 'item-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Item Master</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/expense-master.php" class="<?php echo $currentPage === 'expense-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Expense</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/receipt-master.php" class="<?php echo $currentPage === 'receipt-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Receipt</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/masters/bank-master.php" class="<?php echo $currentPage === 'bank-master.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Bank</span>
            </a>
          </li>
        </ul>
      </li><!-- End Components Nav -->

      <li class="nav-item">
        <a class="nav-link <?php echo $purchaseOpen ? '' : 'collapsed'; ?>" data-bs-target="#purchase-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-journal-text"></i><span>Purchase</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="purchase-nav" class="nav-content collapse <?php echo $purchaseOpen ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          <li>
            <a href="<?php echo BASE_URL; ?>pages/purchase/purchase-entry.php" class="<?php echo $currentPage === 'purchase-entry.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Purchase Entry</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/purchase/purchase-return-entry.php" class="<?php echo $currentPage === 'purchase-return-entry.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Purchase Return</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/purchase/purchase-list.php" class="<?php echo ($currentPage === 'purchase-list.php' || $currentPage === 'purchase-print.php') ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Reports</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/purchase/purchase-return-list.php" class="<?php echo ($currentPage === 'purchase-return-list.php' || $currentPage === 'purchase-return-print.php') ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Return Reports</span>
            </a>
          </li>
        </ul>
      </li>

      <li class="nav-item">
        <a class="nav-link <?php echo $salesOpen ? '' : 'collapsed'; ?>" data-bs-target="#sales-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-journal-text"></i><span>Sales</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="sales-nav" class="nav-content collapse <?php echo $salesOpen ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          <li>
            <a href="<?php echo BASE_URL; ?>pages/sales/sales-entry.php" class="<?php echo $currentPage === 'sales-entry.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Billing</span>
            </a>
          </li>
          <li>
            <a href="<?php echo BASE_URL; ?>pages/sales/sales-list.php" class="<?php echo ($currentPage === 'sales-list.php' || $currentPage === 'sales-print.php') ? 'active' : ''; ?>">
              <!-- <i class="bi bi-circle"></i><span>Reports</span> -->
              <i class="bi bi-circle"></i><span>Bill List</span>
            </a>
          </li>
          <li>
            <a class="nav-link <?php echo $salesReportOpen ? '' : 'collapsed'; ?>" data-bs-target="#sales-report-nav" data-bs-toggle="collapse" aria-expanded="<?php echo $salesReportOpen ? 'true' : 'false'; ?>" href="#">
              <i class="bi bi-circle"></i><span>Sales Report</span><i class="bi bi-chevron-down ms-auto"></i>
            </a>
            <ul id="sales-report-nav" class="nav-content collapse ps-3 <?php echo $salesReportOpen ? 'show' : ''; ?>" data-bs-parent="#sales-nav">
            <li>
                <a href="<?php echo BASE_URL; ?>pages/sales/daily-sales.php" class="<?php echo $currentPage === 'daily-sales.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Daily Sales</span>
                </a>
              </li>
              <li>
                <a href="<?php echo BASE_URL; ?>pages/sales/day-wise-sales.php" class="<?php echo $currentPage === 'day-wise-sales.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Day Wise Sales</span>
                </a>
              </li>
              <li>
                <a href="<?php echo BASE_URL; ?>pages/sales/day-wise-reports.php" class="<?php echo $currentPage === 'day-wise-reports.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Day Wise Sales With Expense</span>
                </a>
              </li>
            </ul>
          </li>
        </ul>
      </li>

      <li class="nav-item">
        <a class="nav-link <?php echo $accountsOpen ? '' : 'collapsed'; ?>" data-bs-target="#accounts-nav" data-bs-toggle="collapse" aria-expanded="<?php echo $accountsOpen ? 'true' : 'false'; ?>" href="#">
          <i class="bi bi-cash-coin"></i><span>Accounts</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="accounts-nav" class="nav-content collapse <?php echo $accountsOpen ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          <li>
            <a class="nav-link <?php echo $paymentOpen ? '' : 'collapsed'; ?>" data-bs-target="#payment-nav" data-bs-toggle="collapse" aria-expanded="<?php echo $paymentOpen ? 'true' : 'false'; ?>" href="#">
              <i class="bi bi-circle"></i><span>Payments</span><i class="bi bi-chevron-down ms-auto"></i>
            </a>
            <ul id="payment-nav" class="nav-content collapse ps-3 <?php echo $paymentOpen ? 'show' : ''; ?>" data-bs-parent="#accounts-nav">
              <li>
                <a href="<?php echo BASE_URL; ?>pages/payments/payment-entry.php" class="<?php echo $currentPage === 'payment-entry.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Entry</span>
                </a>
              </li>
              <li>
                <a href="<?php echo BASE_URL; ?>pages/payments/payment-list.php" class="<?php echo ($currentPage === 'payment-list.php' || $currentPage === 'payment-print.php') ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>List</span>
                </a>
              </li>
              <li>
                <a href="<?php echo BASE_URL; ?>pages/payments/payment-ledger.php" class="<?php echo $currentPage === 'payment-ledger.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Ledger</span>
                </a>
              </li>
            </ul>
          </li>
          <li>
            <a class="nav-link <?php echo $receiptOpen ? '' : 'collapsed'; ?>" data-bs-target="#receipt-nav" data-bs-toggle="collapse" aria-expanded="<?php echo $receiptOpen ? 'true' : 'false'; ?>" href="#">
              <i class="bi bi-circle"></i><span>Receipts</span><i class="bi bi-chevron-down ms-auto"></i>
            </a>
            <ul id="receipt-nav" class="nav-content collapse ps-3 <?php echo $receiptOpen ? 'show' : ''; ?>" data-bs-parent="#accounts-nav">
              <li>
                <a href="<?php echo BASE_URL; ?>pages/receipts/receipt-entry.php" class="<?php echo $currentPage === 'receipt-entry.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>Entry</span>
                </a>
              </li>
              <li>
                <a href="<?php echo BASE_URL; ?>pages/receipts/receipt-list.php" class="<?php echo ($currentPage === 'receipt-list.php' || $currentPage === 'receipt-print.php') ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>List</span>
                </a>
              </li>
            </ul>
          </li>
        </ul>
      </li>

      <li class="nav-item">
  <a class="nav-link <?php echo $reportsOpen ? '' : 'collapsed'; ?>"
     data-bs-target="#reports-nav"
     data-bs-toggle="collapse"
     aria-expanded="<?php echo $reportsOpen ? 'true' : 'false'; ?>"
     href="#">
    <i class="bi bi-journal-text"></i>
    <span>Miscellaneous Reports</span>
    <i class="bi bi-chevron-down ms-auto"></i>
  </a>

  <ul id="reports-nav"
      class="nav-content collapse <?php echo $reportsOpen ? 'show' : ''; ?>"
      data-bs-parent="#sidebar-nav">
    <li>
      <a class="nav-link <?php echo $gstOpen ? '' : 'collapsed'; ?>"
         data-bs-target="#gst-reports-nav"
         data-bs-toggle="collapse"
         aria-expanded="<?php echo $gstOpen ? 'true' : 'false'; ?>"
         href="#">
        <i class="bi bi-circle"></i>
        <span>GST</span>
        <i class="bi bi-chevron-down ms-auto"></i>
      </a>

      <ul id="gst-reports-nav"
          class="nav-content collapse ps-3 <?php echo $gstOpen ? 'show' : ''; ?>"
          data-bs-parent="#reports-nav">
        <li>
          <a href="<?php echo BASE_URL; ?>pages/reports/gstr1-reports.php"
             class="<?php echo $currentPage === 'gstr1-reports.php' ? 'active' : ''; ?>">
            <i class="bi bi-circle"></i>
            <span>GSTR1</span>
          </a>
        </li>
        <!-- <li>
          <a href="<?php echo BASE_URL; ?>pages/reports/gst3b-reports.php"
             class="<?php echo $currentPage === 'gst3b-reports.php' ? 'active' : ''; ?>">
            <i class="bi bi-circle"></i>
            <span>GSTR3B</span>
          </a>
        </li> -->
      </ul>
    </li>

    <li>
      <a href="<?php echo BASE_URL; ?>pages/reports/attribute-wise-reports.php"
         class="<?php echo $currentPage === 'attribute-wise-reports.php' ? 'active' : ''; ?>">
        <i class="bi bi-circle"></i>
        <span>Attribute Wise Reports</span>
      </a>
    </li>
  </ul>
</li>

      <!-- <li class="nav-item">
        <a class="nav-link <?php echo $reportsOpen ? '' : 'collapsed'; ?>" data-bs-target="#reports-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-journal-text"></i><span>Miscellaneous Reports</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="reports-nav" class="nav-content collapse <?php echo $reportsOpen ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          
          <li>
            <a href="#" data-bs-target="#gst-reports-nav" data-bs-toggle="collapse" class="<?php echo $currentPage === 'gst-reports.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>GST</span>
            </a>
            <ul id="gst-reports-nav" class="nav-content collapse <?php echo $currentPage === 'gst-reports.php' ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
              <li>
                <a href="<?php echo BASE_URL; ?>pages/reports/gst-reports.php" class="<?php echo $currentPage === 'gst-reports.php' ? 'active' : ''; ?>">
                  <i class="bi bi-circle"></i><span>GSTR1</span>
                </a>
              </li>
            </ul>
          </li>

          <li>
            <a href="<?php echo BASE_URL; ?>pages/reports/attribute-wise-reports.php" class="<?php echo ($currentPage === 'attribute-wise-reports.php') ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Attribute Wise Reports</span>
            </a>
          </li>
          
        </ul>
      </li> -->


      <!-- End Forms Nav -->

      <li class="nav-item">
        <a class="nav-link <?php echo $currentPage === 'stock-report.php' ? '' : 'collapsed'; ?>" data-bs-target="#tables-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-layout-text-window-reverse"></i><span>Stock Reports</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="tables-nav" class="nav-content collapse <?php echo $currentPage === 'stock-report.php' ? 'show' : ''; ?>" data-bs-parent="#sidebar-nav">
          <li>
            <a href="<?php echo BASE_URL; ?>pages/stock/stock-report.php" class="<?php echo $currentPage === 'stock-report.php' ? 'active' : ''; ?>">
              <i class="bi bi-circle"></i><span>Reports</span>
            </a>
          </li>
          
        </ul>
      </li><!-- End Tables Nav -->

      <!-- <li class="nav-item">
        <a class="nav-link collapsed" data-bs-target="#charts-nav" data-bs-toggle="collapse" href="#">
          <i class="bi bi-bar-chart"></i><span>Charts</span><i class="bi bi-chevron-down ms-auto"></i>
        </a>
        <ul id="charts-nav" class="nav-content collapse " data-bs-parent="#sidebar-nav">
          <li>
            <a href="charts-chartjs.html">
              <i class="bi bi-circle"></i><span>Chart.js</span>
            </a>
          </li>
          <li>
            <a href="charts-apexcharts.html">
              <i class="bi bi-circle"></i><span>ApexCharts</span>
            </a>
          </li>
          <li>
            <a href="charts-echarts.html">
              <i class="bi bi-circle"></i><span>ECharts</span>
            </a>
          </li>
        </ul>
      </li> -->
      <!-- End Charts Nav -->

     

    </ul>

  </aside><!-- End Sidebar-->
