<?php
include("../../config/config.php");
include(DIR_URL . "database/dbConnection.php");
include(DIR_URL . "includes/sales_lib.php");

header("Content-Type: application/json");

if (!isset($_SESSION["user_name"])) {
    echo json_encode(array("ok" => false, "error" => "Login required"));
    exit;
}

$action = isset($_POST["action"]) ? $_POST["action"] : "";

if ($action === "list") {
    echo json_encode(array("ok" => true, "rows" => sales_hold_list($con)));
    exit;
}

if ($action === "delete") {
    $holdId = isset($_POST["id"]) ? (int) $_POST["id"] : 0;
    echo json_encode(sales_hold_delete($con, $holdId));
    exit;
}

echo json_encode(array("ok" => false, "error" => "Unknown action"));
