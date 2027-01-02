<?php
ob_start();
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/payment_lib.php");
include(DIR_URL . "includes/report_lib.php");
// Daily Sales Report
echo "<h1>Daily Sales Reports</h1>";
?>


<?php
ob_end_flush();
?>
<?php include(DIR_URL . "includes/footer.php"); ?>