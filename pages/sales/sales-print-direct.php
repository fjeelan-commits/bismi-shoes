<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");
include(DIR_URL . "includes/sales_print_lib.php");
purchase_require_login();

$salesId = isset($_GET["id"]) ? (int) $_GET["id"] : 0;
$back = isset($_GET["back"]) ? (string) $_GET["back"] : "list";
$bill = $salesId > 0 ? sales_fetch($con, $salesId) : null;
$backUrl = BASE_URL . "pages/sales/sales-list.php";
if ($back === "entry") {
    $backUrl = BASE_URL . "pages/sales/sales-entry.php";
}

if (!$bill) {
    header("Location: " . BASE_URL . "pages/sales/sales-print.php?id=" . $salesId . "&bare=1");
    exit;
}

$result = sales_slip_direct_print($salesId);
if (!empty($result["ok"])) {
    header("Location: " . $backUrl);
    exit;
}

header("Location: " . BASE_URL . "pages/sales/sales-print.php?id=" . $salesId . "&bare=1&printfail=1");
exit;
